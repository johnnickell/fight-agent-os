import { execFileSync } from 'node:child_process';
import { mkdirSync, readFileSync, realpathSync, rmdirSync, statSync, unlinkSync, writeFileSync } from 'node:fs';
import { open, readdir, realpath } from 'node:fs/promises';
import { dirname, isAbsolute, join } from 'node:path';
import { isDeepStrictEqual } from 'node:util';
import { git, gitOutput, readCandidate, requireRegisteredCheckout } from './target.mjs';
import { sessionWorkflow } from './authority.mjs';
import { checkoutRemoved, completedLand, recoverPublication, verifyPublication } from './publication.mjs';
import { approvalAfter, approvalRequiresReview, attemptEntry, historyCandidate, legacyReviewRequired,
  matchesRepairApproval, startingRepairMaximum } from './history.mjs';

const sessionId = /^[\da-f]{8}(?:-[\da-f]{4}){3}-[\da-f]{12}$/i;
const printable = value => typeof value === 'string' && !/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]/u.test(value);
const missing = error => error.code === 'ENOENT';
const list = path => readdir(path, { withFileTypes: true }).catch(error => { if (missing(error)) return []; throw error; });
const readDocument = file => {
  if (realpathSync(file) !== file) throw new Error('not a canonical file');
  const info = statSync(file);
  if (!info.isFile() || info.size < 1 || info.size > 128 * 1024) throw new Error('not a bounded document');
  return readFileSync(file, 'utf8');
};

export function worktreeRoots(cwd) {
  return execFileSync('git', ['-C', cwd, 'worktree', 'list', '--porcelain', '-z'],
    { encoding: 'utf8', timeout: 3000 }).split('\0').filter(row => row.startsWith('worktree ')).map(row => row.slice(9));
}

export const intakeType = 'fight-build-intake-v1';
export const buildCheckpoint = entry => attemptEntry(entry) || entry.type === 'custom' &&
  [intakeType, 'fight-build-repair-allowance-v1'].includes(entry.customType);

function preparedStart(run) {
  const ledger = join(run, 'ledger.md'), context = join(run, 'context.md');
  let rows;
  try {
    rows = [...readDocument(ledger).matchAll(/^- Prepared start: (.+)$/gm)];
    readDocument(context);
  } catch { throw new Error('the prepared ledger or project context is missing or unreadable'); }
  let start;
  try { if (rows.length === 1) start = JSON.parse(rows[0][1]); } catch { /* Diagnose the original ledger below. */ }
  if (!start || !printable(start.checkout) || !isAbsolute(start.checkout) || !printable(start.branch) || !start.branch ||
      typeof start.head !== 'string' || !/^[a-f0-9]{40}$/.test(start.head) || start.repairsUsed !== 0 ||
      !Number.isSafeInteger(start.repairLimit) || start.repairLimit < 1 || start.repairLimit > startingRepairMaximum) {
    throw new Error('prepared start facts are missing or invalid in ledger.md; verify the original checkout, branch, HEAD and starting allowance, without guessing or reapproval');
  }
  return { ...start, ledger, context };
}

function reconcilePreparedStart(run, ledger, attempts, { native, required = false }) {
  const recorded = /^- Prepared start:/m.test(ledger) || attempts.some(({ data }) => Object.hasOwn(data, 'publication'));
  if (!required && !(native && recorded)) {
    return false; // Older native ledgers can predate prepared-start facts.
  }
  const prepared = preparedStart(run), first = attempts[0].data;
  if (['checkout', 'branch', 'head', 'context', 'repairsUsed', 'repairLimit'].some(key => prepared[key] !== first[key])) {
    throw new Error('the prepared ledger differs from the original dispatch');
  }
  return true;
}

