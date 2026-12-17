import { execFileSync } from 'node:child_process';
import { lstatSync, mkdirSync, readdirSync, readFileSync, realpathSync, rmdirSync, statSync, unlinkSync, writeFileSync } from 'node:fs';
import { open, readdir, realpath } from 'node:fs/promises';
import { dirname, isAbsolute, join } from 'node:path';
import { isDeepStrictEqual } from 'node:util';
import { allocationRoot, git, gitOutput, legacyWorktreeRoot, readCandidate, requireCanonicalDirectories, requireRegisteredCheckout, siblingWorktreeRoot, taskEvidenceDir, worktreeRoots } from './target.mjs';
import { revisionSnapshot } from './revision-edits.mjs';
import { checkoutRemoved, completedLand, draftCloseoutHead, draftReadinessHold, initialPublication, observeMerged, readinessObservation, reconcileDraft, reopenedTask, recoverDraftDelivery, recoverPublication, settledLand, verifyPublication, verifyReadyCleanup } from './publication.mjs';
import { admissionPrerequisite, approvalAfter, approvalRequiresReview, attemptEntry, historyCandidate, legacyReviewRequired,
  matchesDispatch, matchesRepairApproval, outstandingAttempt, refusedStage, sdkTerminalStatus, stageHistory, startingRepairMaximum } from './history.mjs';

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

export const intakeType = 'fight-build-intake-v1';
export const reopeningType = 'fight-build-reopening-v1';
export const reopeningEntry = entry => entry.type === 'custom' && entry.customType === reopeningType;
export const buildCheckpoint = entry => attemptEntry(entry) || reopeningEntry(entry) || entry.type === 'custom' &&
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
  const recorded = /^- Prepared start:/m.test(ledger) || native && attempts.some(({ data }) => Object.hasOwn(data, 'publication'));
  if (!required && !recorded) {
    return false; // Older native ledgers can predate prepared-start facts.
  }
  const prepared = preparedStart(run), first = attempts[0]?.data;
  if (!first || ['checkout', 'branch', 'head', 'context', 'repairsUsed', 'repairLimit'].some(key => prepared[key] !== first[key])) {
    throw new Error('the prepared ledger differs from the original dispatch');
  }
  return true;
}

export function checkPreparedStage(entries, request) {
  if (request.workflow !== 'build' || entries.some(entry => attemptEntry(entry) && entry.data.task === request.task && entry.data.workflow === 'build')) return;
  const intakes = entries.filter(entry => entry.type === 'custom' && entry.customType === intakeType && entry.data.task === request.task);
  const run = dirname(request.context);
  if (intakes.length && (intakes.length !== 1 || intakes[0].data.run !== run)) throw new Error('first stage must use the original native Build run');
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
        if (header.type !== 'session' || header.id !== parent || !roots.includes(header.cwd)) return;
      } else if (line.includes('fight-build-')) {
        const entry = JSON.parse(line);
        if (buildCheckpoint(entry)) evidence.push(entry);
      }
    }
    return { file, evidence, cwd: header.cwd };
  } finally { await handle.close(); }
}

export const buildTaskDir = (cwd, task) => join(worktreeRoots(cwd)[0], '.runs/build', task);
export const intakeRun = (taskDir, parent) => join(taskDir, `${parent}-build`);
export const workOwner = taskDir => join(taskDir, 'active', 'work');

function recoverTaskEvidence(base, task, run) {
  const evidenceDir = taskEvidenceDir(base, task, run);
  try {
    requireCanonicalDirectories(evidenceDir, 'TASK evidence folder');
    if (lstatSync(evidenceDir).isDirectory()) return { evidenceDir };
  } catch (error) {
    if (missing(error)) return { evidenceIssue: 'The canonical TASK evidence directory is absent.' };
  }
  return { evidenceIssue: 'TASK evidence is on hold: the directory could not be verified as canonical.' };
}

// Empty alone is ambiguous: a prepared run may have lost both documents.
// A native reservation is created just before its intake and has never had a directory entry.
function untouchedReservation(run, intake) {
  const info = lstatSync(run, { bigint: true });
  return info.isDirectory() && realpathSync(run) === run && info.birthtimeNs > 0n &&
    info.birthtimeNs === info.mtimeNs && Number(info.birthtimeNs / 1000000n) <= Date.parse(intake.timestamp) &&
    readdirSync(run).length === 0;
}