export function checkPreparedStage(entries, request) {
  if (request.workflow !== 'build' || entries.some(entry => attemptEntry(entry) && entry.data.task === request.task)) return;
  const intakes = entries.filter(entry => entry.type === 'custom' && entry.customType === intakeType && entry.data.task === request.task);
  if (!intakes.length) return; // Trusted non-native and older settled Build routes keep their existing admission.
  const run = intakes[0].data.run;
  if (intakes.length !== 1 || run !== dirname(request.context)) throw new Error('first stage must use the original native Build run');
  const prepared = preparedStart(run);
  if (['checkout', 'branch', 'head', 'context'].some(key => prepared[key] !== request[key])) {
    throw new Error(`prepared target differs from ${prepared.checkout} on ${prepared.branch} at ${prepared.head}; reconcile the original ledger before dispatch`);
  }
  if (request.repairsUsed !== prepared.repairsUsed || request.repairLimit !== prepared.repairLimit || request.repair) {
    throw new Error(`prepared repair accounting differs: ${prepared.repairsUsed} used, ${prepared.repairLimit} approved; use the original ledger`);
  }
}

// A run name or receipt locates the native session; neither transfers approval.
async function savedHistory(file, parent, roots) {
  if (!file || !printable(file) || await realpath(file) !== file) return;
  const handle = await open(file, 'r');
  const evidence = [];
  let header;
  try {
    for await (const line of handle.readLines()) {
      if (!header) {
        header = JSON.parse(line);
        if (header.type !== 'session' || header.id !== parent || header.parentSession || !roots.includes(header.cwd)) return;
      } else if (line.includes('fight-build-')) {
        const entry = JSON.parse(line);
        if (buildCheckpoint(entry)) evidence.push(entry);
      }
    }
    return { file, evidence };
  } finally { await handle.close(); }
}

export const buildTaskDir = (cwd, task) => join(worktreeRoots(cwd)[0], '.runs/build', task);
export const intakeRun = (taskDir, parent) => join(taskDir, `${parent}-build`);

export async function resolveBuild({ cwd, task, find, current }) {
  const roots = worktreeRoots(cwd), base = roots[0], taskDir = join(base, '.runs/build', task);
  const location = await realpath(taskDir).catch(error => { if (!missing(error)) throw error; });
  if (!location) return { taskDir };
  if (location !== taskDir) throw new Error(`Build folder is not canonical: ${taskDir}. Verify the original repository before retrying.`);
  const runs = [];
  for (const dir of await list(taskDir)) {
    if (dir.name === 'active') continue;
    if (dir.isSymbolicLink()) throw new Error(`Non-canonical Build run: ${join(taskDir, dir.name)}. Verify the original run before retrying.`);
    if (!dir.isDirectory()) continue;
    const run = join(taskDir, dir.name), receipts = [];
    let uncertain = false;
    for (const child of await list(run)) {
      if (!child.isDirectory()) continue;
      const attempt = join(run, child.name), file = join(attempt, 'sdk-outcome.json');
      try {
        const data = JSON.parse(readDocument(file));
        if (data.task !== task || data.base !== base || data.attempt !== attempt || !sessionId.test(data.parent) ||
            !['build', 'sync'].includes(data.workflow)) throw new Error('wrong receipt subject');
        receipts.push(data);
      } catch (error) {
        if (!missing(error)) throw new Error(`Build receipt conflicts with ${task}: ${file}. Reconcile that attempt before retrying.`);
        if ((await list(attempt)).some(entry => entry.name === 'dispatch.lock')) uncertain = true;
      }
    }
    const session = dir.name.endsWith('-build') ? dir.name.slice(0, -6) : '';
    const intake = sessionId.test(session) ? session : undefined;
    if (!intake && receipts.length && receipts.every(row => row.workflow === 'sync') && !uncertain) continue;
    if (intake || receipts.length || uncertain || (await list(run)).some(entry => ['ledger.md', 'context.md'].includes(entry.name))) {
      runs.push({ run, receipts, uncertain, intake, parent: intake ?? receipts[0]?.parent });
    }
  }
  if (!runs.length) return { taskDir };
  const exact = current && runs.filter(row => row.parent === current);
  if (runs.length > 1 && exact?.length !== 1) {
    const labels = runs.map(({ run, parent }) => `${run} (${parent ?? 'unknown Pi session'})`);
    throw new Error(`Multiple Build runs match ${task}: ${labels.join(', ')}. Open the intended original session with /resume, then enter /skill:build ${task} there.`);
  }
  const [{ run, receipts, uncertain, intake, parent }] = exact?.length === 1 ? exact : runs;
  const hold = reason => { throw new Error(`${task}: ${reason} in ${run}. Reconcile the original Build evidence before retrying.`); };
  if (uncertain) hold('a dispatch has no saved outcome');
  if (!parent || receipts.some(row => row.parent !== parent || row.workflow !== 'build')) hold('no single owning Pi session is recorded');
  // A settled Land may have removed the session's original cwd. Use it only to locate history, never source.
  const lastCheckouts = receipts.filter(row => completedLand(row) && row.publication && printable(row.checkout) && isAbsolute(row.checkout));
  const sessionRoots = [...new Set([...roots, ...lastCheckouts.map(row => row.checkout)])];
  const files = new Set(sessionRoots.map(root => find(root, parent)).filter(Boolean));
  if (files.size !== 1) hold(files.size ? `multiple files claim Pi session ${parent}` : `cannot locate Pi session ${parent}`);
  const saved = await savedHistory([...files][0], parent, sessionRoots);
  if (!saved) hold(`Pi session ${parent} does not match the repository`);
  const attempts = saved.evidence.filter(attemptEntry), related = attempts.filter(entry => entry.data.task === task);
  const latest = related.at(-1), previous = latest?.data, ledger = join(run, 'ledger.md');
  if ([attempts.at(-1), latest].some(entry => entry && entry.data.executionSettled !== true)) hold('the last SDK dispatch has not settled');
  if (intake) {
    const entries = saved.evidence.filter(entry => entry.customType === intakeType && entry.data.task === task);
    if (entries.length !== 1 || entries[0].data.run !== run) hold('the native intake does not match the original run');
    if (!receipts.length && !previous) {
      if (saved.evidence.at(-1) !== entries[0]) hold('the native intake is not the current Build checkpoint');
      let prepared;
      try { prepared = preparedStart(run); }
      catch (error) { hold(error.message); }
      let candidate;
      try { requireRegisteredCheckout(cwd, { checkout: prepared.checkout, base }); candidate = readCandidate(prepared.checkout); }
      catch { hold(`the prepared checkout is unavailable: ${prepared.checkout}`); }
      if (candidate.branch !== prepared.branch || candidate.head !== prepared.head) {
        hold(`prepared checkout branch or HEAD differs from ${prepared.branch} at ${prepared.head}`);
      }
      return { taskDir, run, task, file: saved.file, parent, ledger, context: prepared.context, checkout: prepared.checkout,
        repairsUsed: prepared.repairsUsed, limit: prepared.repairLimit, checkpoint: entries[0].id };
    }
  }
  if (!previous || related.some(({ data }) => data.parent !== parent || data.workflow !== 'build' || data.base !== base ||
      dirname(data.attempt) !== run || dirname(data.context) !== run || data.context !== previous.context || data.checkout !== previous.checkout)) {
    hold(`Pi session ${parent} does not match the run and checkout`);
  }
  const settledEntries = related.filter(entry => entry.data.executionSettled === true);
  const settled = new Map(settledEntries.map(({ data }) => [data.attempt, data]));
  if (settled.size !== settledEntries.length || settled.size !== receipts.length ||
      receipts.some(receipt => !isDeepStrictEqual(settled.get(receipt.attempt), receipt))) {
    hold('saved stage outcomes disagree with Pi history');
  }
  let ledgerText, prepared;
  try { ledgerText = readDocument(ledger); readDocument(previous.context); }
  catch { hold('the ledger or project context is missing or unreadable'); }
  try { prepared = reconcilePreparedStart(run, ledgerText, related, { native: !!intake }); }
  catch (error) { hold(error.message); }
  const approval = approvalAfter(saved.evidence, task, latest);
  const { repairsUsed, repairLimit } = previous;
  if (![repairsUsed, repairLimit].every(Number.isSafeInteger) || repairsUsed < 0 || repairLimit < 1 || repairsUsed > repairLimit ||
      approval && !matchesRepairApproval(approval, previous)) {
    hold('the repair allowance disagrees with the settled attempt');
  }
  let publication, revisionReady;
  try { ({ publication, revisionReady } = publicationCheckpoint(related, saved.evidence, cwd)); }
  catch (error) { hold(error.message); }
  if (publication?.removed) return { taskDir, run, task, file: saved.file, parent, previous, ledger,
    context: previous.context, repairsUsed, limit: approval?.limit ?? repairLimit, publication, checkpoint: saved.evidence.at(-1).id };
  let candidate;
  try { requireRegisteredCheckout(cwd, previous); candidate = readCandidate(previous.checkout); }
  catch { hold(`the original checkout is unavailable: ${previous.checkout}`); }
  const expected = completedLand(previous) && publication || historyCandidate(previous), branch = expected.branch ?? approval?.branch;
  const legacyEngineer = !revisionReady && legacyReviewRequired(related.map(entry => entry.data), candidate.head);
  if (!branch || candidate.branch !== branch || candidate.head !== expected.head && !legacyEngineer ||
      approval?.branch && approval.branch !== branch) {
    hold(`checkout branch or HEAD differs from ${branch ?? 'the recorded branch'} at ${expected.head}`);
  }
  const reviewHead = legacyEngineer || approval && approvalRequiresReview(previous, candidate.head) ? candidate.head : undefined;
  return { taskDir, run, task, file: saved.file, parent, previous, ledger, context: previous.context, repairsUsed,
    limit: reviewHead ? repairLimit : approval?.limit ?? repairLimit, ...(reviewHead && { reviewHead }),
    ...(publication && { publication, prepared, revisionReady }), checkpoint: saved.evidence.at(-1).id };
}