export async function resolveBuild({ cwd, task, find, current, initialCheckout }) {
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
  const lastCheckouts = receipts.filter(row => (completedLand(row) || unverifiedDraftLand(row) ||
    unverifiedLand(row) && row.landAdmission) && printable(row.checkout) && isAbsolute(row.checkout));
  const sessionRoots = [...new Set([...roots, ...lastCheckouts.map(row => row.checkout)])];
  const files = new Set(sessionRoots.map(root => find(root, parent)).filter(Boolean));
  if (files.size !== 1) hold(files.size ? `multiple files claim Pi session ${parent}` : `cannot locate Pi session ${parent}`);
  const saved = await savedHistory([...files][0], parent, sessionRoots);
  if (!saved) hold(`Pi session ${parent} does not match the repository`);
  const related = saved.evidence.filter(entry => attemptEntry(entry) && entry.data.task === task && entry.data.workflow === 'build');
  const latest = related.at(-1), previous = latest?.data, ledger = join(run, 'ledger.md');
  const pending = outstandingAttempt(related);
  if (pending) hold(unsettledAttempt(pending).message);
  if (intake) {
    const entries = saved.evidence.filter(entry => entry.customType === intakeType && entry.data.task === task);
    if (entries.length !== 1 || entries[0].data.run !== run) hold('the native intake does not match the original run');
    if (!receipts.length && !previous) {
      if (runs.length === 1 && untouchedReservation(run, entries[0])) {
        if (initialCheckout) {
          try { requireRegisteredCheckout(cwd, { checkout: initialCheckout, base }); }
          catch { hold(`select an exact registered checkout of this repository instead of ${initialCheckout}`); }
        }
        return { taskDir, run, task, file: saved.file, parent, checkpoint: entries[0].id,
          reserved: true, base, initialCheckout, originalCwd: saved.cwd };
      }
      let prepared;
      try { prepared = preparedStart(run); }
      catch (error) { hold(error.message); }
      let candidate;
      try { requireRegisteredCheckout(cwd, { checkout: prepared.checkout, base }); candidate = readCandidate(prepared.checkout); }
      catch { hold(`the prepared checkout is unavailable: ${prepared.checkout}`); }
      if (candidate.branch !== prepared.branch || candidate.head !== prepared.head) {
        hold(`prepared checkout branch or HEAD differs from ${prepared.branch} at ${prepared.head}`);
      }
      return { taskDir, run, task, ...recoverTaskEvidence(base, task, run), file: saved.file, parent, ledger, context: prepared.context, checkout: prepared.checkout,
        repairsUsed: prepared.repairsUsed, limit: prepared.repairLimit, checkpoint: entries[0].id };
    }
  }
  if (!previous || related.some(({ data }) => data.parent !== parent || data.workflow !== 'build' || data.base !== base ||
      dirname(data.attempt) !== run || dirname(data.context) !== run || data.context !== previous.context)) {
    hold(`Pi session ${parent} does not match the run and checkout`);
  }
  const unfinished = receipts.find(row => row.executionSettled === false);
  if (unfinished) hold(unsettledAttempt(unfinished).message);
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
  let active, prior, checkout = related[0].data.checkout;
  const checkpoints = saved.evidence.filter(entry => entry.data.task === task && (!attemptEntry(entry) || entry.data.workflow === 'build'));
  for (const entry of checkpoints) {
    if (reopeningEntry(entry)) {
      if (!completedLand(prior?.data) || prior.id !== entry.data.afterEntry || prior.data.checkout !== checkout ||
          !validReopening(prior.data, entry.data)) hold('the merged revision checkpoint does not match the original settled Land');
      active = entry; checkout = entry.data.checkout;
    } else if (attemptEntry(entry)) {
      if (entry.data.checkout !== checkout) hold('a settled attempt changed checkout without a verified merged revision');
      prior = entry;
    }
  }
  const evidence = recoverTaskEvidence(base, task, run);
  const recovery = { taskDir, run, task, ...evidence, file: saved.file, originalCwd: saved.cwd, parent, previous, ledger,
    context: previous.context, repairsUsed, limit: approval?.limit ?? repairLimit, prepared, checkpoint: checkpoints.at(-1).id };
  if (active?.data.afterEntry === latest.id) return { ...recovery, merged: active.data.merged, latest: latest.id, reopening: active.data };
  let publication, revisionReady, legacyInput, delivery, deliveryHead, closeoutHead, retryWarning, readinessHold, landRefusal;
  try {
    if (active && previous.checkout === active.data.checkout && previous.publicationAdmissionError &&
        !cleanupAttempt(related) && !previous.revisionPublication && !previous.deliveryPublication) {
      const retry = checkReplacementRefusals(related, saved.evidence, active.data);
      const stages = related.filter(({ data }) => data.checkout === active.data.checkout).map(({ data }) => data);
      verifyReplacement(retry.land, active.data, replacementProgress(stages, active.data));
      retryWarning = retry.warning;
    } else {
      ({ publication, revisionReady, legacyInput, delivery, deliveryHead, closeoutHead, readinessHold, landRefusal } =
        publicationCheckpoint(related, saved.evidence, cwd, { allowMissing: true }));
      if (active && publication) {
        verifyReplacementPublication(related, active.data, publication, old => checkPriorLand(run, old, saved.evidence, active.data.prepared));
      } else if (active && !publication && !settledLand(previous)) {
        const stages = related.filter(({ data }) => data.checkout === active.data.checkout).map(({ data }) => data);
        const old = related.find(({ id }) => id === active.data.afterEntry).data;
        verifyReplacement(old, active.data, replacementProgress(stages, active.data));
      }
    }
  } catch (error) { hold(error.message); }
  if (publication?.removed) return { ...recovery, publication, ...(readinessHold && { readinessHold }) };
  if (completedLand(previous) && checkoutRemoved(previous)) {
    let merged;
    try { merged = observeMerged(previous); } catch (error) { hold(error.message); }
    if (merged) return { ...recovery, merged, latest: latest.id };
    if (previous.publication) hold('The original PR is no longer the open PR and no verified merge was found');
  }

  let candidate, refusal;
  try { refusal = refusedStage(saved.evidence, task); }
  catch (error) { hold(error.message); }
  try { requireRegisteredCheckout(cwd, previous); candidate = readCandidate(previous.checkout); }
  catch { hold(`the original checkout is unavailable: ${previous.checkout}`); }
  const expected = delivery ? { branch: delivery.branch, head: deliveryHead } : revisionReady ? publication : historyCandidate(previous);
  const branch = expected.branch ?? approval?.branch;
  const legacyEngineer = !refusal && !revisionReady && legacyReviewRequired(related.map(entry => entry.data), candidate.head);
  if (!branch || candidate.branch !== branch || candidate.head !== expected.head && !legacyEngineer ||
      approval?.branch && approval.branch !== branch) {
    hold(`checkout branch or HEAD differs from ${branch ?? 'the recorded branch'} at ${expected.head}`);
  }
  const reviewHead = !refusal && (legacyEngineer || approval && approvalRequiresReview(previous, candidate.head)) ? candidate.head : undefined;
  return { taskDir, run, task, ...evidence, file: saved.file, parent, previous, ledger,
    context: previous.context, repairsUsed,
    limit: refusal || reviewHead ? repairLimit : approval?.limit ?? repairLimit, ...(reviewHead && { reviewHead }),
    ...((prepared || publication) && { prepared }), ...(publication && { publication, revisionReady, legacyInput, ...(delivery && { delivery, deliveryHead, closeoutHead }), latest: latest.id }),
    ...(active && { reopening: active.data, originalCwd: saved.cwd }),
    ...(retryWarning && { retryWarning }), ...(readinessHold && { readinessHold }), ...(landRefusal && { landRefusal }),
    checkpoint: checkpoints.at(-1).id };
}

const unadmittedPublication = row => row.executionSettled === true && row.admitted === false &&
  row.session === null && row.effective === null && row.state === 'error' && row.reason === 'stage-publication-changed' &&
  row.acceptance === false && row.publicationAdmissionError && !row.publicationError && !row.settledCandidate &&
  row.repair === false;

const unchangedRevision = row => row.executionSettled === true && row.admitted === true &&
  row.state === 'completed' && row.reason === null && row.acceptance === false && row.repair === false &&
  !row.publicationError && !row.publicationAdmissionError && row.outputHead == null &&
  row.settledCandidate?.head === row.head && row.settledCandidate?.branch === row.branch;

const dispatchIdentity = row =>
  ['workflow', 'context', 'route', 'parent', 'task', 'attempt', 'role', 'checkout', 'base', 'branch', 'head',
    'provider', 'model', 'thinking', 'requestDigest'].every(key => typeof row[key] === 'string' && row[key].length > 0) &&
  row.route === 'upstream-sdk-stage' && /^[0-9a-f]{40}$/.test(row.head) && /^[0-9a-f]{64}$/.test(row.requestDigest) &&
  typeof row.repair === 'boolean' && Number.isSafeInteger(row.repairsUsed) && Number.isSafeInteger(row.repairLimit);

const replacementIdentity = (row, reopening) => dispatchIdentity(row) &&
  (row.role !== 'land' || row.publicationBase === reopening.merged.baseBranch);

const boundSettlement = row => dispatchIdentity(row) && row.executionSettled === true && row.admitted === true &&
  row.acceptance === false && sessionId.test(row.session) && row.session !== row.parent &&
  ['provider', 'model', 'thinking'].every(key => row.effective?.[key] === row[key]) &&
  row.reason !== 'stage-final-identity-mismatch' && !row.publicationAdmissionError;

const prerequisiteError = row => boundSettlement(row) && row.role === 'engineer' && !row.repair &&
  row.state === 'error' && row.upstreamStatus === 'error' && !row.settledCandidate && !row.publicationError;

const unverifiedLand = row => row.workflow === 'build' && row.role === 'land' && !row.repair && boundSettlement(row) &&
  row.state === 'error' && row.upstreamStatus === 'completed' && row.reason === 'stage-publication-unverified' &&
  typeof row.publicationError === 'string' && !!row.publicationError && row.publication === undefined;

const admittedDraft = (row, publication) => publication?.draft === true && publication.head === row.head &&
  publication.branch === row.branch && !!row.publicationBase && publication.baseBranch === row.publicationBase;
const unverifiedDraftLand = row => unverifiedLand(row) && admittedDraft(row, row.deliveryPublication);

function replacementCandidate(stages, request, reopening, engineer = replacementEngineer(stages, reopening)) {
  if (!engineer ||
      engineer.settledCandidate?.head !== request.head || engineer.settledCandidate?.branch !== request.branch ||
      request.head === reopening.onto) {
    throw Error('Use the changed replacement candidate from the latest settled Engineer');
  }
  // A settled non-repair assignment that leaves HEAD unchanged is not a new implementation.
  const changedBy = stages.findLastIndex(row => row.role === 'engineer' && row.admitted === true &&
    (row.repair || row.state === 'completed' && row.head !== row.settledCandidate?.head));
  const review = ['qa', 'land'].includes(request.role) ? stages.slice(changedBy + 1).findLast(row =>
    row.role === 'reviewer' && row.admitted === true && row.executionSettled === true && row.state === 'completed' &&
    row.head === request.head && row.branch === request.branch) : undefined;
  if (request.role === 'land' && !review) throw Error('The reopened TASK needs fresh independent Review of this candidate');
  return [engineer, stages[changedBy], review];
}

function settledAssessorFailure(row) {
  if (!['reviewer', 'qa'].includes(row.role) || row.executionSettled !== true || row.acceptance !== false ||
      !row.id || !printable(row.id) || typeof row.admitted !== 'boolean') return false;
  // The finalization catch saves a settled error without the SDK status or session fields.
  if (row.upstreamStatus === undefined) {
    return row.state === 'error' && !!row.reason && printable(row.reason) && row.session === undefined && row.effective === undefined;
  }
  if (!sdkTerminalStatus(row.upstreamStatus)) throw unsettledAttempt(row, 'The saved SDK status is not terminal. ');
  // Binding records a session and its model before the first prompt is admitted.
  const bound = !!row.session && printable(row.session) && ['provider', 'model', 'thinking'].every(key => row.effective?.[key] === row[key]);
  const unbound = row.session === null && row.effective === null;
  if (!(bound || !row.admitted && unbound)) return false;
  if (row.state === 'error') return !row.admitted || row.upstreamStatus === 'error' || !!row.reason && printable(row.reason);
  return row.admitted && row.state !== 'completed' && sdkTerminalStatus(row.state);
}

const unsettledAttempt = (row, detail = '') => Error(
  `Cannot verify that the ${row.role ?? 'SDK'} attempt ${row.attempt ? `at ${row.attempt}` : 'in this Build'} settled. ${detail}` +
  'Open the original Pi session with /resume and check whether that worker is still running or left unresolved effects. Do not start another attempt until verified.');

function checkReplacementRefusals(attempts, entries, reopening, checkReceipt = () => {}) {
  const anchor = attempts.findIndex(entry => entry.id === reopening.afterEntry);
  const land = attempts[anchor]?.data, last = attempts.at(-1).data;
  if (!completedLand(land) || !validReopening(land, reopening) || anchor === attempts.length - 1) {
    throw Error(last.publicationAdmissionError);
  }
  const mismatch = () => Error('The unadmitted replacement does not match its dispatch and reopening checkpoint');
  if (!unadmittedPublication(last)) throw mismatch();
  let index = attempts.length - 1, warning;
  // These outcomes did not replace the verified candidate. A pre-dispatch outcome has no paired row.
  while (index > anchor && attempts[index].data.state !== 'completed') {
    const entry = attempts[index], outcome = entry.data, dispatch = attempts[index - 1];
    if (outcome.executionSettled !== true || outcome.state === 'uncertain') throw unsettledAttempt(outcome);
    const noDispatch = outcome.state === 'not-started';
    const noPublication = !outcome.publication && !outcome.publicationError && !outcome.publicationAdmissionError && !outcome.settledCandidate;
    const assessorFailure = !noDispatch && noPublication && settledAssessorFailure(outcome);
    const notStarted = noDispatch && outcome.executionSettled === true && outcome.admitted === false && outcome.id === null &&
      outcome.acceptance === false && outcome.session === undefined && outcome.effective === undefined && noPublication &&
      !attempts.some(other => other !== entry && other.data.attempt === outcome.attempt);
    const start = noDispatch ? entry : dispatch;
    if (!(noDispatch ? notStarted && replacementIdentity(outcome, reopening) :
        (unadmittedPublication(outcome) || assessorFailure) && index - 1 > anchor &&
        matchesDispatch(dispatch.data, outcome) && replacementIdentity(dispatch.data, reopening)) ||
        outcome.role !== last.role || outcome.head !== last.head || outcome.revisionPublication !== undefined ||
        ['workflow', 'parent', 'task', 'base', 'context'].some(key => outcome[key] !== land[key]) ||
        dirname(outcome.attempt) !== dirname(land.attempt) || outcome.checkout !== reopening.checkout || outcome.branch !== reopening.branch) {
      throw mismatch();
    }
    const history = entries.slice(0, entries.indexOf(start));
    const preceding = outstandingAttempt(history.filter(entry => attemptEntry(entry) && entry.data.task === last.task));
    if (preceding) throw unsettledAttempt(preceding);
    stageHistory(history, outcome, land.parent, undefined, reopening);
    checkReceipt(outcome);
    if (assessorFailure && outcome.state !== 'error' && outcome.state !== outcome.upstreamStatus) {
      warning ??= `The settled ${outcome.role} attempt at ${outcome.attempt} is labelled ${outcome.state} in Fight and ${outcome.upstreamStatus} in the SDK. The verified evidence allows only the refused role to retry; this is not acceptance.`;
    }
    index -= noDispatch ? 1 : 2;
  }
  if (index === anchor) {
    if (last.role !== 'engineer' || last.head !== reopening.onto) throw mismatch();
  } else {
    const previous = attempts[index].data;
    const { head, branch } = historyCandidate(previous);
    if (!['reviewer', 'qa', 'land'].includes(last.role) || previous.executionSettled !== true || previous.admitted !== true ||
        previous.state !== 'completed' || previous.role === 'land' || previous.checkout !== reopening.checkout ||
        head !== last.head || branch !== last.branch) throw mismatch();
    const stages = attempts.slice(anchor + 1, index + 1).map(entry => entry.data).filter(row => row.checkout === reopening.checkout);
    const proof = replacementCandidate(stages, last, reopening);
    for (const row of new Set([previous, ...proof])) if (row) checkReceipt(row);
  }
  return { land, warning };
}

const lostDraftOutput = row => unverifiedLand(row) && !row.cleanupOnly && (row.landAdmission || row.deliveryPublication && row.landHead);

// A later assessment cannot erase a draft checkpoint by omitting its publication subject.
function anchoredDraft(attempts) {
  const row = attempts.findLast(({ data }) => data.role === 'land' && data.admitted === true)?.data;
  return row && (settledLand(row) && row.publication?.draft || lostDraftOutput(row));
}

function observedLandOutput(attempts, index, checkReceipt) {
  const row = attempts[index].data, dispatch = attempts[index - 1]?.data;
  const admission = row.landAdmission ?? row.deliveryPublication;
  if (!matchesDispatch(dispatch, row) || !dispatchIdentity(dispatch) ||
      !isDeepStrictEqual(dispatch.landAdmission ?? dispatch.deliveryPublication, admission)) {
    throw Error('The Land outcome does not match its original dispatch and admission');
  }
  checkReceipt(row);
  if (!admittedDraft(row, admission) || !admission.pr) {
    throw Error('Land’s publication outcome is unknown: no exact draft at the Land input was bound at admission');
  }
  const head = row.landHead ?? row.retiredHead;
  if (!/^[0-9a-f]{40}$/.test(head)) throw Error('Land did not record a verified local output commit');
  const { pr, baseBranch, branch } = admission;
  return { pr, baseBranch, branch, head, draft: true };
}