const unadmittedRevision = row => row.role === 'engineer' && row.executionSettled === true && row.admitted === false &&
  row.session === null && row.effective === null && row.state === 'error' && row.reason === 'stage-publication-changed' &&
  row.acceptance === false && row.publicationAdmissionError && !row.publicationError && !row.settledCandidate &&
  row.repair === false && row.revisionPublication;

function publicationCheckpoint(attempts, entries, cwd, checkReceipt = () => {}) {
  const previous = attempts.at(-1).data;
  if (previous.publicationError) throw new Error(previous.publicationError);
  const refusals = [];
  let land = previous;
  if (previous.publicationAdmissionError) {
    // Only pre-bind refusals can leave the completed Land publication as the revision starting point.
    let index = attempts.length - 1;
    while (index >= 0 && unadmittedRevision(attempts[index].data)) {
      const { data: row } = attempts[index--];
      const dispatched = attempts[index--]?.data;
      if (dispatched?.executionSettled !== false || dispatched.attempt !== row.attempt ||
          Object.keys(dispatched).some(key => key !== 'executionSettled' && !isDeepStrictEqual(dispatched[key], row[key]))) {
        throw new Error('The unadmitted revision outcome disagrees with its original dispatch');
      }
      refusals.push(row);
    }
    const anchor = attempts[index];
    if (!refusals.length || !completedLand(anchor?.data)) throw new Error(previous.publicationAdmissionError);
    land = anchor.data;
    const approval = approvalAfter(entries, land.task, anchor);
    if (land.publicationError || land.publicationAdmissionError || approval && !matchesRepairApproval(approval, land) ||
        refusals.some(row => ['workflow', 'parent', 'base', 'checkout', 'branch', 'context', 'repairsUsed'].some(key => row[key] !== land[key]) ||
          dirname(row.attempt) !== dirname(land.attempt) || row.repairLimit !== (approval?.limit ?? land.repairLimit))) {
      throw new Error('The unadmitted revision attempt disagrees with the original Land subject or repair accounting');
    }
    for (const row of [land, ...refusals.slice(1)]) checkReceipt(row);
  }
  if (land.role === 'land' && land.admitted === true && !completedLand(land)) {
    throw new Error('Land did not complete; its publication or cleanup effects may need verification');
  }
  if (!completedLand(land)) return {
    publication: previous.revisionPublication && verifyPublication(previous, previous.revisionPublication),
  };
  const removed = checkoutRemoved(land);
  let candidate;
  if (removed) {
    if (refusals.length) throw new Error('The original revision checkout is unavailable');
    if (!land.publication) return {};
  } else {
    requireRegisteredCheckout(cwd, land);
    candidate = readCandidate(land.checkout);
    if (candidate.branch !== land.branch) throw new Error(`the original checkout branch changed from ${land.branch}`);
  }
  const publication = recoverPublication(land, candidate, removed);
  if (refusals.some(row => !publication || row.head !== publication.head || !isDeepStrictEqual(row.revisionPublication, publication))) {
    throw new Error('The unadmitted revision attempt disagrees with the original publication');
  }
  return { publication: publication && { ...publication, removed }, revisionReady: !!publication };
}