function cleanupAttempt(attempts) {
  const previous = attempts.at(-1)?.data, dispatch = attempts.at(-2)?.data;
  return previous?.cleanupOnly === true || dispatch?.cleanupOnly === true && dispatch.attempt === previous?.attempt;
}

function checkCleanupAdmission(start, row, preflight = false) {
  const expected = row.landAdmission;
  if ((!preflight && (!matchesDispatch(start, row) || start.cleanupOnly !== true || !isDeepStrictEqual(start.landAdmission, expected))) ||
      row.cleanupOnly !== true || row.role !== 'land' || row.repair !== false ||
      !expected?.pr || expected.draft || expected.head !== row.head || expected.branch !== row.branch ||
      expected.baseBranch !== row.publicationBase || settledLand(row) && !isDeepStrictEqual(row.publication, expected)) {
    throw Error('The cleanup outcome does not match its original ready PR dispatch and admission');
  }
}

function checkCleanupRefusal(entries, outcome, dispatch) {
  const row = outcome.data;
  const publicationRefusal = unadmittedPublication(row) && row.upstreamStatus === 'error' && row.id;
  const prerequisiteRefusal = !publicationRefusal && refusedStage(entries.slice(0, entries.indexOf(outcome) + 1), row.task) === row;
  const preflight = prerequisiteRefusal && row.state === 'not-started';
  const start = preflight ? outcome : dispatch;
  checkCleanupAdmission(start?.data, row, preflight);
  if (row.admitted !== false || !(publicationRefusal || prerequisiteRefusal) || !dispatchIdentity(start.data) ||
      row.publication !== undefined || row.landHead !== undefined || row.retiredHead !== undefined) throw unsettledAttempt(row);
  return start;
}

function publicationCheckpoint(attempts, entries, cwd, { checkReceipt = () => {}, allowMissing = false } = {}) {
  const previous = attempts.at(-1).data;
  if (cleanupAttempt(attempts)) {
    if (previous.executionSettled !== true) throw unsettledAttempt(previous);
    const expected = previous.landAdmission;
    if (previous.admitted === false) {
      let prefix = attempts;
      const refusals = [];
      // No worker bound. Keep the previously verified cleanup subject across each matching refusal.
      while (cleanupAttempt(prefix) && prefix.at(-1).data.admitted === false) {
        const outcome = prefix.at(-1), { data: row } = outcome;
        const start = checkCleanupRefusal(entries, outcome, prefix.at(-2));
        if (!isDeepStrictEqual(row.landAdmission, expected)) throw unsettledAttempt(row);
        checkReceipt(row);
        refusals.push({ row, start });
        prefix = prefix.slice(0, start === outcome ? -1 : -2);
      }
      if (!prefix.length) throw Error('The cleanup refusal has no verified ready publication to resume');
      const prior = prefix.at(-1).data;
      if (['parent', 'task', 'base', 'checkout', 'branch', 'context'].some(key => previous[key] !== prior[key])) {
        throw Error('The cleanup refusal belongs to a different Build or checkout');
      }
      checkReceipt(prior);
      const checkpoint = publicationCheckpoint(prefix, entries, cwd, { checkReceipt });
      const { publication: anchor, revisionReady, delivery, cleanupPending } = checkpoint;
      const { removed, ...original } = anchor ?? {};
      if (removed || !(revisionReady || delivery || cleanupPending) || !isDeepStrictEqual(original, expected)) {
        throw Error('The cleanup refusal does not match the original ready publication');
      }
      for (const [index, { row, start }] of refusals.reverse().entries()) {
        const history = entries.slice(0, entries.indexOf(start));
        const reopening = history.findLast(entry => reopeningEntry(entry) && entry.data.task === row.task)?.data;
        stageHistory(history, row, previous.parent, () => expected, reopening, () => index === 0 ? checkpoint : undefined);
      }
      if (checkpoint.readinessHold) return checkpoint;
      const publication = verifyReadyCleanup(previous, expected, false);
      return { publication: { ...publication, removed: false }, revisionReady: false, cleanupPending: true };
    }
    checkCleanupAdmission(attempts.at(-2)?.data, previous);
    checkReceipt(previous);
    if (unverifiedLand(previous)) {
      const removed = checkoutRemoved(previous);
      const publication = verifyReadyCleanup(previous, expected, removed);
      return { publication: { ...publication, removed }, revisionReady: false, cleanupPending: true };
    }
    if (!settledLand(previous)) throw unsettledAttempt(previous);
  }
  if (previous.publication?.draft || previous.deliveryPublication && !settledLand(previous) || lostDraftOutput(previous) ||
      anchoredDraft(attempts)) {
    const index = attempts.findLastIndex(({ data }) => settledLand(data) && data.publication?.draft || lostDraftOutput(data));
    const row = attempts[index]?.data;
    if (!row || previous.executionSettled !== true) throw Error('The original draft outcome is not settled');
    const recovered = !row.publication;
    const anchor = recovered ? { ...row, publication: observedLandOutput(attempts, index, checkReceipt) } : row;
    const closeoutHead = draftCloseoutHead(anchor, anchor.publication);
    // A repeated Land observation at the same input and output does not start a new subject.
    let startIndex = index;
    while (startIndex > 0) {
      const current = attempts[startIndex].data;
      if (current.head !== anchor.publication.head || !isDeepStrictEqual(current.deliveryPublication, anchor.publication)) break;
      const prior = attempts.slice(0, startIndex).findLastIndex(({ data }) => settledLand(data) && data.publication?.draft || lostDraftOutput(data));
      if (prior < 0) break;
      const earlier = attempts[prior].data;
      if (earlier.checkout !== anchor.checkout) break;
      if (!earlier.publication && (earlier.landHead ?? earlier.retiredHead) !== anchor.publication.head) break;
      if (!isDeepStrictEqual(earlier.publication ?? observedLandOutput(attempts, prior, checkReceipt), anchor.publication)) break;
      checkReceipt(earlier);
      startIndex = prior;
    }
    // The published draft and local candidate can diverge while a confirmed defect is being repaired.
    // Recover both from the original draft and its matched settlements, never from live HEAD alone.
    let published = anchor.publication, supplied;
    // Keep the bound Land attempt, not just its head, across evidence work and no-start refusals.
    let unreadLand = recovered ? { row, head: published.head } : undefined;
    let deliveryHead = published.head, deliveryReviewed = false, repairsUsed = attempts[startIndex].data.repairsUsed;
    const refusals = new Map();
    for (let i = startIndex + 1; i < attempts.length; i++) {
      const start = attempts[i], dispatch = start.data;
      const history = entries.slice(0, entries.indexOf(start));
      const refusal = refusedStage(history, anchor.task);
      const preflightRefusal = dispatch.state === 'not-started' && dispatch === refusedStage(entries.slice(0, entries.indexOf(start) + 1), anchor.task);
      const settlement = preflightRefusal ? start : attempts[++i];
      const outcome = settlement?.data;
      if (!outcome || outcome.executionSettled !== true || outcome.state === 'uncertain' ||
          !preflightRefusal && !matchesDispatch(dispatch, outcome) ||
          !(isDeepStrictEqual(outcome.deliveryPublication, published) ||
            supplied && isDeepStrictEqual(outcome.deliveryPublication, { ...published, head: supplied })) || outcome.head !== deliveryHead ||
          outcome.repairsUsed !== repairsUsed + (outcome.repair && !refusal ? 1 : 0) || outcome.repair && outcome.role !== 'engineer' ||
          ['parent', 'task', 'base', 'checkout', 'branch', 'context'].some(key => outcome[key] !== anchor[key])) {
        throw Error('The delivery attempt does not match the original draft');
      }
      checkReceipt(outcome);
      const noStart = outcome.admitted === false &&
        refusedStage(entries.slice(0, entries.indexOf(settlement) + 1), anchor.task) === outcome;
      const assessor = ['reviewer', 'qa'].includes(outcome.role);
      const land = outcome.role === 'land' && !outcome.cleanupOnly;
      const settledAssessor = assessor && boundSettlement(outcome) && sdkTerminalStatus(outcome.upstreamStatus) &&
        sdkTerminalStatus(outcome.state) && !outcome.settledCandidate && !outcome.publication && !outcome.publicationError;
      const settledDelivery = land && boundSettlement(outcome) && (settledLand(outcome) || unverifiedDraftLand(outcome));
      if (outcome.deliveryPublication.head !== published.head && !refusals.has('land')) refusals.clear();
      const held = refusals.get('land') ?? refusals.get(outcome.role);
      if (held && (!(assessor || land) || outcome.repair || outcome.head !== held.head ||
          outcome.repairLimit !== held.repairLimit || !isDeepStrictEqual(outcome.deliveryPublication, held.deliveryPublication)) ||
          refusals.size && (assessor || land) && !(noStart || settledAssessor || settledDelivery ||
            unadmittedPublication(outcome) && dispatchIdentity(dispatch))) throw unsettledAttempt(outcome);
      if ((assessor || land) && noStart) {
        if (!dispatchIdentity(dispatch) || outcome.repair !== false || outcome.deliveryPublication.draft !== true ||
            outcome.publicationBase !== outcome.deliveryPublication.baseBranch) throw unsettledAttempt(outcome);
        refusals.set(outcome.role, outcome);
      } else if (settledAssessor || settledDelivery) refusals.delete(outcome.role);
      if (dispatch.cleanupOnly || outcome.cleanupOnly) {
        checkCleanupRefusal(entries, settlement, start);
        const { draft: _draft, ...ready } = outcome.deliveryPublication;
        if (!isDeepStrictEqual(outcome.landAdmission, ready)) throw Error('The cleanup refusal does not match the original delivery subject');
      }
      if (outcome.role === 'land' && outcome.admitted === true) {
        unreadLand = !preflightRefusal && unverifiedDraftLand(outcome) && !outcome.cleanupOnly &&
          dispatchIdentity(dispatch) && dispatch.publicationBase === outcome.publicationBase &&
          isDeepStrictEqual(dispatch.deliveryPublication, outcome.deliveryPublication) ? { row: outcome, head: outcome.head } : undefined;
      }
      if (outcome.deliveryPublication.head !== published.head) {
        published = outcome.deliveryPublication;
        if (unreadLand?.head !== published.head) unreadLand = undefined;
        supplied = undefined;
      }
      repairsUsed = outcome.repairsUsed;
      const output = outcome.settledCandidate;
      if (output) {
        if (outcome.role !== 'engineer' || outcome.admitted !== true || outcome.state !== 'completed' || output.branch !== anchor.branch) {
          throw Error('The draft repair did not record a verified candidate');
        }
        if (output.head !== deliveryHead) {
          git(anchor.base, 'merge-base', '--is-ancestor', deliveryHead, output.head);
          deliveryHead = output.head;
          refusals.clear();
          unreadLand = undefined;
          deliveryReviewed = false;
          supplied = undefined;
        }
      }
      // A settled prerequisite can explain a matching draft update, not a verdict or permission to publish.
      if (deliveryReviewed && deliveryHead !== published.head && outcome.role === 'engineer' && !outcome.repair &&
          (prerequisiteError(outcome) || output?.head === outcome.head && boundSettlement(outcome) &&
            outcome.upstreamStatus === 'completed' && !outcome.reason && !outcome.publicationError)) {
        supplied = deliveryHead;
      }
      if (outcome.role === 'reviewer' && outcome.admitted === true) {
        deliveryReviewed = outcome.state === 'completed' && !outcome.reason;
      }
    }
    if (!recovered) checkReceipt(anchor);
    const removed = checkoutRemoved(anchor);
    if (removed && !closeoutHead) throw Error('The checkout was retired without a verified TASK closeout');
    const unread = unreadLand?.head === published.head ? unreadLand.row : undefined;
    if (removed && previous !== row && previous.publicationError && !unread) {
      throw Error('The checkout disappeared before a verified delivery settlement');
    }
    if (!removed) requireRegisteredCheckout(cwd, anchor);
    const candidate = !removed && readCandidate(anchor.checkout);
    if (candidate && candidate.branch !== anchor.branch) throw Error('The original draft branch changed');
    const actual = unread ? recoverDraftDelivery(unread, published, removed) :
      removed && !recovered && published.head === anchor.publication.head && !supplied ? recoverPublication(anchor, candidate, true) :
      reconcileDraft(anchor, published, supplied, recovered || !closeoutHead);
    if (removed && (actual.draft || !unread && actual.head !== anchor.publication.head)) {
      throw Error('The checkout disappeared before a verified delivery settlement');
    }
    if (deliveryHead !== actual.head && !actual.draft || candidate && candidate.head !== deliveryHead) {
      throw Error('The original PR must stay in draft and the checkout must match the settled repair');
    }
    const landRefusal = refusals.get('land');
    if (actual.head !== published.head && actual.head === supplied && !landRefusal) refusals.clear();
    if ([...refusals.values()].some(refusal => ['pr', 'baseBranch', 'branch', 'head']
        .some(key => actual[key] !== refusal.deliveryPublication[key]))) {
      throw Error('The exact draft subject of an admission refusal changed');
    }
    if (candidate && (refusals.size || !actual.draft || recovered || !closeoutHead || actual.head !== published.head) && revisionEdits(anchor.checkout)) {
      throw Error('The retained Land checkout is not clean');
    }
    let readinessHold;
    if (!actual.draft) {
      if (unread && closeoutHead) {
        const evidenceDir = taskEvidenceDir(unread.base, unread.task, dirname(unread.context));
        // Fill a missing observation from the original handoff, never override conflicting saved proof.
        const evidence = Object.hasOwn(unread, 'landReadiness') ? unread : { ...unread, landReadiness: readinessObservation(evidenceDir) };
        readinessHold = draftReadinessHold(evidence, actual, evidenceDir);
      } else {
        readinessHold = draftReadinessHold(undefined, actual);
        if (!closeoutHead) readinessHold += '. The PR appears ready without a verified TASK closeout';
      }
    }
    return { publication: { ...actual, removed }, revisionReady: false, delivery: anchor.publication,
      deliveryHead, deliveryReviewed, closeoutHead, readinessHold, landRefusal, refusals };
  }
  if (previous.publicationError) {
    throw new Error('Land’s publication outcome is unknown. Verify the remote branch and PR before another publication.');
  }
  const retries = [];
  let land = previous;
  const canRetry = row => row.role === 'engineer' && row.revisionPublication &&
    (unadmittedPublication(row) || unchangedRevision(row));
  if (previous.publicationAdmissionError && !previous.revisionPublication && unadmittedPublication(previous)) return {};
  if (previous.publicationAdmissionError || canRetry(previous)) {
    let index = attempts.length - 1;
    while (index >= 0 && canRetry(attempts[index].data)) {
      const { data: row } = attempts[index--];
      if (!matchesDispatch(attempts[index--]?.data, row)) {
        throw new Error('The revision outcome disagrees with its original dispatch');
      }
      retries.push(row);
    }
    const anchor = attempts[index];
    if (!retries.length || !completedLand(anchor?.data)) {
      throw new Error('The revision has no matching completed Land');
    }
    land = anchor.data;
    const approval = approvalAfter(entries, land.task, anchor);
    if (land.publicationError || land.publicationAdmissionError || approval && !matchesRepairApproval(approval, land) ||
        retries.some(row => ['workflow', 'parent', 'base', 'checkout', 'branch', 'context', 'repairsUsed'].some(key => row[key] !== land[key]) ||
          dirname(row.attempt) !== dirname(land.attempt) || row.repairLimit !== (approval?.limit ?? land.repairLimit))) {
      throw new Error('The revision attempt disagrees with the original Land subject or repair accounting');
    }
    for (const row of [land, ...retries.slice(1)]) checkReceipt(row);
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
    if (retries.length) throw new Error('The original revision checkout is unavailable');
    if (!land.publication) return {};
  } else {
    requireRegisteredCheckout(cwd, land);
    candidate = readCandidate(land.checkout);
    if (candidate.branch !== land.branch) throw new Error(`the original checkout branch changed from ${land.branch}`);
  }
  const publication = recoverPublication(land, candidate, removed, removed && allowMissing);
  if (retries.some(row => !publication || row.head !== publication.head || !isDeepStrictEqual(row.revisionPublication, publication))) {
    throw new Error('The revision attempt disagrees with the original publication');
  }
  return { publication: publication && { ...publication, removed }, revisionReady: !!publication,
    legacyInput: publication && land.publication === undefined ? land.head : undefined };
}