// Bind inferred legacy output to this recovery, without changing its settled entry or receipt.
export const recoveredPublications = new WeakMap();
export const revisionEdits = checkout => gitOutput(checkout, '-c', 'core.quotePath=true', 'status', '--porcelain=v1',
  '--untracked-files=all', '--ignore-submodules=none').trimEnd();

export function checkPublicationStage(ctx, request, entries) {
  if (request.workflow !== 'build') return;
  const attempts = entries.filter(entry => attemptEntry(entry) && entry.data.task === request.task);
  const latest = attempts.at(-1);
  if (!latest) return;
  const previous = latest.data;
  const pinned = recoveredPublications.get(ctx.sessionManager);
  const hold = reason => {
    if (pinned?.entry === latest.id) pinned.revision = false;
    throw new Error(`${reason}. Reconcile the original Build and same open PR; do not replay a settled stage`);
  };
  if (!(previous.role === 'land' && previous.admitted === true || previous.revisionPublication || previous.publicationAdmissionError)) return;
  if (previous.parent !== ctx.sessionManager.getSessionId() || dirname(previous.attempt) !== dirname(request.context) ||
      previous.context !== request.context || previous.checkout !== request.checkout || previous.base !== request.base) {
    hold('The publication belongs to another attempt, session or checkout');
  }
  const run = dirname(request.context);
  const native = entries.some(entry => entry.type === 'custom' && entry.customType === intakeType &&
    entry.data.task === request.task && entry.data.run === run);
  let required = pinned?.context === request.context && pinned.prepared;
  const checkReceipt = row => {
    let receipt;
    try { receipt = JSON.parse(readDocument(join(row.attempt, 'sdk-outcome.json'))); }
    catch { throw new Error('The original SDK outcome is missing or unreadable'); }
    if (!isDeepStrictEqual(receipt, row)) throw new Error('The original SDK outcome disagrees with Pi history');
  };
  const check = () => {
    let ledger, observed, revisionReady;
    try { ledger = readDocument(join(run, 'ledger.md')); }
    catch { hold('The original ledger is missing or unreadable'); }
    try {
      checkReceipt(previous);
      required = reconcilePreparedStart(run, ledger, attempts, { native, required });
      ({ publication: observed, revisionReady } = publicationCheckpoint(attempts, entries, ctx.cwd, checkReceipt));
    } catch (error) { hold(error.message); }
    if (pinned?.entry === latest.id && !isDeepStrictEqual(pinned.publication, observed)) hold('The recovered publication binding changed');
    if (observed && (request.branch !== observed.branch || !observed.removed && readCandidate(request.checkout).branch !== observed.branch)) {
      hold(`The checkout must stay on the original publication branch ${observed.branch}`);
    }
    if (revisionReady) {
      if (request.role !== 'engineer' || request.head !== observed.head || observed.removed || request.repair) {
        hold('Only a fresh Engineer revision without a repair debit on the exact retained publication can follow completed Land');
      }
      const nativeRequest = ctx.mode === 'tui' && sessionWorkflow(ctx.sessionManager)?.launcher === null;
      if (nativeRequest || !completedLand(previous)) {
        if (!nativeRequest || !ownsBuild(buildTaskDir(ctx.cwd, request.task), previous.parent, run) ||
            pinned?.entry !== latest.id || !pinned.revision) {
          hold(`To start a revision, enter /skill:build ${request.task} --revise <request> in the owning Pi terminal`);
        }
        if (revisionEdits(request.checkout)) hold('Pending local edits appeared; set them aside before requesting a revision');
      }
    } else if (observed) {
      if (previous.role === 'engineer' && previous.head === observed.head && !request.repair && request.role === 'engineer') {
        hold('A fresh revision Engineer has already been dispatched');
      }
      if (request.head !== historyCandidate(previous).head) hold('The checkout differs from the last settled revision candidate');
      try { git(request.base, 'merge-base', '--is-ancestor', observed.head, request.head); }
      catch { hold('The revision candidate no longer descends from the original publication'); }
      if (request.role !== 'engineer' && request.head === observed.head) hold('Engineer has not yet committed a revised candidate');
      if (request.role === 'land' && !entries.some(entry => attemptEntry(entry) && entry.data.task === request.task &&
          entry.data.role === 'reviewer' && entry.data.head === request.head && entry.data.executionSettled === true &&
          entry.data.admitted === true && isDeepStrictEqual(entry.data.revisionPublication, observed))) {
        hold('The revised head has no fresh independent Review attempt');
      }
    }
    return observed;
  };
  const result = check();
  const { removed: _removed, ...publication } = result ?? {};
  return { publication: result ? publication : undefined,
    check() { if (!isDeepStrictEqual(check(), result)) hold('Publication changed since dispatch preflight'); } };
}