function replacementSlug(row, merged) {
  return `${row.task.toLowerCase()}-after-pr-${merged.pr.split('/').at(-1)}`;
}

function validReopening(row, data) {
  const { merged } = data;
  return /^https:\/\/github\.com\/[\w.-]+\/[\w.-]+\/pull\/[1-9]\d*$/.test(merged?.pr) &&
    data.task === row.task && data.context === row.context && data.previousCheckout === row.checkout &&
    data.checkout !== row.checkout && typeof data.prepared === 'boolean' &&
    data.branch === `feature/${replacementSlug(row, merged)}` &&
    [legacyWorktreeRoot(row.base), siblingWorktreeRoot(row.base)]
      .some(root => data.checkout === join(root, replacementSlug(row, merged))) &&
    ['onto', 'published', 'revision'].every(key => /^[\da-f]{40}$/.test(data[key])) &&
    data.record === `planning/tasks/${row.task.slice(5)}-TASK.md`;
}

function checkOutcomeReceipt(row) {
  let receipt;
  try { receipt = JSON.parse(readDocument(join(row.attempt, 'sdk-outcome.json'))); }
  catch { throw new Error('The original SDK outcome is missing or unreadable'); }
  if (!isDeepStrictEqual(receipt, row)) throw new Error('The original SDK outcome disagrees with Pi history');
}

function replacementEngineer(stages, reopening) {
  const pending = [...new Map(stages.map(row => [row.attempt, row])).values()].find(row => row.executionSettled !== true);
  if (pending) throw unsettledAttempt(pending);
  const failures = [];
  for (let i = stages.length - 1; i >= 0; i--) {
    const row = stages[i];
    if (row.role !== 'engineer' || row.admitted !== true) continue;
    if (row.state === 'completed' && row.executionSettled === true) {
      if (failures.length) {
        checkOutcomeReceipt(row);
        const head = row.settledCandidate?.head;
        const current = readCandidate(reopening.checkout);
        if (!head || row.settledCandidate.branch !== reopening.branch || current.head !== head || current.branch !== reopening.branch ||
            failures.some(failure => failure.head !== head || failure.branch !== current.branch) || revisionEdits(reopening.checkout)) {
          throw Error('The prerequisite stopped and the checkout changed; reconcile the checkout with the verified candidate');
        }
      }
      return row;
    }
    // Only a bound non-repair error on an unchanged implementation can leave the prior candidate in force.
    if (!prerequisiteError(row) || !matchesDispatch(stages[i - 1], row)) {
      throw unsettledAttempt(row, 'The prior implementation cannot be reused. ');
    }
    checkOutcomeReceipt(row);
    failures.push(row);
  }
  if (failures.length) throw Error('No settled implementation precedes the prerequisite error');
}

function replacementProgress(stages, reopening, engineer = replacementEngineer(stages, reopening)) {
  const prior = stages.findLast(row => row.replacementPublication?.head)?.replacementPublication;
  const candidate = engineer?.settledCandidate;
  const supplied = candidate?.branch === reopening.branch && candidate.head !== reopening.onto ? candidate.head : undefined;
  return { prior, supplied };
}

function verifyReplacementRemote(row, data, onto, { prior, supplied, exact = false } = {}) {
  const baseRef = 'refs/heads/develop', branchRef = `refs/heads/${data.branch}`, originalRef = `refs/heads/${row.branch}`;
  const locator = `origin/${originalRef}`;
  if (branchRef === originalRef) throw Error(`The replacement branch matches the original remote branch ${locator}; reconcile before retrying`);
  let remote;
  try { remote = git(row.base, 'ls-remote', '--refs', 'origin', baseRef, branchRef, originalRef).split('\n'); }
  catch { throw Error(`Could not verify the current base, replacement branch and original remote branch ${locator}; preserve the branches and retry the same Build`); }
  const original = remote.filter(line => line.endsWith(`\t${originalRef}`));
  if (original.length && (original.length !== 1 || ![data.published, data.merged.head].some(head => original[0] === `${head}\t${originalRef}`))) {
    throw Error(`Original remote branch ${locator} is not at the verified Land closeout or merged PR head; preserve it and reconcile before retrying this Build`);
  }
  const replacement = remote.filter(line => line.endsWith(`\t${branchRef}`));
  const empty = !replacement.length && !prior;
  const head = replacement[0]?.split('\t')[0];
  if (remote.filter(line => !original.includes(line) && !replacement.includes(line)).join('\n') !== `${onto}\t${baseRef}` ||
      !empty && (replacement.length !== 1 || ![prior?.head, supplied].some(allowed => allowed && replacement[0] === `${allowed}\t${branchRef}`))) {
    throw Error('Origin develop or the replacement branch changed; reconcile and retry the same Build');
  }
  const open = initialPublication({ ...row, head: data.onto, branch: data.branch }, 'develop', data.record, data.merged.pr, prior?.pr);
  const draft = exact ? !!prior.draft : true;
  if (open?.pr && (!head || !!open.draft !== draft || open.head !== head)) {
    throw Error(`The replacement PR ${open.pr} does not match the verified draft and remote head; reconcile before dispatch`);
  }
  return head && { head, ...(open?.pr && { pr: open.pr }) };
}

function verifyReplacement(land, reopening, progress) {
  if (!checkoutRemoved(land) || !isDeepStrictEqual(observeMerged(land), reopening.merged)) throw Error('The original merged publication changed');
  // Approval comes from origin/develop, not evidence written on the replacement branch.
  const proof = reopenedTask(land, reopening.merged);
  if (proof.closed || proof.revision !== reopening.revision || proof.published !== reopening.published) {
    throw Error('The approved TASK revision changed on origin/develop; preserve the candidate and reconcile before dispatch');
  }
  const publication = verifyReplacementRemote(land, reopening, proof.onto, progress);
  git(land.base, 'merge-base', '--is-ancestor', reopening.onto, proof.onto);
  return publication;
}

function verifyReplacementPublication(attempts, reopening, publication, checkOriginal = () => {}) {
  const old = attempts.find(({ id }) => id === reopening.afterEntry)?.data;
  if (!completedLand(old) || !validReopening(old, reopening) || publication.branch !== reopening.branch) {
    throw Error('The original merged publication or replacement branch is unverified');
  }
  checkOriginal(old);
  verifyReplacement(old, reopening, { prior: publication, exact: true });
}

export function prepareReopening(run, append, entries = [], authorizeCheckout) {
  const { previous, parent, taskDir, merged } = run;
  if (!ownsBuild(taskDir, parent, run.run)) throw Error('The original Build lock is required to prepare the reopened TASK');
  const base = previous.base;
  checkPriorLand(run.run, previous, entries, run.reopening?.prepared ?? run.prepared);
  if (!checkoutRemoved(previous) || !isDeepStrictEqual(observeMerged(previous), merged)) throw Error('The retired checkout or merged PR changed');
  try {
    execFileSync('git', ['-C', base, 'fetch', '--no-tags', 'origin', 'refs/heads/develop:refs/remotes/origin/develop'],
      { stdio: ['ignore', 'pipe', 'pipe'], timeout: 60000 });
  } catch { throw Error('Could not fetch origin/develop; verify that remote and retry the same Build'); }
  const proof = reopenedTask(previous, merged);
  if (proof.closed && !run.reopening) return;
  if (run.reopening && (proof.closed || proof.revision !== run.reopening.revision || proof.published !== run.reopening.published)) {
    throw Error('The reopened TASK revision changed since preparation; reconcile the original Build');
  }
  const slug = replacementSlug(previous, merged);
  const checkout = run.reopening?.checkout ?? join(allocationRoot(base), slug);
  authorizeCheckout?.(checkout);
  const target = { checkout, branch: `feature/${slug}` };
  const branchRef = `refs/heads/${target.branch}`;
  const data = run.reopening ?? { task: run.task, context: run.context, afterEntry: run.latest,
    prepared: !!run.prepared, previousCheckout: previous.checkout,
    merged, ...proof, ...target };
  const exists = path => {
    try { lstatSync(path); return true; } catch (error) { if (missing(error)) return false; throw error; }
  };
  const local = git(base, 'for-each-ref', '--format=%(refname) %(objectname)', branchRef).split('\n')
    .find(line => line.startsWith(`${branchRef} `))?.split(' ')[1];
  if (!run.reopening && (exists(target.checkout) || local)) throw Error(`Replacement ${target.branch} or ${target.checkout} already exists without this Build's checkpoint`);
  verifyReplacementRemote(previous, data, proof.onto);
  const root = dirname(target.checkout);
  requireCanonicalDirectories(root);
  if (!run.reopening) append(reopeningType, data); // Save the exact intent before Git can create anything.
  git(base, 'merge-base', '--is-ancestor', data.onto, proof.onto);
  mkdirSync(root, { recursive: true, mode: 0o700 });
  if (realpathSync(root) !== root) throw Error(`Replacement worktree parent is not canonical: ${root}`);
  if (!exists(target.checkout)) {
    if (local && local !== data.onto || git(base, 'worktree', 'list', '--porcelain', '-z').split('\0')
      .some(row => row === `branch ${branchRef}` || row === `worktree ${target.checkout}`)) throw Error('Replacement branch or registration conflicts with the saved preparation');
    git(base, '-c', 'core.hooksPath=/dev/null', 'worktree', 'add', ...(local ? [target.checkout, target.branch] : ['-b', target.branch, target.checkout, data.onto]));
  }
  requireRegisteredCheckout(base, { base, checkout: target.checkout });
  const candidate = readCandidate(target.checkout);
  if (candidate.head !== data.onto || candidate.branch !== data.branch || revisionEdits(target.checkout)) {
    throw Error('Replacement checkout differs from the saved clean preparation; preserve it and reconcile before dispatch');
  }
  return data;
}

function checkPriorLand(run, land, entries, prepared) {
  const receipt = JSON.parse(readDocument(join(land.attempt, 'sdk-outcome.json'))), ledger = readDocument(join(run, 'ledger.md'));
  if (!isDeepStrictEqual(receipt, land)) throw Error('The original Land receipt disagrees with Pi history');
  const native = entries.some(entry => entry.type === 'custom' && entry.customType === intakeType &&
    entry.data.task === land.task && entry.data.run === run);
  const attempts = entries.filter(entry => attemptEntry(entry) && entry.data.workflow === 'build' &&
    entry.data.task === land.task && entry.data.parent === land.parent && entry.data.base === land.base &&
    entry.data.context === land.context && dirname(entry.data.attempt) === run);
  reconcilePreparedStart(run, ledger, attempts, { native, required: prepared });
}

// Bind inferred legacy output to this recovery, without changing its settled entry or receipt.
export const recoveredPublications = new WeakMap();
export const revisionEdits = checkout => gitOutput(checkout, '--no-optional-locks', '-c', 'core.quotePath=true', 'status', '--porcelain=v1',
  '--untracked-files=all', '--ignore-submodules=none').trimEnd();

// Only the last admitted, settled Engineer on this unchanged publication can leave resumable edits.
export function pendingRevision(previous) {
  if (previous.role !== 'engineer' || previous.revisionPublication?.head !== previous.head || !unchangedRevision(previous)) return;
  const snapshot = revisionSnapshot(previous.checkout);
  if (!snapshot.digest) return;
  const recorded = previous.settledCandidate.edits;
  if (recorded !== undefined && recorded !== snapshot.digest) {
    throw Error('Pending local edits differ from the verified Engineer outcome or could not be recorded. Preserve them and reconcile the checkout.');
  }
  return { ...snapshot, legacy: recorded === undefined };
}