// A one-shot interactive handoff across Pi's replacement extension instances.
export const buildResumeHandoffs = new Map();

// One native owner for the existing task lock. Unknown/possibly live locks are never stolen.
const owners = new Map();
export const ownsBuild = (taskDir, session, run) => {
  const owner = owners.get(taskDir);
  return owner?.session === session && (run === undefined || owner.run === run);
};

export function checkBuildOwner(taskDir, session) {
  if (ownsBuild(taskDir, session)) return;
  const lock = join(taskDir, 'active'), file = join(lock, 'owner.json');
  try { realpathSync(lock); } catch (error) { if (missing(error)) return; throw error; }
  activeOwner(lock, file);
}

function activeOwner(lock, file) {
  let owner;
  try { if (realpathSync(file) === file) owner = JSON.parse(readFileSync(file, 'utf8')); } catch { /* Older or incomplete lock. */ }
  const identity = sessionId.test(owner?.session) && Number.isSafeInteger(owner?.pid) ? `Pi session ${owner.session} (PID ${owner.pid})` : 'an unverified coordinator';
  throw new Error(`Active Build owner: ${identity}. Use its terminal, or verify it and its SDK attempt have stopped before clearing ${lock}.`);
}

export function claimBuild(taskDir, session, run = undefined) {
  if (ownsBuild(taskDir, session)) {
    if (run !== undefined && !ownsBuild(taskDir, session, run)) throw new Error('The native Build lock is bound to another run.');
    return;
  }
  const lock = join(taskDir, 'active'), file = join(lock, 'owner.json');
  mkdirSync(taskDir, { recursive: true, mode: 0o700 });
  if (realpathSync(taskDir) !== taskDir) throw new Error(`Build folder is not canonical: ${taskDir}`);
  try { mkdirSync(lock, { mode: 0o700 }); }
  catch (error) {
    if (error.code !== 'EEXIST') throw error;
    activeOwner(lock, file);
  }
  try { writeFileSync(file, JSON.stringify({ session, pid: process.pid }) + '\n', { flag: 'wx', mode: 0o600 }); }
  catch (error) { rmdirSync(lock); throw error; }
  owners.set(taskDir, { session, run, release() { unlinkSync(file); rmdirSync(lock); } });
}

export function releaseBuilds(session, taskDir) {
  for (const [dir, owner] of owners) {
    if (owner.session !== session || taskDir && dir !== taskDir) continue;
    owner.release(); owners.delete(dir);
  }
}