export function checkPublicationStage(ctx, request, entries) {
  if (request.workflow !== 'build') return;
  const attempts = entries.filter(entry => attemptEntry(entry) && entry.data.task === request.task && entry.data.workflow === 'build');
  const latest = attempts.at(-1);
  if (!latest) return;
  const previous = latest.data;
  const pinned = recoveredPublications.get(ctx.sessionManager);
  const reopening = entries.findLast(entry => reopeningEntry(entry) && entry.data.task === request.task)?.data;
  const cleanup = cleanupAttempt(attempts);
  // Once Land could affect the replacement PR, reconcile its outcome like any other publication.
  if (reopening && !cleanup && !attempts.some(({ data }) => data.checkout === reopening.checkout && data.role === 'land' && data.admitted === true)) {
    const old = attempts.find(entry => entry.id === reopening.afterEntry)?.data;
    const stages = attempts.filter(entry => entry.data.checkout === reopening.checkout).map(entry => entry.data);
    const run = dirname(request.context), taskDir = dirname(run);
    const check = () => {
      let warning;
      if (!completedLand(old) || !validReopening(old, reopening) || old.parent !== ctx.sessionManager.getSessionId() ||
          request.context !== reopening.context || request.base !== old.base || request.checkout !== reopening.checkout ||
          request.branch !== reopening.branch || request.record !== join(request.checkout, reopening.record) ||
          !ownsBuild(taskDir, old.parent, run)) throw Error('The reopened TASK does not match the lock and recorded replacement target');
      checkPriorLand(run, old, entries, reopening.prepared);
      if (previous.checkout === reopening.checkout && previous.publicationAdmissionError) {
        ({ warning } = checkReplacementRefusals(attempts, entries, reopening, row => {
          if (!isDeepStrictEqual(JSON.parse(readDocument(join(row.attempt, 'sdk-outcome.json'))), row)) {
            throw Error('The unadmitted replacement outcome disagrees with Pi history');
          }
        }));
        if (request.role !== previous.role) throw Error(`Retry the refused replacement stage: ${previous.role}`);
      }
      const engineer = replacementEngineer(stages, reopening);
      const replacementPublication = verifyReplacement(old, reopening, replacementProgress(stages, reopening, engineer));
      if (!engineer) {
        if (request.role !== 'engineer' || request.repair || request.head !== reopening.onto || revisionEdits(request.checkout)) {
          throw Error('Only a fresh Engineer on the verified replacement base can start the reopened TASK');
        }
      } else {
        replacementCandidate(stages, request, reopening, engineer);
        git(old.base, 'merge-base', '--is-ancestor', reopening.onto, request.head);
      }
      return { warning, replacementPublication };
    };
    const { warning, replacementPublication } = check();
    if (warning && ctx.hasUI) ctx.ui.notify(warning, 'warning');
    return { reopening, replacementPublication, check() {
      if (!isDeepStrictEqual(check().replacementPublication, replacementPublication)) {
        throw Error('Replacement publication changed since dispatch preflight');
      }
    } };
  }
  const hold = reason => {
    throw new Error(`${reason}. Reconcile the original Build and same open PR; do not replay a settled stage`);
  };
  if (!(previous.role === 'land' && previous.admitted === true || previous.revisionPublication || previous.publicationAdmissionError ||
        previous.deliveryPublication || cleanup || anchoredDraft(attempts))) return;
  if (previous.parent !== ctx.sessionManager.getSessionId() || dirname(previous.attempt) !== dirname(request.context) ||
      previous.context !== request.context || previous.checkout !== request.checkout || previous.base !== request.base) {
    hold('The publication belongs to another attempt, session or checkout');
  }
  const run = dirname(request.context);
  const native = entries.some(entry => entry.type === 'custom' && entry.customType === intakeType &&
    entry.data.task === request.task && entry.data.run === run);
  let required = pinned?.context === request.context && pinned.prepared;
  const check = () => {
    let ledger, observed, revisionReady, legacyInput, delivery, deliveryHead, deliveryReviewed, closeoutHead, cleanupPending, readinessHold, landRefusal, refusals;
    try { ledger = readDocument(join(run, 'ledger.md')); }
    catch { hold('The original ledger is missing or unreadable'); }
    try {
      if (cleanup && previous.executionSettled !== true) throw unsettledAttempt(previous);
      checkOutcomeReceipt(previous);
      required = reconcilePreparedStart(run, ledger, attempts, { native, required });
      ({ publication: observed, revisionReady, legacyInput, delivery, deliveryHead, deliveryReviewed, closeoutHead, cleanupPending, readinessHold, landRefusal, refusals } =
        publicationCheckpoint(attempts, entries, ctx.cwd, { checkReceipt: checkOutcomeReceipt }));
    } catch (error) { hold(error.message); }
    if (observed && (request.branch !== observed.branch || !observed.removed && readCandidate(request.checkout).branch !== observed.branch)) {
      hold(`The checkout must stay on the original publication branch ${observed.branch}`);
    }
    if (reopening && observed) {
      if (request.checkout !== reopening.checkout || request.record !== join(request.checkout, reopening.record) ||
          !ownsBuild(dirname(run), previous.parent, run)) hold('The reopened TASK does not match the lock and recorded replacement target');
      verifyReplacementPublication(attempts, reopening, observed, old => checkPriorLand(run, old, entries, reopening.prepared));
    }
    if (readinessHold && (observed.removed || request.repair || !['reviewer', 'qa'].includes(request.role))) hold(readinessHold);
    if (landRefusal?.landRecord && request.record !== join(request.checkout, landRefusal.landRecord)) hold('Use the original TASK record from the Land refusal');
    // For evidence work, a flag-only change does not replace the recovered PR or candidate.
    const matchesPinned = isDeepStrictEqual(pinned?.publication, observed) ||
      readinessHold && isDeepStrictEqual(pinned?.publication, { ...observed, draft: true });
    if (pinned?.entry === latest.id && (pinned.legacyInput !== legacyInput || !matchesPinned)) {
      hold('The recovered publication binding changed');
    }
    const cleanupOnly = !!observed && !observed.draft && !observed.removed && request.role === 'land' && !request.repair &&
      request.head === observed.head && (revisionReady || !!delivery || cleanupPending);
    if (cleanupPending && !cleanupOnly) hold('Only cleanup on the exact ready PR can follow the previous cleanup attempt');
    if (cleanupOnly) {
      verifyReadyCleanup(request, observed, false);
    } else if (delivery) {
      if (request.head !== deliveryHead || observed.removed || revisionEdits(request.checkout)) {
        hold('Use the clean settled candidate and exact retained PR for unfinished delivery');
      }
      if (!observed.draft && request.repair) hold('A repair requires the exact unfinished PR to remain in draft');
      if (request.role === 'land' && deliveryHead !== delivery.head && !deliveryReviewed) {
        hold('The repaired candidate needs fresh independent Review');
      }
    } else if (revisionReady) {
      if (request.role !== 'engineer' || request.head !== observed.head || observed.removed || request.repair) {
        hold('Only a fresh Engineer revision without a repair debit on the exact retained publication can follow completed Land');
      }
      if (pinned?.entry === latest.id && pinned.edits) {
        let current;
        try { current = pendingRevision(previous); } catch (error) { hold(error.message); }
        if (current?.digest !== pinned.edits) hold('Pending local edits changed after confirmation');
      } else if (revisionEdits(request.checkout)) hold('Separate or verify the pending edits before assigning a revision worker');
    } else if (observed) {
      if (previous.role === 'engineer' && previous.head === observed.head && !request.repair && request.role === 'engineer') {
        if (!refusedStage(entries, request.task)) hold('A fresh revision Engineer has already been dispatched');
        if (revisionEdits(request.checkout)) hold('Pending local edits appeared; set them aside before retrying the revision');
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
    return { observed, delivery, closeoutHead, cleanupOnly, readinessHold, landRefusal, refusals };
  };
  const result = check();
  const { removed: _removed, ...publication } = result.observed ?? {};
  return { publication: result.observed ? publication : undefined, delivery: result.delivery, closeoutHead: result.closeoutHead,
    cleanupOnly: result.cleanupOnly, readinessHold: result.readinessHold, landRefusal: result.landRefusal, refusals: result.refusals, reopening,
    continueEdits: pinned?.entry === latest.id && !!pinned.edits,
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
  throw new Error(`Active Build owner: ${identity}. Coordinate the affected write with that owner, or verify it and its SDK attempt have stopped before clearing ${lock}.`);
}

export function claimBuild(taskDir, session, run = undefined) {
  if (ownsBuild(taskDir, session)) {
    if (run !== undefined && !ownsBuild(taskDir, session, run)) {
      if (!ownsBuild(taskDir, session, workOwner(taskDir))) throw new Error('The native Build lock is bound to another run.');
      owners.get(taskDir).run = run;
    }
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

export function releaseBuilds(session, taskDir, canRelease = () => true) {
  for (const [dir, owner] of owners) {
    if (owner.session !== session || taskDir && dir !== taskDir || !canRelease(dir)) continue;
    owner.release(); owners.delete(dir);
  }
}
