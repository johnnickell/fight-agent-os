import { execFileSync } from 'node:child_process';
import { lstatSync, mkdirSync, readdirSync, readFileSync, realpathSync, rmdirSync, statSync, unlinkSync, writeFileSync } from 'node:fs';
import { open, readdir, realpath } from 'node:fs/promises';
import { basename, dirname, isAbsolute, join, resolve } from 'node:path';
import { isDeepStrictEqual } from 'node:util';
import { git, gitOutput, readCandidate, requireCanonicalDirectories, requireRegisteredCheckout, taskEvidenceDir, worktreeRoots } from './target.mjs';
import { revisionSnapshot } from './revision-edits.mjs';
import { activeSimplify, simplifyLimits, simplifyType } from './simplify.mjs';
import { boundLand, checkoutRemoved, cleanLandCheckout, completedLand, draftCloseoutHead, draftReadinessHold, ForgeUnavailable, githubOriginRepo, initialPublication, interruptedLand, landCheckout, observeCloseout, observeMerged, originalPR, publicationBinding, readOriginRefs, reconcileDraft, recoverDraftDelivery, recoverPublication, recoverRecordedPublication, recoverableCloseout, reopenedTask, requireReadyPublication, retainedReadinessEvidence, retainedSourceHold, settledLand, unverifiedLand, verifyOriginHead, verifyPublication, verifyPublicationCheckout, verifyRecordedLandOutput, verifyRestoredPublication, verifyRetainedCloseoutReady } from './publication.mjs';
import { activeRestoration, activeScope, adoptionAnchor, candidateAdoption, candidateAdoptionEntry, candidateAdoptionType, admissionRefusal, approvalAfter, approvalRequiresReview, attemptEntry, boundSettlement, buildAdmissions, buildRepairCount, checkOutcomeReceipt, dirtyPrerequisiteCheckout, dispatchIdentity, historyCandidate, matchesDispatch, outstandingAttempt, reconcileStage, refusedStage, restorationEntry, restorationTransition, restorationType, retiredRepairFormat, scopeAnchor, scopeEntry, scopeType, sdkTerminalStatus, stageHistory, validRestoration } from './history.mjs';

import { observeSync, sameSyncSubject, syncScope } from './sync.mjs';
import { managedProjectSelection, projectSelectionFiles, requireProjectLifecycle, requireSameRegistration, runProject } from '../workflow/project-command.mjs';

const sessionId = /^[\da-f]{8}(?:-[\da-f]{4}){3}-[\da-f]{12}$/i;
const nativeRunOwner = name => {
  const session = name.endsWith('-build') ? name.slice(0, -6) : '';
  return sessionId.test(session) ? session : undefined;
};
const printable = value => typeof value === 'string' && !/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]/u.test(value);
const missing = error => error.code === 'ENOENT';
const list = path => readdir(path, { withFileTypes: true }).catch(error => { if (missing(error)) return []; throw error; });
const readDocument = file => {
  if (realpathSync(file) !== file) throw new Error('not a canonical file');
  const info = statSync(file);
  if (!info.isFile() || info.size < 1 || info.size > 128 * 1024) throw new Error('not a bounded document');
  return readFileSync(file, 'utf8');
};

export function recordedSimplifyLimits(ledger, task, entries, interpreted) {
  const text = readDocument(ledger);
  const native = entries?.some(entry => entry.customType === intakeType && entry.data.task === task && entry.data.run === dirname(ledger));
  if (entries) reconcilePreparedStart(dirname(ledger), text,
    entries.filter(entry => attemptEntry(entry) && entry.data.task === task && entry.data.workflow === 'build'), { native });
  return simplifyLimits(text, task, { native, interpreted: interpreted ?? (entries && activeSimplify(entries, task)?.scope.interpretedRequest) });
}

export const intakeType = 'fight-build-intake-v1';
export const projectSwitchType = 'fight-build-project-switch-v1';
export const reopeningType = 'fight-build-reopening-v1';
export const reopeningEntry = entry => entry.type === 'custom' && entry.customType === reopeningType;
export const buildCheckpoint = entry => attemptEntry(entry) || scopeEntry(entry) || candidateAdoptionEntry(entry) || reopeningEntry(entry) || restorationEntry(entry) || entry.type === 'custom' &&
  [intakeType, 'fight-build-repair-allowance-v1', projectSwitchType].includes(entry.customType);

// Resolve once from the original selection and the owner's append-only Build history.
export function buildProjectSelection(entries, { task, parent, run, base, interrupted }) {
  const related = entries.filter(entry => entry.type === 'custom' && entry.data?.task === task &&
    buildCheckpoint(entry) && (!attemptEntry(entry) || entry.data.workflow === 'build'));
  const intake = related.find(entry => entry.customType === intakeType && entry.data.run === run);
  const attempts = related.filter(entry => attemptEntry(entry) && typeof entry.data.context === 'string' && dirname(entry.data.context) === run);
  const switches = related.filter(entry => entry.customType === projectSwitchType && entry.data.run === run);
  if (!switches.length && !interrupted) return { project: intake?.data.project ?? attempts.at(-1)?.data.project };
  const original = intake?.data.project ?? attempts.find(entry => entry.data.project)?.data.project;
  let project = original, prior, decision;
  for (const [index, entry] of related.entries()) {
    if (attempts.includes(entry)) {
      if ((decision || entry.data.project || switches.length) && !isDeepStrictEqual(entry.data.project, project)) {
        throw Error(`${task}: a saved stage uses another fight-project selection without a matching decision. Reconcile the original Pi session; do not fall back.`);
      }
      prior = entry;
    }
    if (!switches.includes(entry)) continue;
    const { data } = entry, from = project;
    const scope = activeScope(related.slice(0, index), task);
    const subject = prior?.data ?? decision?.data;
    const candidate = prior ? (scope?.afterEntry === prior.id ? scope : historyCandidate(prior.data)) : subject;
    if (data.parent !== parent || data.base !== base || data.afterEntry !== related[index - 1]?.id ||
        !from || !isDeepStrictEqual(data.from, from) || !data.to || data.to.slug !== from.slug || data.to.main !== from.main ||
        (data.to.supplier ?? data.to.installation) !== (from.supplier ?? from.installation) ||
        !!(!data.to.supplier || data.to.supplierOptional) !== !!(!from.supplier || from.supplierOptional) ||
        !(data.confirmed === true || ['managed default', `managed pilot for ${from.slug}`].includes(data.reason)) ||
        (subject && (subject.checkout !== data.checkout || candidate.branch !== data.branch || candidate.head !== data.head))) {
      throw Error(`${task}: saved fight-project switch does not match the original Build checkpoint. Reconcile the owning session; do not fall back.`);
    }
    project = data.to;
    decision = entry;
  }
  if (!decision) return { project };
  try {
    projectSelectionFiles(project);
    requireSameRegistration(project, base, { historical: decision.data.confirmed === true });
  } catch (error) { throw Error(`Confirmed fight-project selection unavailable: ${error.message}`); }
  return { project, projectSwitch: decision, projectRegistration: original.installation };
}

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
      !Number.isSafeInteger(start.repairLimit) || start.repairLimit < 1) {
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

export function checkPreparedStage(entries, request, parent) {
  if (request.workflow !== 'build' || entries.some(entry => attemptEntry(entry) && entry.data.task === request.task && entry.data.workflow === 'build')) return;
  const intakes = entries.filter(entry => entry.type === 'custom' && entry.customType === intakeType && entry.data.task === request.task);
  const run = dirname(request.context);
  const owner = nativeRunOwner(basename(run));
  if ((owner || intakes.length) && (owner && owner !== parent || intakes.length !== 1 || intakes[0].data.run !== run)) {
    throw new Error('first stage must use the original native Build run and owning Pi session');
  }
  const prepared = preparedStart(run);
  if (['checkout', 'branch', 'head', 'context'].some(key => prepared[key] !== request[key])) {
    throw new Error(`prepared target differs from ${prepared.checkout} on ${prepared.branch} at ${prepared.head}; reconcile the original ledger before dispatch`);
  }
  if (request.repairsUsed !== prepared.repairsUsed || request.repairLimit !== prepared.repairLimit || request.repair) {
    throw new Error(`prepared repair accounting differs: ${prepared.repairsUsed} used, ${prepared.repairLimit} approved; use the original ledger`);
  }
}

// Native Pi separates a torn append on reopen but preserves the incomplete bytes.
const customRecordStart = '{"type":"custom","customType":"';
const switchRecordPrefix = `${customRecordStart}${projectSwitchType}","data":{`;
function incompleteSwitch(line, error) {
  // The `p` distinguishes the switch from every other Build checkpoint type.
  if (!line.startsWith(`${customRecordStart}fight-build-p`) ||
      !(line.startsWith(switchRecordPrefix) || switchRecordPrefix.startsWith(line))) return false;
  // Only accept an incomplete JSON prefix, not syntax errors inside the record.
  return error instanceof SyntaxError && (error.message === 'Unexpected end of JSON input' ||
    Number(/ in JSON at position (\d+) \(line \d+ column \d+\)$/.exec(error.message)?.[1]) === line.length);
}

// A run name or receipt locates the native session; neither transfers approval.
async function savedHistory(file, parent, roots) {
  if (!file || !printable(file) || await realpath(file) !== file) return;
  const handle = await open(file, 'r');
  const evidence = [], continuations = [], ids = new Set();
  let header, interrupted = false;
  try {
    for await (const line of handle.readLines()) {
      if (!header) {
        header = JSON.parse(line);
        if (header.type !== 'session' || header.id !== parent || !roots.includes(header.cwd)) return;
        continue;
      }
      const relevant = line.includes('fight-build-') || line.includes('fight_project');
      let entry;
      try { entry = JSON.parse(line); }
      catch (error) {
        if (!relevant) continue;
        if (!incompleteSwitch(line, error)) throw new Error('Cannot read prior Build evidence. Reconcile the original Pi session before retrying.', { cause: error });
        interrupted = true;
        continue;
      }
      if (interrupted && entry?.parentId != null && !ids.has(entry.parentId)) {
        throw Error('A saved Pi entry depends on missing history after an interrupted fight-project switch. Reconcile the original Pi session before retrying.');
      }
      if (entry?.id) ids.add(entry.id);
      if (!relevant) continue;
      if (buildCheckpoint(entry) || retiredRepairFormat(entry) || entry.type === 'custom' && entry.customType === simplifyType) evidence.push(entry);
      else if (entry.type === 'message' && entry.message?.role === 'toolResult' && entry.message.toolName === 'fight_project' &&
          entry.message.details?.continuation) continuations.push(entry.message.details);
    }
    return { file, evidence, continuations, interrupted, cwd: header.cwd };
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

function retirementComplete(row, publication, continuations) {
  const observed = continuations.findLast(({ continuation }) => continuation.attempt === row.attempt &&
    continuation.checkout === row.checkout && isDeepStrictEqual(continuation.publication, publication))?.result ?? row.projectRetirement;
  return observed?.ok === true && observed.slug === row.project?.slug && observed.task === row.task && observed.action === 'down' &&
    (observed.checkout === row.checkout || observed.checkout === null) && Array.isArray(observed.completed) &&
    observed.completed.some(step => step === 'source_retired' || step === 'already_absent');
}

function readAttemptOutcome(attempt, task, base, sync) {
  const file = join(attempt, 'sdk-outcome.json');
  try {
    const data = JSON.parse(readDocument(file));
    if (data.task !== task || data.base !== base || data.attempt !== attempt || !sessionId.test(data.parent)) {
      throw Error('wrong receipt subject');
    }
    return { data, file };
  } catch (error) {
    if (!missing(error)) throw Error(`Build receipt conflicts with ${task}: ${file}. Reconcile that attempt before retrying.`);
    const markers = readdirSync(attempt), sessions = markers.includes('sessions');
    return { uncertain: markers.includes('dispatch.lock') || !!sync && sessions, sessions };
  }
}

function isSyncPreparation(run) {
  try {
    const ledger = readDocument(join(run, 'ledger.md'));
    const workflows = ledger.match(/^- Workflow: .*$/gm);
    if (workflows?.length !== 1 || !/^- Workflow: sync(?:$|\.(?: |$))/.test(workflows[0]) || /^- Prepared start:/m.test(ledger)) return false;
    readDocument(join(run, 'context.md'));
    return true;
  } catch { return false; } // Unreadable or incomplete evidence must not hide another possible Build.
}

const sameSyncPublication = (land, request) => completedLand(land) && land.publication &&
  land.branch === request.branch && land.publication.branch === request.branch &&
  ['pr', 'baseBranch'].every(key => land.publication[key] === request.sync[key]);

export async function checkSyncRepairAccounting(ctx, request, find = () => undefined) {
  const { repairsUsed, limit, project } = await resolveBuild({ cwd: ctx.cwd, task: request.task, find, sync: request });
  if (limit === undefined) throw Error('No settled Build publication matches this TASK, branch and PR. Reconcile the original Build evidence before Sync.');
  if (repairsUsed !== request.repairsUsed || limit !== request.repairLimit) {
    throw Error(`stage-repair-accounting-changed: the original Build used ${repairsUsed} of ${limit} approved repairs. Carry both counts unchanged into Sync.`);
  }
  return project;
}

export async function resolveBuild({ cwd, task, find, current, initialCheckout, sync, simplify, repairIncrease, candidateApproval }) {
  const roots = worktreeRoots(cwd), base = roots[0], taskDir = join(base, '.runs/build', task);
  const location = await realpath(taskDir).catch(error => { if (!missing(error)) throw error; });
  if (!location) return { taskDir };
  if (location !== taskDir) throw new Error(`Build folder is not canonical: ${taskDir}. Verify the original repository before retrying.`);
  const runs = [], syncAttempts = [];
  for (const dir of await list(taskDir)) {
    if (dir.name === 'active') continue;
    if (dir.isSymbolicLink()) throw new Error(`Non-canonical Build run: ${join(taskDir, dir.name)}. Verify the original run before retrying.`);
    if (!dir.isDirectory()) continue;
    const run = join(taskDir, dir.name), receipts = [], standalone = [];
    const intake = nativeRunOwner(dir.name);
    const children = await list(run);
    let uncertain = false, sessionsWithoutOutcome = false;
    for (const child of children) {
      if (!child.isDirectory()) continue;
      const attempt = join(run, child.name);
      const { data, file, uncertain: missingOutcome, sessions } = readAttemptOutcome(attempt, task, base, sync);
      if (!data) { uncertain ||= missingOutcome; sessionsWithoutOutcome ||= sessions; continue; }
      if (data.workflow === 'review' && data.role === 'reviewer' && data.context === join(run, 'context.md') &&
          data.route === 'upstream-sdk-stage' && data.executionSettled === true) {
        standalone.push(file);
      } else if (['build', 'sync'].includes(data.workflow)) {
        receipts.push(data);
      } else throw Error(`Build receipt conflicts with ${task}: ${file}. Reconcile that attempt before retrying.`);
    }
    // Settled standalone Review shares the evidence tree, not Build/Sync ownership.
    if (standalone.length) {
      if (!intake && !receipts.length && !uncertain && !children.some(entry => entry.name === 'ledger.md') &&
          (!sync || run !== dirname(sync.context))) continue;
      throw new Error(`Build receipt conflicts with ${task}: ${standalone[0]}. Reconcile that attempt before retrying.`);
    }
    if (sync) {
      if (uncertain || receipts.some(row => row.executionSettled !== true)) {
        throw Error(`Sync cannot verify that an attempt in ${run} settled. Check its owning Pi session and effects before dispatch.`);
      }
      if (run === dirname(sync.context)) {
        if (receipts.some(row => row.workflow !== 'sync' || row.context !== sync.context)) {
          throw Error(`Sync attempts in ${run} do not match its run context. Reconcile the existing run before dispatch.`);
        }
        syncAttempts.push(...receipts);
        continue; // A refused attempt may have only request.md. It is not an original Build.
      }
      if (!receipts.some(row => sameSyncPublication(row, sync))) continue;
    }
    if (!intake && !uncertain && (receipts.length ? receipts.every(row => row.workflow === 'sync') :
      !sessionsWithoutOutcome && isSyncPreparation(run))) continue;
    if (intake || receipts.length || uncertain || children.some(entry => ['ledger.md', 'context.md'].includes(entry.name))) {
      runs.push({ run, receipts, uncertain, intake, parent: intake ?? receipts[0]?.parent });
    }
  }
  if (!runs.length) return { taskDir };
  const exact = current && runs.filter(row => row.parent === current);
  if (runs.length > 1 && exact?.length !== 1) {
    const labels = runs.map(({ run, parent }) => `${run} (${parent ?? 'unknown Pi session'})`);
    const next = sync ? 'Reconcile which original Build published this PR before Sync.' :
      `Open the intended original session with /resume, then enter /skill:build ${task} there.`;
    throw new Error(`Multiple Build runs match ${task}: ${labels.join(', ')}. ${next}`);
  }
  const [{ run, receipts, uncertain, intake, parent }] = exact?.length === 1 ? exact : runs;
  const hold = reason => { throw new Error(`${task}: ${reason} in ${run}. Reconcile the original Build evidence before retrying.`); };
  if (uncertain) hold('a dispatch has no saved outcome');
  if (!parent || receipts.some(row => row.parent !== parent || row.workflow !== 'build')) hold('no single owning Pi session is recorded');
  // A bound, settled Land receipt can locate the original session after source removal, regardless of outcome.
  const historicalCheckouts = receipts.filter(row => boundLand(row) && row.context === join(run, 'context.md') &&
    printable(row.checkout) && isAbsolute(row.checkout));
  const sessionRoots = [...new Set([...roots, ...historicalCheckouts.map(row => row.checkout)])];
  const files = new Set(sessionRoots.map(root => find(root, parent)).filter(Boolean));
  if (files.size !== 1) hold(files.size ? `multiple files claim Pi session ${parent}` : `cannot locate Pi session ${parent}`);
  const saved = await savedHistory([...files][0], parent, sessionRoots);
  if (!saved) hold(`Pi session ${parent} does not match the repository`);
  const related = saved.evidence.filter(entry => attemptEntry(entry) && entry.data.task === task && entry.data.workflow === 'build');
  const latest = related.at(-1), previous = latest?.data, ledger = join(run, 'ledger.md');
  const pending = outstandingAttempt(related);
  if (pending) hold(unsettledAttempt(pending).message);
  const selection = buildProjectSelection(saved.evidence, { task, parent, run, base, interrupted: saved.interrupted });
  if (intake) {
    const entries = saved.evidence.filter(entry => entry.customType === intakeType && entry.data.task === task);
    if (entries.length !== 1 || entries[0].data.run !== run) hold('the native intake does not match the original run');
    if (!receipts.length && !previous) {
      if (runs.length === 1 && untouchedReservation(run, entries[0])) {
        const switched = selection.projectSwitch?.data;
        if (switched) {
          try {
            requireRegisteredCheckout(cwd, switched);
            if (!isDeepStrictEqual(readCandidate(switched.checkout), { head: switched.head, branch: switched.branch })) throw Error();
          } catch { hold('the saved installation selection differs from the original reserved checkout'); }
        }
        if (initialCheckout) {
          try { requireRegisteredCheckout(cwd, { checkout: initialCheckout, base }); }
          catch { hold(`select an exact registered checkout of this repository instead of ${initialCheckout}`); }
        }
        return { taskDir, run, task, file: saved.file, parent, checkpoint: selection.projectSwitch?.id ?? entries[0].id,
          intake: entries[0].id, reserved: true, base, initialCheckout, originalCwd: saved.cwd, ...(selection.project && {
            ...selection, requestedCheckout: entries[0].data.requestedCheckout,
          }) };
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
      const switched = selection.projectSwitch?.data;
      if (switched && (switched.checkout !== prepared.checkout || switched.branch !== prepared.branch || switched.head !== prepared.head)) {
        hold('the project switch does not match the prepared checkout');
      }
      return { taskDir, run, task, ...recoverTaskEvidence(base, task, run), file: saved.file, parent, ledger,
        context: prepared.context, checkout: prepared.checkout, repairsUsed: prepared.repairsUsed, limit: prepared.repairLimit,
        checkpoint: selection.projectSwitch?.id ?? entries[0].id, ...selection };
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
  const count = buildRepairCount(saved.evidence, task);
  if (!count) hold(saved.evidence.some(entry => retiredRepairFormat(entry) && entry.data?.task === task)
    ? 'this repair history requires its original harness installation' : 'the repair allowance disagrees with the settled attempt');
  const { used: repairsUsed, limit: approvedLimit } = count, { repairLimit } = previous;
  let active, prior, adoptedScope, adoption, checkout = related[0].data.checkout;
  const checkpoints = saved.evidence.filter(entry => entry.data.task === task && (!attemptEntry(entry) || entry.data.workflow === 'build'));
  for (const entry of checkpoints) {
    if (scopeEntry(entry)) {
      const scope = entry.data;
      if (prior?.id !== scope.afterEntry || adoptedScope?.afterEntry === scope.afterEntry ||
          prior.data.checkout !== checkout || !scopeAnchor(prior.data, scope) || historyCandidate(prior.data).head !== scope.from) {
        hold('the adopted TASK scope does not match its settled candidate');
      }
      adoptedScope = scope;
    } else if (candidateAdoptionEntry(entry)) {
      if (!adoptionAnchor(prior, entry.data) || adoption?.afterEntry === entry.data.afterEntry ||
          adoptedScope?.afterEntry === prior.id || prior.data.checkout !== checkout || active) {
        hold('the candidate adoption does not match its settled Build checkpoint');
      }
      adoption = entry.data;
    } else if (reopeningEntry(entry)) {
      if (!completedLand(prior?.data) || prior.id !== entry.data.afterEntry || prior.data.checkout !== checkout ||
          !validReopening(prior.data, entry.data)) hold('the merged revision checkpoint does not match the original settled Land');
      active = entry; checkout = entry.data.checkout;
    } else if (restorationEntry(entry)) {
      if (prior?.id !== entry.data.afterEntry || prior.data.checkout !== checkout || !validRestoration(prior.data, entry.data)) {
        hold('the open PR restoration does not match the original settled Land');
      }
      checkout = entry.data.checkout;
    } else if (attemptEntry(entry)) {
      if (entry.data.checkout !== checkout) hold('a settled attempt changed checkout without a verified replacement');
      prior = entry;
    }
  }
  if (sync) {
    // Do not run Build's checkout recovery: Sync may use a replacement worktree or have advanced HEAD.
    if (!sameSyncPublication(previous, sync) || previous.publicationError || previous.publicationAdmissionError ||
        !!active && active.data.afterEntry === latest.id || adoptedScope?.afterEntry === latest.id ||
        previous.publicationBase !== undefined && previous.publicationBase !== sync.sync.baseBranch ||
        approval?.branch && approval.branch !== sync.branch) hold('the latest settled Build stage does not verify the same PR publication');
    try {
      if (![previous.head, previous.publication.head].every(head => /^[a-f0-9]{40}$/.test(head))) throw Error();
      git(base, '--no-replace-objects', 'merge-base', '--is-ancestor', previous.head, previous.publication.head);
      // Sync intake separately checks acceptance of any intervening integration or closeout.
      git(base, '--no-replace-objects', 'merge-base', '--is-ancestor', previous.publication.head, sync.sync.publishedHead);
    } catch { hold('the requested published head does not descend from the original Build publication'); }
    try { checkCompletedCloseout(related, previous, saved.evidence); }
    catch (error) { hold(error.message); }
    const limit = approvedLimit;
    const checkout = sync.checkout ?? syncAttempts[0]?.checkout;
    if (syncAttempts.some(row => row.repair !== false || row.repairsUsed !== repairsUsed || row.repairLimit !== limit ||
        !sameSyncSubject(row, { ...sync, checkout }))) {
      hold('existing Sync attempts disagree with the verified Build accounting or Sync subject');
    }
    const pin = related.find(({ data }) => data.role === sync.role)?.data;
    const pinChanged = row => ['provider', 'model', 'thinking'].some(key => row[key] !== sync[key]);
    if (sync.role && (pin && pinChanged(pin) || syncAttempts.some(row => row.role === sync.role && pinChanged(row)))) {
      hold('the Sync role model does not match the original pin');
    }
    return { repairsUsed, limit, project: selection.project, checkout, previous, syncCheckout: syncAttempts[0]?.checkout,
      retired: retirementComplete(previous, previous.publication, saved.continuations) };
  }
  const evidence = recoverTaskEvidence(base, task, run);
  const simplification = activeSimplify(saved.evidence, task);
  const limits = (simplify || simplification) && simplifyLimits(ledgerText, task, { native: !!intake,
    interpreted: simplification?.scope.interpretedRequest });
  const recovery = { taskDir, run, task, ...evidence, file: saved.file, parent, previous, ledger,
    context: previous.context, repairsUsed, limit: approvedLimit, checkpoint: checkpoints.at(-1).id,
    ...(selection.project && selection),
    ...(simplification && { simplification }), ...(limits && { limits }) };
  const withStart = { ...recovery, originalCwd: saved.cwd, prepared };
  if (active?.data.afterEntry === latest.id) return { ...withStart, merged: active.data.merged, latest: latest.id, reopening: active.data };
  const recover = result => {
    if (result.readinessHold && result.publication?.removed) return { ...result, retirement: { state: 'held', issue: result.readinessHold } };
    if (simplify || simplification || repairIncrease || result.restoration || result.readinessHold || result.publicationIssue) return result;
    // A revision attempt can reuse a ready PR as its baseline; it does not restart Land retirement.
    const verified = result.closeout?.publication ??
      (result.revisionReady && previous.role === 'land' || result.delivery ? result.publication : undefined);
    if (!verified || verified.draft) return result;
    const { removed: _removed, ...publication } = verified;
    if (!previous.project || previous.checkout === base) return result;
    return { ...result, retirement: { publication, state: retirementComplete(previous, publication, saved.continuations) ? 'complete' : 'pending' } };
  };
  let decision;
  try {
    decision = publicationDecision(related, saved.evidence, cwd, { simplify, simplification, reopening: active?.data,
      cleanupRecovery: !simplify && !simplification && !repairIncrease });
  } catch (error) { hold(error.message); }
  const { closeout, restoration, retiredLand, settledNoOp, retiredNoOp, retirementPending, admissions, publication,
    revisionReady, delivery, deliveryHead, closeoutHead, readinessHold, landRefusal, retryWarning, publicationIssue } = decision;
  if (closeout) return recover({ ...withStart, checkout: previous.checkout, closeout });
  if (decision.merged) return { ...withStart, merged: decision.merged, latest: latest.id,
    ...(decision.cleanNoOp && { cleanNoOp: true, retirementPending }) };
  if (publication?.removed || restoration?.afterEntry === latest.id) {
    return recover({ ...withStart, publication, revisionReady, latest: latest.id, restoration, readinessHold, publicationIssue, delivery,
      ...(restoration && { checkout: restoration.checkout }), ...(retiredNoOp && { restorationLand: retiredLand, cleanNoOp: true }) });
  }

  let candidate;
  const refusals = [...admissions.holds.values()];
  try { requireRegisteredCheckout(cwd, previous); candidate = readCandidate(previous.checkout); }
  catch { hold(`the original checkout is unavailable: ${previous.checkout}`); }
  if (admissions.checkoutRefusal && revisionEdits(previous.checkout)) hold(dirtyPrerequisiteCheckout);
  const pendingAdoption = !!adoption && adoption.afterEntry === latest.id;
  const adopting = adoptedScope?.afterEntry === latest.id;
  const expected = delivery ? { branch: delivery.branch, head: deliveryHead } :
    revisionReady || publicationIssue && closeoutHead ? publication :
      pendingAdoption ? adoption : adopting ? adoptedScope : historyCandidate(previous);
  const branch = expected.branch;
  if (!branch || candidate.branch !== branch || approval?.branch && approval.branch !== branch) {
    hold(`checkout branch or HEAD differs from ${branch ?? 'the recorded branch'} at ${expected.head}; found ${candidate.branch || 'detached HEAD'} at ${candidate.head}`);
  }
  let scope = adoptedScope, needsScopeCheckpoint = false, proposedAdoption, scopeEdits;
  try {
    if (adoption && adoption.head === candidate.head && !active && !restoration) verifyCandidateAdoption(adoption, candidate);
    if (pendingAdoption && candidate.head !== expected.head) {
      throw Error(`HEAD moved from adopted ${expected.head} to ${candidate.head}; verify the new diff before continuing Review`);
    }
    const knownEngineer = related.some(({ data }) => data.role === 'engineer' && data.executionSettled === true &&
      data.admitted === true && data.state === 'completed' && data.settledCandidate?.branch === branch &&
      data.settledCandidate.head === expected.head);
    if (candidateApproval && !(adoption?.head === candidateApproval.head && candidate.head === adoption.head)) {
      if (adopting || pendingAdoption || active || restoration || simplification || publication ||
          previous.admitted !== true || previous.state !== 'completed' && !settledAssessorFailure(previous) ||
          !['engineer', 'reviewer', 'qa'].includes(previous.role) ||
          related.some(({ data }) => data.role === 'land' || data.revisionPublication || data.deliveryPublication)) {
        throw Error('This is not a settled pre-Land candidate with a recorded Engineer output; use the existing scope, Work or delivery recovery');
      }
      const held = refusals[0] ?? admissions.checkoutRefusal ?? admissions.publicationRefusal;
      if (held) throw Error(`The ${held.role} admission at ${held.attempt} is still held; reconcile that prerequisite without replacing it`);
      if (!knownEngineer) throw Error(`No settled Engineer output verifies ${expected.head}; reconcile the original candidate`);
      proposedAdoption = { ...candidateApproval, from: expected.head, task, parent, checkout, branch, base,
        context: previous.context, afterEntry: latest.id };
      verifyCandidateAdoption(proposedAdoption, candidate);
    }
    if (adoptedScope?.head === candidate.head) {
      const writer = outstandingAttempt(saved.evidence.filter(entry => attemptEntry(entry) && entry.data.checkout === checkout));
      if (writer) throw unsettledAttempt(writer);
      scopeEdits = verifyAdoptedScope(adoptedScope, candidate, candidate.head,
        settledScopeHandoff(related, admissions), saved.evidence, ledgerText);
    }
    if (candidate.head !== expected.head && !proposedAdoption) {
      if (adopting || refusals.length || active || related.some(({ data }) => data.role === 'land' || data.revisionPublication) ||
          adoptedScope?.head !== expected.head && !knownEngineer) {
        throw Error(`checkout branch or HEAD differs from ${branch} at ${expected.head}; found ${candidate.head}. Inspect the full diff before continuing`);
      }
      const decision = scopeDecision(ledgerText, expected.head, candidate.head);
      scope = { ...decision, task, parent, checkout, branch, base, context: previous.context, afterEntry: latest.id };
      verifyInitialScope(scope, candidate);
      needsScopeCheckpoint = true;
    }
  } catch (error) { hold(error.message); }
  const reviewHead = !pendingAdoption && !proposedAdoption && !adopting && !needsScopeCheckpoint && !refusals.length &&
    approval && approvalRequiresReview(previous) ? candidate.head : undefined;
  const cleanNoOp = settledNoOp && candidate.head === simplification.scope.head && !revisionEdits(previous.checkout);
  return recover({ ...recovery, ...(cleanNoOp && { cleanNoOp, retirementPending }),
    limit: refusals.length || reviewHead ? repairLimit : approvedLimit, ...(reviewHead && { reviewHead }),
    ...((prepared || publication) && { prepared }),
    ...(publication && { publication, revisionReady: revisionReady && (!restoration || cleanNoOp),
      ...(delivery && { delivery, deliveryHead }), closeoutHead, latest: latest.id }),
    ...(active && { reopening: active.data, originalCwd: saved.cwd }), ...(restoration && { restoration }),
    ...(refusals.length && { refusals }), ...(readinessHold && { readinessHold }), ...(landRefusal && { landRefusal }),
    ...(retryWarning && { retryWarning }), ...(publicationIssue && { publicationIssue }), ...(scope && { scope, needsScopeCheckpoint, latest: latest.id }),
    ...(adoption && { adoption, pendingAdoption }), ...(proposedAdoption && { proposedAdoption }), ...(scopeEdits && { scopeEdits }),
  });
}

/** Select for a settled unallocated assignment, otherwise keep its owning installation */
export async function selectBuildProject(run, entries, cwd, target, recheck) {
  const from = run.project;
  if (!from || from.main || !target || run.refusals?.length || run.retryWarning || run.reviewHead ||
      run.needsScopeCheckpoint || run.pendingAdoption || run.publicationIssue || run.publication || run.merged || run.restoration ||
      run.reopening || run.closeout || run.delivery || run.retirement || run.retirementPending || run.simplification) return;
  const managed = () => managedProjectSelection(from, run.projectRegistration);
  const selected = managed();
  if (!selected) return;
  const { project: to, reason } = selected;
  const history = entries.filter(entry => attemptEntry(entry) && entry.data.task === run.task && entry.data.workflow === 'build' &&
    entry.data.context === run.context);
  const pending = outstandingAttempt(history);
  if (pending) throw unsettledAttempt(pending);
  for (const [index, { data }] of history.entries()) {
    if (data.executionSettled !== true && !matchesDispatch(data, history[index + 1]?.data ?? {})) {
      throw reconcileStage(data, 'The saved outcome does not match its dispatch');
    }
  }
  const attempts = history.filter(({ data }) => data.executionSettled === true).map(({ data }) => data);
  const uncertain = attempts.find(row => row.state === 'uncertain');
  if (uncertain) throw unsettledAttempt(uncertain);
  if (attempts.some(row => row.role === 'land' || row.revisionPublication || row.deliveryPublication)) return;
  for (const dir of await list(run.run)) {
    if (!dir.isDirectory()) continue;
    const attempt = join(run.run, dir.name);
    if (!attempts.some(row => row.attempt === attempt) && (await list(attempt)).some(file =>
        ['sessions', 'dispatch.lock', 'sdk-outcome.json', 'standards', 'spec'].includes(file.name))) {
      throw Error('An attempt has no settled checkpoint; verify its original worker and effects');
    }
  }
  const subject = () => {
    const candidate = run.scope?.afterEntry === run.latest ? run.scope : undefined;
    const { checkout, head, branch } = run.previous ? { ...(candidate ?? historyCandidate(run.previous)), checkout: run.previous.checkout } :
      run.reserved ? { ...readCandidate(target), checkout: target } : preparedStart(run.run);
    const base = worktreeRoots(cwd)[0];
    if (checkout !== target || checkout === base) throw Error('The checkout differs from the original isolated assignment');
    requireRegisteredCheckout(cwd, { checkout, base });
    if (!isDeepStrictEqual(readCandidate(checkout), { head, branch })) throw Error('The checkout differs from the settled handoff');
    const snapshot = revisionSnapshot(checkout), recorded = run.previous?.settledCandidate?.edits;
    if (recorded !== undefined && recorded !== snapshot.digest) throw Error('Pending edits differ from the settled handoff');
    return { base, checkout, task: run.task, branch, head, edits: snapshot.digest, files: snapshot.files };
  };
  const before = subject();
  for (const row of attempts) {
    if (!row.admitted) continue;
    const workers = row.reviewPair ? Object.entries(row.reviewPair.workers ?? {}) : [['', row]];
    if (!workers.length || workers.some(([pass, worker]) => pass ? !['standards', 'spec'].includes(pass) ||
        worker.attempt !== join(row.attempt, pass) : worker !== row)) throw Error('The settled worker history is unavailable');
    for (const [, worker] of workers) if (worker.admitted && await workerRuntimeUnsettled(worker, before.checkout)) return;
  }
  const files = [projectSelectionFiles(from), projectSelectionFiles(to)];
  const unallocated = async project => {
    const result = await runProject(project, before, 'allocation');
    if (result.ok && result.checkout === target && result.completed.length === 1) {
      if (result.completed[0] === 'unallocated') return true;
      if (result.completed[0] === 'allocated') return false;
    }
    throw Error(`${result.diagnostic ?? 'fight-project could not verify current allocation'}. Verify the original runtime and recovery state; the saved selection is unchanged.`);
  };
  // The qualified command can inspect the original registration even when the saved executable lacks this query.
  if (!await unallocated({ ...from, source: to.source, command: to.command }) ||
      to.installation !== from.installation && !await unallocated(to)) return;
  await recheck();
  if (!isDeepStrictEqual(before, subject()) || !isDeepStrictEqual(selected, managed()) ||
      !isDeepStrictEqual(files, [projectSelectionFiles(from), projectSelectionFiles(to)])) {
    throw Error('The checkout, edits or installation changed during inspection. Recheck the original Build before continuing.');
  }
  const { files: _files, ...facts } = before;
  return { ...facts, parent: run.parent, run: run.run, afterEntry: run.checkpoint, from, to, reason };
}

async function workerRuntimeUnsettled(worker, checkout) {
  const dir = join(worker.attempt, 'sessions');
  const files = (await list(dir)).filter(file => file.isFile() && file.name.endsWith(`_${worker.session}.jsonl`));
  if (!sessionId.test(worker.session) || files.length !== 1 || await realpath(dir) !== dir) {
    throw Error('The settled worker history is unavailable; current allocation cannot be verified');
  }
  const file = await open(join(dir, files[0].name), 'r');
  try {
    let header;
    const pending = new Map();
    for await (const line of file.readLines()) {
      if (!header) {
        header = JSON.parse(line);
        if (header.type !== 'session' || header.id !== worker.session || header.cwd !== checkout) throw Error('Worker session identity changed');
        continue;
      }
      if (!line.includes('fight_project')) continue;
      const entry = JSON.parse(line);
      if (entry.type !== 'message') continue;
      const message = entry.message;
      if (message?.role === 'toolResult' && message.toolName === 'fight_project' && message.isError === false) {
        const call = pending.get(message.toolCallId), details = message.details;
        if (call && details?.action === call.action && typeof details.ok === 'boolean' &&
            (details.checkout === call.checkout || call.qa && call.action === 'down' && details.checkout === null &&
              details.ok && details.completed?.includes('already_absent'))) pending.delete(message.toolCallId);
      }
      if (message?.role !== 'assistant' || !Array.isArray(message.content)) continue;
      for (const call of message.content) {
        if (call.type !== 'toolCall' || call.name !== 'fight_project') continue;
        const { action, qaCheckout } = call.arguments ?? {};
        const qa = worker.role === 'qa' && typeof qaCheckout === 'string' && isAbsolute(qaCheckout) &&
          resolve(qaCheckout) === qaCheckout && qaCheckout !== checkout && qaCheckout !== worker.base;
        // Delivery was excluded above. Only QA can pause or retire a distinct disposable subject.
        if (action !== 'up' && !(action === 'stop' && qa) && !(action === 'down' && (qa || qaCheckout === checkout))) continue;
        if (typeof call.id !== 'string' || pending.has(call.id)) return true;
        pending.set(call.id, { action, checkout: qa ? qaCheckout : checkout, qa });
      }
    }
    if (!header) throw Error('Worker session is empty');
    return pending.size > 0;
  } finally { await file.close(); }
}

const scopePath = task => `planning/tasks/${task.slice(5)}-TASK.md`;
function scopeDecision(ledger, from, head) {
  const label = '- Scope decision:', matching = [];
  for (const [index, line] of ledger.split(/\r?\n/).entries()) {
    if (line !== label && !line.startsWith(`${label} `)) continue;
    const location = `Scope decision on ledger.md line ${index + 1}`;
    let row;
    try { row = JSON.parse(line.slice(label.length)); }
    catch { throw Error(`${location} is not valid JSON; compare the original approval and record it as one JSON object on one line`); }
    if (!row || typeof row !== 'object' || Array.isArray(row)) {
      throw Error(`${location} must be a JSON object with from, head, decision and edits; verify those fields against the original approval`);
    }
    if (row.from === from && row.head === head) matching.push(row);
  }
  if (!matching.length) throw Error(`HEAD changed from ${from} to ${head} without one matching operator scope decision in the original ledger. Verify the from and head fields against the settled candidate, actual diff and original approval`);
  if (matching.length > 1) throw Error('Multiple Scope decision lines match the same from and head in ledger.md; reconcile the duplicate records against the original approval before resuming');
  const { decision, edits } = matching[0];
  return { from, head, decision, edits };
}

function verifyScope(scope, candidate = readCandidate(scope.checkout), expectedHead = scope.head) {
  const { checkout, from, head, branch, task, decision, edits } = scope, path = scopePath(task);
  if (candidate.head !== expectedHead || candidate.branch !== branch) {
    throw Error('The branch or HEAD differs from the adopted scope candidate; preserve the checkout and verify the original assignment');
  }
  if (expectedHead !== head) {
    try { git(checkout, '--no-replace-objects', 'merge-base', '--is-ancestor', head, expectedHead); }
    catch { throw Error('The Land candidate no longer descends from the adopted scope commit'); }
  }
  if (git(checkout, '--no-replace-objects', 'rev-list', '--parents', '-n1', head) !== `${head} ${from}`) {
    throw Error('The scope commit is not a direct child of the recorded candidate');
  }
  const [change, changedPath, end, extra] = gitOutput(checkout, '--no-replace-objects', 'diff-tree',
    '--no-commit-id', '--no-renames', '-r', '-z', from, head).split('\0');
  if (!/^:100644 100644 [a-f0-9]+ [a-f0-9]+ M$/.test(change) || changedPath !== path || end !== '' || extra !== undefined) {
    throw Error(`The scope commit must modify only the regular TASK record ${path}; separate implementation or instruction changes`);
  }
  const original = gitOutput(checkout, '--no-replace-objects', 'show', `${from}:${path}`);
  const header = /^---\r?\n[\s\S]*?\r?\n---\r?\n/.exec(original)?.[0];
  const ids = header?.split(/\r?\n/).filter(line => line.startsWith('id:'));
  if (ids?.length !== 1 || ids[0] !== `id: ${task}`) {
    throw Error(`The original TASK frontmatter must contain exactly one id field for ${task}; verify the record at the settled candidate before resuming`);
  }
  if (typeof decision !== 'string' || !decision.trim() || !printable(decision.replace(/\r?\n/g, ''))) {
    throw Error('The decision field must contain non-blank operator text with only LF or CRLF line breaks and no other control characters; recover the exact words from the original approval');
  }
  if (!Array.isArray(edits) || !edits.length) {
    throw Error('The edits field must be a non-empty array; compare the TASK body diff with the original approval and record the exact replacements in order');
  }
  let body = original.slice(header.length);
  for (const [index, edit] of edits.entries()) {
    const field = `edits[${index}]`;
    const { before, after } = edit ?? {};
    if (typeof before !== 'string' || !before.length) {
      throw Error(`${field}.before must be a non-empty string; verify the original TASK passage at this step`);
    }
    if (typeof after !== 'string' || before === after) {
      throw Error(`${field}.after must be a replacement string different from before; verify the approved TASK passage at this step`);
    }
    const offset = body.indexOf(before);
    if (offset < 0 || body.indexOf(before, offset + 1) !== -1) {
      throw Error(`${field}.before does not match exactly one passage in the TASK body; verify the exact passage and edit order`);
    }
    body = body.slice(0, offset) + after + body.slice(offset + before.length);
  }
  if (header + body !== gitOutput(checkout, '--no-replace-objects', 'show', `${head}:${path}`)) {
    throw Error('The TASK commit contains changes not explained by the recorded operator scope decision; compare the full diff with the approved edits and unchanged frontmatter before resuming');
  }
}

function requireCleanScope(checkout) {
  if (revisionEdits(checkout)) {
    throw Error('The adopted scope requires a clean HEAD on the original branch; preserve pending changes and check for active writers');
  }
}

function verifyInitialScope(scope, candidate = readCandidate(scope.checkout)) {
  requireCleanScope(scope.checkout);
  verifyScope(scope, candidate);
}

function checkScopeDecision(scope, ledger) {
  const { from, head, decision, edits } = scope;
  if (!isDeepStrictEqual(scopeDecision(ledger, from, head), { from, head, decision, edits })) {
    throw Error('The recorded scope decision changed; compare it with the original approval before resuming');
  }
}

function settledScopeHandoff(attempts, admissions) {
  // A proven non-start did not touch the checkout or replace the Work handoff.
  return attempts.findLast(({ data }) => data.executionSettled && !admissions?.noStarts.has(data))?.data;
}

function verifyAdoptedScope(scope, candidate, expectedHead, engineer, entries, ledger) {
  verifyScope(scope, candidate, expectedHead);
  checkScopeDecision(scope, ledger);
  // Check a stored dirty snapshot even if the edits have since disappeared.
  if (!revisionEdits(scope.checkout) && !engineer?.settledCandidate?.edits) return;
  if (!engineer || !scopeAnchor(engineer, scope) || engineer.role !== 'engineer' || engineer.admitted !== true ||
      engineer.state !== 'completed' || engineer.upstreamStatus !== 'completed' || engineer.reason ||
      engineer.acceptance !== false || engineer.head !== scope.head || engineer.settledCandidate?.head !== scope.head ||
      engineer.settledCandidate.branch !== scope.branch) {
    throw Error('Pending edits do not have a settled Engineer handoff on the adopted scope; preserve them and reconcile the original worker');
  }
  checkOutcomeReceipt(engineer);
  const dispatches = entries.filter(entry => attemptEntry(entry) && entry.data.attempt === engineer.attempt &&
    entry.data.executionSettled === false);
  if (dispatches.length > 1 || dispatches[0] && !matchesDispatch(dispatches[0].data, engineer)) {
    throw reconcileStage(engineer, 'The saved outcome does not match its dispatch');
  }
  const snapshot = revisionSnapshot(scope.checkout), recorded = engineer.settledCandidate.edits;
  if (recorded !== undefined && recorded !== snapshot.digest) {
    throw Error('Pending edits differ from the settled Engineer handoff; preserve them and reconcile the checkout');
  }
  if (snapshot.digest) return { ...snapshot, attempt: engineer.attempt, legacy: recorded === undefined };
}

// Confirmation of an older handoff is local to the owning Pi session and binds only those exact edits.
export const confirmedScopeEdits = new WeakMap();

export function adoptScope(run, append, entries) {
  if (!run.needsScopeCheckpoint) return;
  if (!ownsBuild(run.taskDir, run.parent, run.run)) throw Error('The original Build lock is required to adopt the scope commit');
  const { scope } = run;
  if (activeScope(entries, run.task)?.afterEntry === scope.afterEntry) return;
  const pending = outstandingAttempt(entries.filter(entry => attemptEntry(entry) &&
    (entry.data.task === run.task || entry.data.checkout === scope.checkout)));
  if (pending) throw unsettledAttempt(pending);
  const anchor = entries.findLast(entry => attemptEntry(entry) && entry.data.task === run.task && entry.data.workflow === 'build');
  if (anchor?.id !== scope.afterEntry || !scopeAnchor(anchor.data, scope) || historyCandidate(anchor.data).head !== scope.from) {
    throw Error('The settled Build candidate changed while adopting the TASK scope');
  }
  requireRegisteredCheckout(scope.base, scope);
  checkScopeDecision(scope, readDocument(run.ledger));
  verifyInitialScope(scope);
  append(scopeType, scope);
}

function verifyCandidateAdoption(adoption, candidate = readCandidate(adoption.checkout)) {
  const { checkout, branch, from, head, paths, decision, reason } = adoption;
  if (candidate.branch !== branch) throw Error(`The checkout is on ${candidate.branch || 'a detached HEAD'}, not ${branch}; preserve it and verify the original branch`);
  if (candidate.head !== head) throw Error(`Approved HEAD ${head} differs from current HEAD ${candidate.head}; inspect the new commit before continuing`);
  if (revisionEdits(checkout)) throw Error('The checkout has pending edits; preserve and reconcile them before adopting the commit');
  if (!/^[a-f0-9]{40}$/.test(head) || git(checkout, '--no-replace-objects', 'rev-list', '--parents', '-n1', head) !== `${head} ${from}`) {
    throw Error(`${head} is not a direct child of ${from}; inspect the intervening history before continuing`);
  }
  if (!printable(reason) || !reason.trim() || !decision?.trim()) throw Error('The operator decision and reason for adoption must be recorded');
  const actual = gitOutput(checkout, '--no-replace-objects', 'diff-tree', '--no-commit-id', '--no-renames', '--name-only', '-r', '-z', from, head)
    .split('\0').slice(0, -1);
  const unexpected = actual.filter(path => !paths.includes(path));
  const missing = paths.filter(path => !actual.includes(path));
  if (!actual.length || unexpected.length || missing.length || paths.length !== actual.length) {
    throw Error(`The full diff differs from the approved paths (unapproved: ${JSON.stringify(unexpected)}; absent: ${JSON.stringify(missing)}). Inspect the complete diff before continuing`);
  }
}

export function adoptCandidate(run, entries, append) {
  const adoption = run.proposedAdoption;
  if (!adoption) throw Error('No eligible candidate to adopt in this Build');
  if (!ownsBuild(run.taskDir, run.parent, run.run)) throw Error('The original Build lock is required to adopt a candidate');
  const pending = outstandingAttempt(entries.filter(entry => attemptEntry(entry) &&
    (entry.data.task === run.task || entry.data.checkout === adoption.checkout)));
  if (pending) throw unsettledAttempt(pending);
  const anchor = entries.findLast(entry => buildCheckpoint(entry) && entry.data?.task === run.task &&
    (!attemptEntry(entry) || entry.data.workflow === 'build'));
  const settled = entries.findLast(entry => attemptEntry(entry) && entry.data.task === run.task && entry.data.workflow === 'build');
  if (anchor?.id !== run.checkpoint || !adoptionAnchor(settled, adoption)) throw Error('The Build changed during adoption; recheck its latest checkpoint');
  requireRegisteredCheckout(adoption.base, adoption);
  verifyCandidateAdoption(adoption);
  append(candidateAdoptionType, adoption);
}

export function checkScopeStage(request, entries, manager, admissions) {
  if (request.workflow !== 'build') return;
  const attempts = entries.filter(entry => attemptEntry(entry) && entry.data.task === request.task && entry.data.workflow === 'build');
  const latest = attempts.at(-1), scope = activeScope(entries, request.task);
  if (!latest) return;
  if (attempts.some(({ data }) => data.revisionPublication)) {
    if (scope && request.role === 'land') throw reconcileStage(latest.data);
    return;
  }
  const adoption = candidateAdoption(entries, request.task);
  const atAdoptedHead = adoption?.head === request.head;
  const firstLand = attempts.findIndex(({ data }) => data.role === 'land');
  if (firstLand !== -1) {
    if (!(atAdoptedHead || scope) || request.role !== 'land') return;
    // First publication keeps its scope verifier until Land binds; any unproven start holds this dispatch.
    for (let i = firstLand; i < attempts.length; i++) {
      const { data } = attempts[i];
      if (data.role !== 'land') continue;
      if (matchesDispatch(data, attempts[i + 1]?.data ?? {})) continue;
      if (!scopeAnchor(data, atAdoptedHead ? adoption : scope) || !admissionRefusal(attempts, i)) throw reconcileStage(data);
      try { checkOutcomeReceipt(data); } catch { throw reconcileStage(data); }
    }
  }
  const adopting = !!scope && scope.afterEntry === latest.id;
  const adoptingCommit = !!adoption && adoption.afterEntry === latest.id;
  const expected = adoptingCommit ? adoption : adopting ? scope : historyCandidate(latest.data);
  if ((scope || attempts.some(({ data }) => data.role === 'engineer' && data.admitted === true && data.executionSettled)) &&
      (expected.branch !== request.branch || expected.head !== request.head)) {
    throw Error(`The Build candidate changed: expected ${expected.head} on ${expected.branch}, requested ${request.head} on ${request.branch}. Inspect the full diff and reconcile the changed commit in the original Build before dispatch.`);
  }
  if ((atAdoptedHead || scope) && request.record !== join(request.checkout, scopePath(request.task))) {
    throw Error('The stage does not use the original TASK record for the adopted revision');
  }
  const verifyTaskScope = scope && (scope.head === request.head || request.role === 'land');
  if (atAdoptedHead || verifyTaskScope) {
    if (verifyTaskScope && (!scopeAnchor(latest.data, scope) ||
        ['checkout', 'context', 'base'].some(key => request[key] !== scope[key]))) {
      throw Error('The stage assignment differs from the adopted TASK scope; reconcile the original Build');
    }
    const continuingWork = verifyTaskScope && request.role === 'engineer' && !adopting && request.head === scope.head;
    const handoff = continuingWork ? settledScopeHandoff(attempts, admissions) : undefined;
    const relevant = history => history.filter(entry =>
      (scopeEntry(entry) || candidateAdoptionEntry(entry)) && entry.data.task === request.task ||
      attemptEntry(entry) && entry.data.attempt !== request.attempt &&
      (entry.data.task === request.task || entry.data.checkout === request.checkout ||
        handoff && entry.data.attempt === handoff.attempt));
    const history = manager && structuredClone(relevant(entries));
    const check = () => {
      if (manager && !isDeepStrictEqual(relevant(manager.getEntries()), history)) {
        throw Error('The adopted scope or settled stage history changed after preflight; reconcile the original Build');
      }
      if (atAdoptedHead) verifyCandidateAdoption(adoption);
      if (!verifyTaskScope) return;
      if (!continuingWork) requireCleanScope(scope.checkout);
      const pending = verifyAdoptedScope(scope, readCandidate(scope.checkout), request.head,
        handoff, entries, readDocument(join(dirname(scope.context), 'ledger.md')));
      const confirmation = continuingWork && manager && confirmedScopeEdits.get(manager);
      const confirmed = confirmation && confirmation.attempt === handoff?.attempt ? confirmation : undefined;
      if (confirmed && !isDeepStrictEqual(pending, confirmed)) {
        throw Error('Pending edits differ from the confirmed Engineer handoff; preserve them and reconcile the checkout');
      }
      if (pending?.legacy && !confirmed) {
        throw Error('The settled Engineer handoff has no recorded edit digest; reconcile and confirm the files with /skill:build in the owning Pi session');
      }
      return pending;
    };
    const pending = check();
    return () => {
      if (!isDeepStrictEqual(check(), pending)) throw Error('Pending edits changed after preflight; reconcile the settled Engineer handoff');
    };
  }
}

const unchangedRevision = row => row.executionSettled === true && row.admitted === true &&
  row.state === 'completed' && row.reason === null && row.acceptance === false && row.repair === false &&
  !row.publicationError && !row.publicationAdmissionError && row.outputHead == null &&
  row.settledCandidate?.head === row.head && row.settledCandidate?.branch === row.branch;

const replacementIdentity = (row, reopening) => dispatchIdentity(row) &&
  (row.role !== 'land' || row.publicationBase === reopening.merged.baseBranch);

const prerequisiteError = row => boundSettlement(row) && row.role === 'engineer' && !row.repair &&
  row.state === 'error' && row.upstreamStatus === 'error' && !row.settledCandidate && !row.publicationError;

const admittedDraft = (row, publication) => publication?.draft === true && publication.head === row.head &&
  publication.branch === row.branch && !!row.publicationBase && publication.baseBranch === row.publicationBase;
const settledInterruption = row => interruptedLand(row) && boundSettlement(row);
const unreadDraftLand = row => !row.cleanupOnly && admittedDraft(row, row.deliveryPublication) && settledInterruption(row);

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
  let index = attempts.length - 1, warning;
  // These outcomes did not replace the verified candidate. A pre-dispatch outcome has no paired row.
  while (index > anchor && attempts[index].data.state !== 'completed') {
    const entry = attempts[index], outcome = entry.data, dispatch = attempts[index - 1];
    if (outcome.executionSettled !== true || outcome.state === 'uncertain') throw unsettledAttempt(outcome);
    const noDispatch = outcome.state === 'not-started';
    const noPublication = !outcome.publication && !outcome.publicationError && !outcome.publicationAdmissionError && !outcome.settledCandidate;
    let refusal;
    try { refusal = admissionRefusal(attempts, index); } catch { throw mismatch(); }
    const assessorFailure = !noDispatch && noPublication && settledAssessorFailure(outcome);
    const notStarted = noDispatch && outcome.executionSettled === true && outcome.admitted === false && outcome.id === null &&
      outcome.acceptance === false && outcome.session === undefined && outcome.effective === undefined && noPublication &&
      !attempts.some(other => other !== entry && other.data.attempt === outcome.attempt);
    const start = noDispatch ? entry : dispatch;
    if (!(noDispatch ? (refusal || notStarted) && replacementIdentity(outcome, reopening) :
        (refusal || assessorFailure) && index - 1 > anchor &&
        matchesDispatch(dispatch.data, outcome) && replacementIdentity(dispatch.data, reopening)) ||
        outcome.head !== last.head || outcome.revisionPublication !== undefined ||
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
      warning ??= `The settled ${outcome.role} attempt at ${outcome.attempt} is labelled ${outcome.state} in Fight and ${outcome.upstreamStatus} in the SDK. The verified evidence establishes settlement, not acceptance.`;
    }
    index -= noDispatch ? 1 : 2;
  }
  if (index === anchor) {
    if (last.role !== 'engineer' || last.head !== reopening.onto) throw mismatch();
  } else {
    const previous = attempts[index].data;
    const { head, branch } = historyCandidate(previous);
    if (previous.executionSettled !== true || previous.admitted !== true ||
        previous.state !== 'completed' || previous.role === 'land' || previous.checkout !== reopening.checkout ||
        head !== last.head || branch !== last.branch) throw mismatch();
    const stages = attempts.slice(anchor + 1, index + 1).map(entry => entry.data).filter(row => row.checkout === reopening.checkout);
    const proof = replacementCandidate(stages, last, reopening);
    for (const row of new Set([previous, ...proof])) if (row) checkReceipt(row);
  }
  if (revisionEdits(reopening.checkout)) throw Error('The replacement checkout is not clean');
  return { land, warning };
}

export function originalBuildRepo(row, entries) {
  const run = dirname(row.context);
  const intakes = entries.filter(entry => entry.type === 'custom' && entry.customType === intakeType &&
    entry.data.task === row.task && entry.data.run === run && Object.hasOwn(entry.data, 'publicationRepo'));
  const pin = intakes[0]?.data.publicationRepo;
  if (intakes.length > 1 || pin !== undefined && pin !== null && !/^[\w.-]+\/[\w.-]+$/.test(pin)) {
    throw Error('The original Build repository intake is ambiguous or invalid');
  }
  const origins = new Set([...readDocument(row.context).matchAll(/(?:\borigin(?:\s+URL)?[:\s]+|^Target and provider:[^\r\n`]*[,;]\s*)`?((?:git@github\.com:|https:\/\/github\.com\/)[\w.-]+\/[\w.-]+?)(?=[\s`),;]|\.(?:\s|$)|$)/gim)]
    .map(match => githubOriginRepo(match[1])));
  const [legacy] = origins;
  if (origins.size > 1 || legacy && pin !== undefined && legacy !== pin) {
    throw Error('The original Build repository disagrees with the saved project context');
  }
  return pin === undefined ? legacy : pin;
}

// A settled no-start can pin the first draft without establishing any Land output.
function firstLandAdmission(attempts, subject) {
  const start = attempts.findLastIndex(({ data }) => data.role === 'land' && data.admitted === true);
  let original;
  for (let index = start + 1; index < attempts.length; index++) {
    const row = attempts[index].data, dispatch = attempts[index - 1]?.data;
    const draft = row.landAdmission;
    const dispatchedDraft = dispatch?.attempt === row.attempt && dispatch.landAdmission?.draft === true;
    if (row.role !== 'land' || row.executionSettled !== true || row.admitted === true || row.cleanupOnly || row.revisionPublication ||
        row.deliveryPublication || row.closeoutFrom || !(draft?.draft === true || dispatchedDraft)) continue;
    if (!admissionRefusal(attempts, index) || !dispatchIdentity(row) || !draft?.repo || !draft.pr ||
        draft.baseBranch !== row.publicationBase || draft.pr !== row.publicationPR || draft.branch !== row.branch ||
        !['parent', 'task', 'base', 'context', 'checkout', 'branch'].every(key => row[key] === subject[key]) ||
        dirname(row.attempt) !== dirname(row.context) || !printable(row.landRecord) || !row.landRecord ||
        original && (!isDeepStrictEqual(original.landAdmission, draft) || original.landRecord !== row.landRecord)) {
      throw Error('The first Land refusal does not match the exact admitted draft');
    }
    checkOutcomeReceipt(row);
    original ??= row;
  }
  return original;
}

export function initialLandPublication(row, entries, record, historicalPR) {
  return initialPublication(row, row.publicationBase, record, historicalPR, originalBuildRepo(row, entries));
}

function closeoutHistory(attempts, land, local, head, checkReceipt, historicalPR) {
  const mismatch = () => Error('A settled Land checkpoint disagrees with the original Build, checkout or local closeout');
  const anchors = new Map();
  let row = land, index = attempts.findIndex(entry => entry.data === row);
  const baseBranch = land.publicationBase ?? land.publication?.baseBranch;
  const sameLand = row => row.workflow === 'build' && dirname(row.attempt) === dirname(land.context) &&
    ['task', 'parent', 'base', 'checkout', 'context', 'branch'].every(key => row[key] === land[key]) &&
    (row.publicationBase ?? row.publication?.baseBranch) === baseBranch;
  const ancestor = (older, newer) => {
    try {
      if (![older, newer].every(sha => /^[a-f0-9]{40}$/.test(sha))) throw Error();
      git(land.base, '--no-replace-objects', 'merge-base', '--is-ancestor', older, newer);
    } catch { throw Error('A settled Land checkpoint is not on the verified Land history'); }
  };
  // Readiness can anchor to a completed continuation. Walk only recorded Land links back to the first closeout.
  let point = local;
  while (true) {
    if (index < 0 || !sameLand(row) || !point?.head || point.repo !== local.repo) throw mismatch();
    checkReceipt(row);
    ancestor(row.head, point.head);
    ancestor(point.head, head);
    anchors.set(row.attempt, { index, point });
    if (!row.closeoutFrom) break;
    const child = row;
    index = attempts.findIndex(entry => entry.data.attempt === child.closeoutFrom &&
      (recoverableCloseout(entry.data) || completedLand(entry.data)));
    if (index < 0 || index >= anchors.get(child.attempt).index) throw mismatch();
    row = attempts[index].data;
    point = row.localLand ?? { repo: local.repo, head: row.publication?.head };
    if (!isDeepStrictEqual(child.closeoutLocal, point)) throw mismatch();
  }
  const admission = row.landAdmission;
  if (admission?.draft) {
    if (!admission.pr || admission.repo !== local.repo || admission.branch !== row.branch || admission.baseBranch !== baseBranch) {
      throw mismatch();
    }
    ancestor(admission.head, row.head);
  }
  const checkpoints = [{ head: point.head, pr: row.publicationPR }, { pr: row.publication?.pr }, { pr: admission?.pr }];
  // A later interruption without a PR cannot erase an earlier verified commit or observation.
  let remoteHead;
  for (const [index, { data }] of attempts.entries()) {
    const anchor = anchors.get(data.closeoutFrom);
    if (!anchor || data.role !== 'land' || data.executionSettled !== true || data.admitted !== true) continue;
    if (index <= anchor.index || !sameLand(data) || !isDeepStrictEqual(data.closeoutLocal, anchor.point)) throw mismatch();
    checkReceipt(data);
    if (!boundLand(data)) throw mismatch();
    const dispatches = attempts.filter(entry => entry.data.attempt === data.attempt && entry.data.executionSettled === false);
    if (dispatches.length > 1 || dispatches[0] && !matchesDispatch(dispatches[0].data, data) ||
        data.localLand && data.localLand.repo !== local.repo) throw mismatch();
    const output = data.localLand?.head ?? data.publication?.head ?? data.head;
    ancestor(anchor.point.head, data.head);
    ancestor(data.head, output);
    ancestor(output, head);
    checkpoints.push({ head: output, pr: data.publicationPR }, { pr: data.publication?.pr });
    if (data.closeoutRemoteHead) {
      ancestor(row.head, data.closeoutRemoteHead);
      ancestor(data.closeoutRemoteHead, data.head);
      if (remoteHead) ancestor(remoteHead, data.closeoutRemoteHead);
      remoteHead = data.closeoutRemoteHead;
    }
  }
  return { pr: originalPR(land, head, { input: completedLand(row) && row.publication ? undefined : row.head,
    checkpoints, historicalPR }), remoteHead };
}

function retainedReopening(attempts, land, entries) {
  const reopening = entries.findLast(entry => reopeningEntry(entry) && entry.data.checkout === land.checkout)?.data;
  if (!reopening) return {};
  const index = attempts.findIndex(({ id }) => id === reopening.afterEntry);
  const old = attempts[index]?.data;
  if (!completedLand(old) || index >= attempts.findIndex(({ data }) => data === land) || !validReopening(old, reopening) ||
      reopening.task !== land.task || reopening.context !== land.context || reopening.branch !== land.branch ||
      old.base !== land.base || old.parent !== land.parent) throw Error('The reopened TASK does not match the retained Land target');
  checkOutcomeReceipt(old);
  return { reopening, old, historicalPR: reopening.merged.pr };
}

function checkCompletedCloseout(attempts, land, entries, checkReceipt) {
  if (!completedLand(land) || !land.closeoutFrom) return;
  const repo = originalBuildRepo(land, entries), head = land.publication?.head;
  if (!repo || !head || !land.publication.pr) throw Error('Completed Land is missing its original repository, PR or output');
  const index = attempts.findIndex(entry => entry.data === land);
  const history = attempts.slice(0, index + 1);
  const { historicalPR } = retainedReopening(history, land, entries);
  closeoutHistory(history, land, { repo, head }, head, checkReceipt, historicalPR);
}

function closeoutCheckpoint(attempts, cwd, entries, { checkReceipt, recheckReadiness, onHistorical, origin }) {
  const previous = attempts.at(-1)?.data;
  const historical = completedLand(previous) && !!previous.publication;
  const land = !historical && previous?.closeoutFrom ?
    attempts.find(({ data }) => data.attempt === previous.closeoutFrom && (recoverableCloseout(data) || completedLand(data) && data.publication))?.data :
    historical || recoverableCloseout(previous) ? previous : undefined;
  if (!land && !previous?.closeoutFrom) return;
  const readinessOnly = completedLand(land);
  // Retired completed deliveries use normal publication recovery, not readiness dispatch.
  if (historical && checkoutRemoved(land)) return;
  const result = { attempt: land?.attempt ?? previous.closeoutFrom, ...(readinessOnly && { readinessOnly: true }) };
  let observingHistorical = false;
  try {
    if (!land || [land, previous].some(row => dirname(row.attempt) !== dirname(row.context)) ||
        ['task', 'parent', 'base', 'checkout', 'context', 'branch'].some(key => land[key] !== previous[key])) {
      throw Error('The continued stage does not match the original Land checkout and receipt');
    }
    checkReceipt(land);
    if (previous !== land) checkReceipt(previous);
    const removed = checkoutRemoved(land);
    const lastLand = boundLand(previous) ? previous : attempts.findLast(({ data }) =>
      boundLand(data) && data.closeoutFrom === land.attempt)?.data ?? land;
    const evidenceDir = taskEvidenceDir(lastLand.base, lastLand.task, dirname(lastLand.context));
    let actionEvidence, actionHead;
    if (interruptedLand(lastLand) && (removed || lastLand.landAdmission || lastLand.closeoutFrom)) {
      // Legacy retained receipts already use the local output (or exact older handoff), not an action to find it.
      const index = attempts.findLastIndex(({ data }) => data === lastLand);
      if (!settledInterruption(lastLand) || !matchesDispatch(attempts[index - 1]?.data, lastLand)) {
        if (removed || lastLand.landAdmission) throw Error('The interrupted Land outcome does not match its original dispatch');
        // An older continuation can explain a hold, not prove a readiness action without its dispatch.
        actionEvidence = { attempt: lastLand.attempt, landReadiness: null };
      } else {
        if (lastLand !== land && lastLand !== previous) checkReceipt(lastLand);
        // The bound action supplies a candidate head, never permission to retire anything.
        actionEvidence = retainedReadinessEvidence(lastLand, evidenceDir);
        const proof = actionEvidence.landReadiness;
        if (proof?.attempt === lastLand.attempt && /^[a-f0-9]{40}$/.test(proof.head)) actionHead = proof.head;
      }
    }
    const settledHead = readinessOnly ? land.publication?.head ?? previous.closeoutLocal?.head :
      lastLand.localLand?.head ?? lastLand.landHead ?? actionHead;
    const head = removed ? settledHead : landCheckout(land, cwd).head;
    if (!head) throw Error('No verified Land output remains for the retired checkout');
    Object.assign(result, { head, branch: land.branch, baseBranch: land.publicationBase });
    let repo, publicationIssue;
    try { repo = originalBuildRepo(land, entries); }
    catch (error) { publicationIssue = error.message; }
    if (readinessOnly) {
      if (removed) result.removed = true;
      // A local-only descendant holds source and readiness writes, not proof about the saved publication.
      const publishedHead = settledHead ?? head;
      if (!removed) result.localIssue = retainedSourceHold(land, head, publishedHead);
      if (publicationIssue) throw Error(publicationIssue);
      const saved = land.publication;
      if (saved !== undefined && (!saved?.pr || !saved.baseBranch || saved.branch !== land.branch || !/^[a-f0-9]{40}$/.test(saved.head))) {
        throw Error('Recorded publication is missing its exact PR, base, branch or head');
      }
      const baseBranch = saved?.baseBranch ?? land.publicationBase, branch = land.branch;
      const pr = saved?.pr ?? originalPR(land, publishedHead, { input: land.head });
      if (!pr || !repo || !baseBranch || branch !== land.branch || githubOriginRepo(pr.split('/pull/')[0]) !== repo ||
          baseBranch !== (land.publicationBase ?? land.publication?.baseBranch)) {
        throw Error('Cannot continue PR readiness without the original repository, exact PR and recorded target base');
      }
      const local = { repo, head: publishedHead };
      if (!historical && (!isDeepStrictEqual(previous.closeoutLocal, local) ||
          (previous.role === 'land' || previous.publicationPR) && previous.publicationPR !== pr)) {
        throw Error('The readiness continuation no longer matches the verified PR and checkout head');
      }
      Object.assign(result, { localHead: publishedHead, repo, input: land.head, baseBranch, pr });
      const { reopening, old, historicalPR } = retainedReopening(attempts, land, entries);
      const history = closeoutHistory(attempts, land, local, publishedHead, checkReceipt, historicalPR);
      observingHistorical = historical;
      const live = observeCloseout({ ...land, publicationBase: baseBranch, closeoutRemoteHead: history.remoteHead }, repo, publishedHead,
        { continuedPR: history.pr ?? pr, historicalPR, settled: removed, ...(observingHistorical && { exactHead: publishedHead }), readRefs: origin?.read });
      if (observingHistorical && ['closed', 'merged'].includes(live.state)) {
        onHistorical(live);
        return;
      }
      if (live.state !== 'open' || live.pr !== pr || live.prHead !== publishedHead) {
        throw Error(`Cannot continue readiness: ${pr} is no longer the exact open PR at ${publishedHead}`);
      }
      if (reopening && (live.isDraft || !historical)) {
        checkPriorLand(dirname(reopening.context), old, entries, reopening.prepared);
        origin.verify(replacementPredecessor(old, reopening).onto, { supplied: live.remoteHead });
      }
      if (live.isDraft) {
        if (removed) throw Error('The checkout was retired while delivery was still a draft');
        return { ...result, ...live };
      }
      if (historical) {
        onHistorical(saved ?? { pr, baseBranch, branch, head: live.prHead });
        return;
      }
      // The old ready outcome predates the redraft. Only the continued Land attempt can explain the new flag.
      const current = lastLand.closeoutFrom === land.attempt ? actionEvidence ?? lastLand : undefined;
      return { ...result, ...live, ...verifyRetainedCloseoutReady(current, { pr, baseBranch, branch, head: publishedHead }, removed, evidenceDir) };
    }
    const local = land.localLand ?? previous.closeoutLocal ?? { head: actionHead ?? land.landHead, repo: repo ?? null };
    if (previous.closeoutFrom && !isDeepStrictEqual(previous.closeoutLocal, local) ||
        ![local.head, land.head].every(sha => /^[a-f0-9]{40}$/.test(sha)) || !settledHead && local.head === land.head) {
      throw Error('The Land receipt or handoff has no exact local closeout identity');
    }
    try {
      git(land.base, '--no-replace-objects', 'merge-base', '--is-ancestor', land.head, local.head);
      git(land.base, '--no-replace-objects', 'merge-base', '--is-ancestor', local.head, head);
    } catch { throw Error('Current HEAD does not retain the verified Land input and local closeout commits'); }
    Object.assign(result, { ...((!removed || !actionHead) && { localHead: local.head }), repo: local.repo, input: land.head });
    // A local checkout issue need not conceal facts already verified on the remote, or vice versa.
    if (!removed) {
      try { cleanLandCheckout(land.checkout); } catch (error) { result.localIssue = error.message; }
    }
    if (repo !== undefined && repo !== local.repo) publicationIssue ??= 'The original Build repository disagrees with the retained Land receipt';
    if (!local.repo) publicationIssue ??= 'The original Build repository could not be verified for the local closeout';
    if (publicationIssue) throw Error(publicationIssue);
    const { reopening, old, historicalPR } = retainedReopening(attempts, land, entries);
    let predecessor;
    if (reopening) {
      checkPriorLand(dirname(reopening.context), old, entries, reopening.prepared);
      predecessor = replacementPredecessor(old, reopening);
    }
    const history = closeoutHistory(attempts, land, local, head, checkReceipt, historicalPR);
    const live = observeCloseout({ ...land, closeoutLocal: local, closeoutRemoteHead: history.remoteHead },
      local.repo, head, { continuedPR: history.pr, settled: removed, historicalPR, readRefs: origin?.read });
    if (predecessor) origin.verify(predecessor.onto, { supplied: live.remoteHead });
    if (live.state === 'open' && !live.isDraft) {
      const ready = verifyRetainedCloseoutReady(live.prHead === (settledHead ?? lastLand.head) ? actionEvidence ?? lastLand : undefined,
        { pr: live.pr, baseBranch: live.baseBranch, branch: live.branch, head: live.prHead }, removed, evidenceDir);
      if (ready.publication) {
        if (head !== ready.publication.head) result.localIssue = retainedSourceHold(land, head, ready.publication.head);
        return { ...result, ...live, ...ready, localHead: local.head, removed };
      }
      return { ...result, ...live, ...ready };
    }
    if (removed) throw Error('The checkout disappeared before verified ready delivery');
    return { ...result, ...live, ...(historicalPR && { historicalPR }) };
  } catch (error) {
    if (historical && !recheckReadiness) {
      if (observingHistorical || error instanceof ForgeUnavailable) onHistorical(error);
      return;
    }
    return { ...result, state: 'uncertain', issue: error.message };
  }
}

const sameBuildSubject = (a, b) => ['parent', 'task', 'base', 'checkout', 'branch', 'context'].every(key => a[key] === b[key]);
const lostDraftOutput = row => settledInterruption(row) && unverifiedLand(row) && !row.cleanupOnly &&
  (row.landAdmission || row.deliveryPublication && row.landHead);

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
  const head = row.landHead;
  if (!/^[0-9a-f]{40}$/.test(head)) throw Error('Land did not record a verified local output commit');
  const { pr, baseBranch, branch } = admission;
  return { pr, baseBranch, branch, head, draft: true };
}

// Saved publication can support local evidence only while the original checkout and live Git ref still match.
function verifyRetainedLocal(row, publication, cwd, localHead = publication.head, readRefs) {
  if (landCheckout(row, cwd).head !== localHead) throw Error('The retained Land checkout no longer matches the settled candidate');
  cleanLandCheckout(row.checkout);
  verifyOriginHead(row, publication, readRefs);
}

const settledRevisionAssessor = row => ['reviewer', 'qa'].includes(row.role) && boundSettlement(row) &&
  sdkTerminalStatus(row.state) && sdkTerminalStatus(row.upstreamStatus) && !row.settledCandidate && !row.publication && !row.publicationError;

function publicationCheckpoint(attempts, entries, cwd, { checkReceipt, simplify, firstDraft,
  restoration, verifyRestoration, retiredNoOp, retirementPending, settledNoOp, admissions, cleanupRecovery, historicalObservation, readRefs }) {
  const previous = attempts.at(-1).data;
  if (firstDraft || previous.publication?.draft || previous.deliveryPublication && !settledLand(previous) ||
      lostDraftOutput(previous) || anchoredDraft(attempts)) {
    const index = firstDraft ? attempts.findIndex(({ data }) => data === firstDraft) :
      attempts.findLastIndex(({ data }) => settledLand(data) && data.publication?.draft || lostDraftOutput(data));
    const row = attempts[index]?.data;
    if (!row || previous.executionSettled !== true) throw Error('The original draft outcome is not settled');
    const recovered = !firstDraft && !row.publication;
    const { repo: draftRepo, ...draft } = firstDraft?.landAdmission ?? {};
    const anchor = row.publication ? row : { ...row, publication: firstDraft ? draft : observedLandOutput(attempts, index, checkReceipt) };
    const closeoutHead = firstDraft ? undefined : draftCloseoutHead(anchor, anchor.publication);
    // A repeated Land observation at the same input and output does not start a new subject.
    let startIndex = index;
    while (startIndex > 0) {
      const current = attempts[startIndex].data;
      if (current.head !== anchor.publication.head || !isDeepStrictEqual(current.deliveryPublication, anchor.publication)) break;
      const prior = attempts.slice(0, startIndex).findLastIndex(({ data }) => settledLand(data) && data.publication?.draft || lostDraftOutput(data));
      if (prior < 0) break;
      const earlier = attempts[prior].data;
      if (earlier.checkout !== anchor.checkout) break;
      if (!earlier.publication && earlier.landHead !== anchor.publication.head) break;
      if (!isDeepStrictEqual(earlier.publication ?? observedLandOutput(attempts, prior, checkReceipt), anchor.publication)) break;
      checkReceipt(earlier);
      startIndex = prior;
    }
    // The published draft and local candidate can diverge while a confirmed defect is being repaired.
    // Recover both from the original draft and its matched settlements, never from live HEAD alone.
    let published = anchor.publication, supplied;
    // Keep the bound Land attempt, not just its head, across evidence work and no-start refusals.
    let unreadLand = recovered ? { row, head: published.head } : undefined;
    let deliveryHead = firstDraft?.head ?? published.head, deliveryReviewed = false;
    if (firstDraft && deliveryHead !== published.head) {
      git(anchor.base, '--no-replace-objects', 'merge-base', '--is-ancestor', published.head, deliveryHead);
      const reviewIndex = attempts.slice(0, index).findLastIndex(({ data }) => data.role === 'reviewer' && data.admitted === true);
      const review = attempts[reviewIndex]?.data;
      if (review?.head === deliveryHead && review.state === 'completed' && review.upstreamStatus === 'completed' && !review.reason &&
          sameBuildSubject(review, anchor) && boundSettlement(review) && matchesDispatch(attempts[reviewIndex - 1]?.data, review)) {
        checkReceipt(review);
        deliveryReviewed = true;
      }
    }
    const reopening = entries.findLast(entry => reopeningEntry(entry) && entry.data.task === anchor.task)?.data;
    const { holds: activeRefusals, noStarts, heldAtDispatch } = admissions;
    for (let i = startIndex + 1; i < attempts.length; i++) {
      const start = attempts[i], dispatch = start.data;
      const refusal = heldAtDispatch.get(dispatch);
      const preflightRefusal = dispatch.state === 'not-started' && noStarts.has(dispatch);
      const settlement = preflightRefusal ? start : attempts[++i];
      const outcome = settlement?.data;
      const count = buildRepairCount(entries.slice(0, entries.indexOf(start)), anchor.task);
      if (!outcome || outcome.executionSettled !== true || outcome.state === 'uncertain' ||
          !preflightRefusal && !matchesDispatch(dispatch, outcome) ||
          !(isDeepStrictEqual(outcome.deliveryPublication, published) ||
            supplied && isDeepStrictEqual(outcome.deliveryPublication, { ...published, head: supplied })) || outcome.head !== deliveryHead ||
          !count || outcome.repairsUsed !== count.used + (outcome.repair && !refusal ? 1 : 0) || outcome.repair && outcome.role !== 'engineer' ||
          !sameBuildSubject(outcome, anchor)) {
        throw Error('The delivery attempt does not match the original draft');
      }
      checkReceipt(outcome);
      const noStart = noStarts.has(outcome);
      const assessor = ['reviewer', 'qa'].includes(outcome.role);
      const land = outcome.role === 'land' && !outcome.cleanupOnly;
      const settledAssessor = assessor && boundSettlement(outcome) && sdkTerminalStatus(outcome.upstreamStatus) &&
        sdkTerminalStatus(outcome.state) && !outcome.settledCandidate && !outcome.publication && !outcome.publicationError;
      const settledDelivery = land && boundSettlement(outcome) && (settledLand(outcome) || unreadDraftLand(outcome));
      if (noStart && (!dispatchIdentity(dispatch) || outcome.deliveryPublication.draft !== true ||
          outcome.publicationBase !== outcome.deliveryPublication.baseBranch)) throw unsettledAttempt(outcome);
      if (firstDraft && !(noStart || settledAssessor || settledDelivery || prerequisiteError(outcome) ||
          outcome.role === 'engineer' && boundSettlement(outcome) && outcome.state === 'completed' &&
          outcome.upstreamStatus === 'completed' && !outcome.reason && /^[a-f0-9]{40}$/.test(outcome.settledCandidate?.head))) {
        throw unsettledAttempt(outcome);
      }
      if (outcome.role === 'land' && outcome.admitted === true) {
        unreadLand = !preflightRefusal && unreadDraftLand(outcome) &&
          dispatchIdentity(dispatch) && dispatch.publicationBase === outcome.publicationBase &&
          isDeepStrictEqual(dispatch.deliveryPublication, outcome.deliveryPublication) ? { row: outcome, head: outcome.head } : undefined;
      }
      if (outcome.deliveryPublication.head !== published.head) {
        published = outcome.deliveryPublication;
        if (unreadLand?.head !== published.head) unreadLand = undefined;
        supplied = undefined;
      }
      const output = outcome.settledCandidate;
      if (output) {
        if (outcome.role !== 'engineer' || outcome.admitted !== true || outcome.state !== 'completed' || output.branch !== anchor.branch) {
          throw Error('The draft repair did not record a verified candidate');
        }
        if (output.head !== deliveryHead) {
          git(anchor.base, '--no-replace-objects', 'merge-base', '--is-ancestor', deliveryHead, output.head);
          deliveryHead = output.head;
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
    if (!recovered) checkReceipt(row);
    const removed = checkoutRemoved(anchor);
    if (removed && !closeoutHead) throw Error('The checkout was retired without a verified TASK closeout');
    const unread = unreadLand?.head === published.head ? unreadLand.row : undefined;
    if (removed && previous !== row && previous.publicationError && !unread) {
      throw Error('The checkout disappeared before a verified delivery settlement');
    }
    if (!removed) requireRegisteredCheckout(cwd, anchor);
    const candidate = !removed && readCandidate(anchor.checkout);
    if (candidate && candidate.branch !== anchor.branch) throw Error('The original draft branch changed');
    let actual, publicationIssue;
    // An outage holds hosted effects, not evidence on a verified local subject. Preflight may leave no refusal row.
    const offlineDraft = error => {
      if (!(error instanceof ForgeUnavailable) || !published.draft || !candidate || candidate.head !== deliveryHead ||
          unread && (recovered || !closeoutHead || candidate.head !== published.head)) throw error;
      verifyRetainedLocal(anchor, published, cwd, deliveryHead, readRefs);
      publicationIssue = error.message;
      return published;
    };
    if (firstDraft) {
      // Verify destination and TASK identity as at first admission; the draft history owns its allowed heads.
      try {
        const { repo, ...live } = initialPublication({ ...anchor, head: deliveryHead }, published.baseBranch,
          anchor.landRecord, reopening?.merged.pr, originalBuildRepo(anchor, entries), published.pr, { readRefs }) ?? {};
        if (repo !== draftRepo) throw Error('The original draft repository changed');
        if (!live.head || live.head !== published.head && live.head !== supplied) throw Error('The exact open PR head changed');
        actual = live;
      } catch (error) {
        if (error instanceof ForgeUnavailable) actual = offlineDraft(error);
        else return { retryWarning: `Hold Land on ${published.pr}: ${error.message}` };
      }
    } else {
      try {
        actual = unread ? recoverDraftDelivery(unread, published, removed, retainedReopening(attempts, unread, entries).historicalPR, readRefs) :
          removed && !recovered && published.head === anchor.publication.head && !supplied ? recoverPublication(anchor, candidate, true, false, undefined, readRefs) :
          reconcileDraft(anchor, published, supplied, recovered || !closeoutHead, readRefs);
      } catch (error) { actual = offlineDraft(error); }
    }
    if (removed && (actual.draft || !unread && actual.head !== anchor.publication.head)) {
      throw Error('The checkout disappeared before a verified delivery settlement');
    }
    const sourceHold = cleanupRecovery && unread && closeoutHead && !actual.draft && candidate &&
      retainedSourceHold(anchor, landCheckout(anchor, cwd).head, actual.head);
    if (deliveryHead !== actual.head && !actual.draft || candidate && candidate.head !== deliveryHead && !sourceHold) {
      throw Error('The original PR must stay in draft and the checkout must match the settled repair');
    }
    const landRefusal = activeRefusals.get('land');
    // The verified draft may have caught up to the local candidate that the refusal already names.
    if ([...activeRefusals.values()].some(({ head, deliveryPublication: subject }) => subject &&
        (['pr', 'baseBranch', 'branch'].some(key => actual[key] !== subject[key]) ||
          actual.head !== subject.head && actual.head !== head))) {
      throw Error('The exact draft subject of an admission refusal changed');
    }
    if (candidate && !sourceHold && (activeRefusals.size || !actual.draft || recovered || !closeoutHead || actual.head !== published.head) && revisionEdits(anchor.checkout)) {
      throw Error('The retained Land checkout is not clean');
    }
    let readinessHold;
    if (!actual.draft) {
      if (unread && closeoutHead) {
        const evidenceDir = taskEvidenceDir(unread.base, unread.task, dirname(unread.context));
        readinessHold = verifyRetainedCloseoutReady(unread, actual, removed, evidenceDir).issue;
      } else {
        readinessHold = draftReadinessHold(undefined, actual);
        if (!closeoutHead) readinessHold += '. The PR appears ready without a verified TASK closeout';
      }
    }
    if (sourceHold) {
      if (readinessHold) {
        throw Error(candidate.head === actual.head ? `The retained Land checkout is not clean. ${readinessHold}` : readinessHold);
      }
      checkOutcomeReceipt(unread);
      return { closeout: { attempt: unread.attempt, head: candidate.head, localHead: actual.head,
        publication: actual, localIssue: sourceHold, removed } };
    }
    return { publication: { ...actual, removed }, revisionReady: false, delivery: anchor.publication,
      deliveryHead, deliveryReviewed, closeoutHead, readinessHold, landRefusal, publicationIssue };
  }
  if (previous.publicationError) {
    throw new Error('Land’s publication outcome is unknown. Verify the remote branch and PR before another publication.');
  }
  const restorationAnchor = restoration ? attempts.findIndex(entry => entry.id === restoration.afterEntry) : -1;
  const restoredLand = attempts[restorationAnchor]?.data;
  const restoredAssessment = row => row.head === restoredLand?.publication?.head && settledRevisionAssessor(row);
  if (restoration && (previous.admitted === false || unchangedRevision(previous) && previous.settledCandidate.edits === null || restoredAssessment(previous))) {
    const anchor = restorationAnchor, land = restoredLand;
    if (!validRestoration(land, restoration)) throw Error('The refusal has no matching restored publication');
    const historicalNoOp = settledNoOp && (simplify || retiredNoOp || retirementPending);
    const publication = historicalNoOp ? land.publication : verifyRestoration();
    const mismatch = () => Error('The restored publication refusal or dispatch does not match the unchanged candidate');
    let index = attempts.length - 1;
    while (index > anchor) {
      const row = attempts[index].data;
      const refused = row.admitted === false;
      const unchanged = row.head === publication.head && unchangedRevision(row);
      const assessed = restoredAssessment(row);
      if (!refused && !unchanged && !assessed) break;
      const start = index - (row.state === 'not-started' ? 0 : 1);
      if (start <= anchor || (refused ? !admissionRefusal(attempts, index) :
        !matchesDispatch(attempts[start].data, row) || !assessed && (!boundSettlement(row) ||
          row.role !== 'engineer' || row.upstreamStatus !== 'completed' || row.settledCandidate.edits !== null)) ||
          !isDeepStrictEqual(row.revisionPublication, publication) || row.checkout !== restoration.checkout ||
          ['workflow', 'parent', 'task', 'base', 'branch', 'context'].some(key => row[key] !== land[key]) ||
          row.head !== previous.head ||
          dirname(row.attempt) !== dirname(land.attempt)) throw mismatch();
      stageHistory(entries.slice(0, entries.indexOf(attempts[start])), row, land.parent, () => publication);
      checkReceipt(row);
      index = start - 1;
    }
    if (index === anchor) {
      if (previous.head !== publication.head || !retiredNoOp && readCandidate(restoration.checkout).head !== publication.head ||
          attempts.slice(anchor + 1).some(({ data }) => data.repair || data.role === 'land' || historicalNoOp && data.role !== 'engineer')) throw mismatch();
      checkReceipt(land);
      if (historicalNoOp) {
        // An empty branch listing also rules out a competing open delivery in this decision.
        const open = verifyRestoration(true);
        if (!open) {
          const merged = observeMerged(land, { exactCheckout: restoration.checkout, noOpen: true });
          if (merged) return { merged };
          throw Error('The original PR is no longer the open PR and no verified merge was found');
        }
        if (!isDeepStrictEqual(open, publication)) throw mismatch();
      }
    }
    if (!retiredNoOp && revisionEdits(restoration.checkout)) throw Error('The restored checkout is not clean');
    if (index === anchor) return { publication: { ...publication, removed: retiredNoOp }, revisionReady: true };
    const preceding = attempts[index].data;
    const { head, branch } = historyCandidate(preceding);
    if (preceding.executionSettled !== true || preceding.admitted !== true || preceding.state !== 'completed' ||
        preceding.checkout !== restoration.checkout || !isDeepStrictEqual(preceding.revisionPublication, publication) ||
        head === publication.head || head !== previous.head || branch !== previous.branch) throw mismatch();
    checkReceipt(preceding);
    return { publication };
  }
  const retainedIndex = !restoration && previous.revisionPublication && previous.role !== 'land' &&
    historyCandidate(previous).head !== previous.revisionPublication.head ?
    attempts.findLastIndex(({ data }) => data.role === 'land' && data.admitted === true) : -1;
  const retained = attempts[retainedIndex]?.data;
  if (completedLand(retained) && sameBuildSubject(retained, previous) &&
      isDeepStrictEqual(retained.publication, previous.revisionPublication)) {
    const verifyRevision = error => {
      if (!matchesDispatch(attempts[retainedIndex - 1]?.data, retained)) throw error;
      checkOutcomeReceipt(retained);
      checkCompletedCloseout(attempts, retained, entries, checkOutcomeReceipt);
      requireRegisteredCheckout(cwd, retained);
      verifySettledReadyRevision(attempts, retainedIndex, retained.checkout, admissions, error);
    };
    // A verified no-start on an already revised head is not a retry of initial revision Work.
    if (admissions?.noStarts.has(previous)) verifyRevision(Error('The refusal does not match the settled ready PR revision'));
    try { return { publication: verifyPublication(previous, retained.publication, readRefs), verifyLocalRevision: verifyRevision }; }
    catch (error) {
      if (!(error instanceof ForgeUnavailable)) throw error;
      verifyRevision(error);
      verifyOriginHead(retained, retained.publication, readRefs);
      return { publication: retained.publication, publicationIssue: error.message };
    }
  }
  const retries = [];
  let land = previous;
  const canRetry = index => {
    const row = attempts[index]?.data;
    return row?.role === 'engineer' && row.revisionPublication &&
      ((!restoration || row.head === restoredLand?.publication?.head) && unchangedRevision(row) ||
        row.publicationAdmissionError && admissionRefusal(attempts, index));
  };
  if (previous.publicationAdmissionError && !previous.revisionPublication && admissionRefusal(attempts)) {
    checkReceipt(previous);
    return {};
  }
  if (previous.publicationAdmissionError || canRetry(attempts.length - 1)) {
    let index = attempts.length - 1;
    while (index >= 0 && canRetry(index)) {
      const { data: row } = attempts[index--];
      if (!matchesDispatch(attempts[index--]?.data, row)) {
        throw new Error('The revision outcome disagrees with its original dispatch');
      }
      retries.push({ row, start: attempts[index + 1] });
    }
    const anchor = attempts[index];
    if (!retries.length || !completedLand(anchor?.data)) {
      throw new Error('The revision has no matching completed Land');
    }
    land = anchor.data;
    if (land.publicationError || land.publicationAdmissionError || retries.some(({ row, start }) => {
      const count = buildRepairCount(entries.slice(0, entries.indexOf(start)), land.task);
      return ['workflow', 'parent', 'base', 'branch', 'context'].some(key => row[key] !== land[key]) ||
        row.checkout !== (restoration?.checkout ?? land.checkout) || dirname(row.attempt) !== dirname(land.attempt) ||
        row.repairsUsed !== count?.used || row.repairLimit !== count?.limit;
    })) {
      throw new Error('The revision attempt disagrees with the original Land subject or repair accounting');
    }
    for (const row of [land, ...retries.slice(1).map(retry => retry.row)]) checkReceipt(row);
  }
  if (land.role === 'land' && land.admitted === true && !completedLand(land)) {
    throw new Error('Land did not complete; its publication or cleanup effects may need verification');
  }
  if (!completedLand(land)) return {
    publication: verifyRestoration() ?? (previous.revisionPublication && verifyPublication(previous, previous.revisionPublication, readRefs)),
  };
  checkCompletedCloseout(attempts, land, entries, checkReceipt);
  const target = restoration ? { ...land, checkout: restoration.checkout } : land;
  const removed = checkoutRemoved(target);
  let candidate;
  if (!removed) {
    requireRegisteredCheckout(cwd, target);
    candidate = readCandidate(target.checkout);
    if (candidate.branch !== land.branch) throw new Error(`the original checkout branch changed from ${land.branch}`);
  }
  const matchesPublication = publication => !!publication && retries.every(({ row }) =>
    row.head === publication.head && isDeepStrictEqual(row.revisionPublication, publication));
  // A new request can outlive the PR, whether the no-op left source behind or not.
  const mergeAfterNoOp = !restoration && simplify && settledNoOp && retries.length && matchesPublication(land.publication) &&
    (removed || candidate.head === land.publication.head);
  if (mergeAfterNoOp && land.publication.baseBranch !== 'develop') {
    throw Error('Recorded Land publication does not match this repository, branch and develop');
  }
  const restoredPublication = verifyRestoration();
  const revisionUnavailable = removed && retries.length && !retiredNoOp;
  if (revisionUnavailable && !mergeAfterNoOp) throw Error('The original revision checkout is unavailable');
  if (removed && !land.publication) return {};
  if (cleanupRecovery && !restoration && !removed && !retries.length && land.publication &&
      candidate.head !== land.publication.head) {
    // Only the coordinator's cleanup continuation can use the ready publication independently of source eligibility.
    const { head } = landCheckout(land, cwd);
    const localIssue = retainedSourceHold(land, head, land.publication.head);
    if (localIssue) {
      checkOutcomeReceipt(land);
      if (historicalObservation instanceof Error) throw historicalObservation;
      const publication = requireReadyPublication(recoverRecordedPublication(land, false, false, historicalObservation, readRefs));
      return { closeout: { attempt: land.attempt, head, localHead: publication.head, publication, localIssue, removed: false } };
    }
  }
  let publication;
  try {
    if (historicalObservation instanceof Error) throw historicalObservation;
    if (restoredPublication) {
      verifyRecordedLandOutput(land, restoredPublication);
      if (!removed && candidate.head !== restoredPublication.head) throw Error('The restored candidate changed from the published PR head');
      publication = restoredPublication;
    } else {
      publication = requireReadyPublication(recoverPublication(land, candidate, removed,
        (removed || simplify) && !restoration, land === previous ? historicalObservation : undefined, readRefs));
    }
  } catch (error) {
    const saved = land.publication;
    if (!(error instanceof ForgeUnavailable) || removed || restoration || retries.length ||
        !saved || originalBuildRepo(land, entries) !== githubOriginRepo(saved.pr.split('/pull/')[0]) ||
        !matchesDispatch(attempts.at(-2)?.data, land)) throw error;
    checkOutcomeReceipt(land);
    checkCompletedCloseout(attempts, land, entries, checkOutcomeReceipt);
    verifyRecordedLandOutput(land, saved);
    verifyRetainedLocal(land, saved, cwd, saved.head, readRefs);
    return { publication: { ...saved, removed }, closeoutHead: saved.head, publicationIssue: error.message };
  }
  if (mergeAfterNoOp && !publication) {
    const merged = observeMerged(land, { exactCheckout: target.checkout, noOpen: true });
    if (merged) return { merged };
    throw Error('The original PR is no longer the open PR and no verified merge was found');
  }
  if (revisionUnavailable) throw Error('The original revision checkout is unavailable');
  if (mergeAfterNoOp) verifyPublicationCheckout(land, publication, target.checkout);
  if (retries.length && !matchesPublication(publication)) {
    throw new Error('The revision attempt disagrees with the original publication');
  }
  return { publication: publication && { ...publication, removed }, revisionReady: !!publication };
}

export async function prepareSyncCheckout({ cwd, task, branch, context, sync, checkout, parent, find, signal }) {
  const base = worktreeRoots(cwd)[0], taskDir = buildTaskDir(base, task), run = dirname(context);
  if (dirname(run) !== taskDir || basename(context) !== 'context.md') throw Error('Select the canonical Sync run');
  readDocument(context);
  const subject = { base, task, branch, context, sync, checkout };
  const original = await resolveBuild({ cwd, task, find, sync: subject });
  if (!original.previous) throw Error('No settled Build publication matches this TASK, branch and PR');
  requireProjectLifecycle(original.project);
  checkout = original.checkout;
  if (checkout) requireRegisteredCheckout(base, { base, checkout });
  else if (!original.retired) checkout = original.previous.checkout;
  if (checkout === base) throw Error('Sync requires an isolated checkout');
  const candidate = checkout && readCandidate(checkout);
  if (candidate && candidate.branch !== branch) throw Error('The original Sync checkout branch changed');
  const request = { ...subject, checkout: checkout ?? base, head: candidate?.head,
    repairsUsed: original.repairsUsed, repairLimit: original.limit };
  const published = observeSync(request);
  const resumed = published !== sync.publishedHead;
  if (resumed && (!checkout || checkout !== original.syncCheckout ||
      syncScope({ ...request, role: 'land' }, taskEvidenceDir(base, task, run)).action !== 'verify-published')) {
    throw Error('Sync cannot verify the published candidate from this run');
  }
  signal?.throwIfAborted();
  claimBuild(taskDir, parent, run, 'sync');
  if (!resumed) checkout = projectWorktree(original.project, { base, task, branch, checkout }, sync.publishedHead);
  return { lifecycle: 'fight-project', checkout, ...readCandidate(checkout), repairsUsed: original.repairsUsed, repairLimit: original.limit,
    ...(resumed && { action: 'verify-published' }) };
}

function projectWorktree(project, subject, onto) {
  const result = runProject(requireProjectLifecycle(project), subject, 'worktree', { onto });
  if (!result.ok || !result.checkout || !result.completed.includes('checkout_ready')) {
    throw Error(result.diagnostic ?? 'Project checkout is not ready');
  }
  requireRegisteredCheckout(subject.base, { ...subject, checkout: result.checkout });
  return result.checkout;
}

export function prepareRestoration(run, append, entries) {
  const { previous, restorationLand, parent, taskDir, publication } = run;
  const land = restorationLand ?? previous;
  if (!ownsBuild(taskDir, parent, run.run)) throw Error('The original Build lock is required to restore the checkout');
  checkPriorLand(run.run, land, entries, run.prepared);
  const saved = run.restoration;
  if (saved && !validRestoration(land, saved)) throw Error('The replacement checkout does not match this Build');
  if (!checkoutRemoved(land)) throw Error('The original checkout is not retired');
  const exact = saved ? verifyRestoredPublication(land, saved.checkout) : recoverRecordedPublication(land, true);
  const { removed: _removed, ...expected } = publication;
  if (!isDeepStrictEqual(exact, expected)) throw Error('The original open publication changed before checkout restoration');
  let checkout = saved?.checkout;
  if (!checkout || checkoutRemoved({ base: land.base, checkout })) {
    checkout = projectWorktree(land.project, { ...land, checkout }, exact.head);
    verifyRestoredPublication(land, checkout);
  }
  const data = saved ?? { task: run.task, context: run.context, checkout, afterEntry: run.latest };
  if (!validRestoration(land, data)) throw Error('The replacement checkout does not match this Build');
  if (readCandidate(checkout).head !== exact.head || revisionEdits(checkout)) {
    throw Error('Replacement checkout differs from the exact clean published head; preserve it and reconcile before dispatch');
  }
  if (!saved) append(restorationType, data);
  return data;
}

function replacementSlug(row, merged) {
  return `${row.task.toLowerCase()}-after-pr-${merged.pr.split('/').at(-1)}`;
}

function validReopening(row, data) {
  const { merged } = data;
  return /^https:\/\/github\.com\/[\w.-]+\/[\w.-]+\/pull\/[1-9]\d*$/.test(merged?.pr) &&
    merged.branch === row.branch && merged.baseBranch === 'develop' &&
    (!row.publication || row.publication.pr === merged.pr) &&
    data.task === row.task && data.context === row.context && data.previousCheckout === row.checkout &&
    typeof data.checkout === 'string' && isAbsolute(data.checkout) && data.checkout !== row.base &&
    data.checkout !== row.checkout && typeof data.prepared === 'boolean' &&
    data.branch === `feature/${replacementSlug(row, merged)}` &&
    ['onto', 'published', 'revision'].every(key => /^[\da-f]{40}$/.test(data[key])) &&
    data.record === `planning/tasks/${row.task.slice(5)}-TASK.md`;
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

// Keep the exact ref inventory in this decision only, including the predecessor and develop guards.
function replacementOrigin(data) {
  if (!data) return;
  const baseRef = 'refs/heads/develop', branchRef = `refs/heads/${data.branch}`, originalRef = `refs/heads/${data.merged.branch}`;
  const locator = `origin/${originalRef}`;
  let observed;
  return {
    read(cwd, wanted) {
      if (!wanted.includes(branchRef)) return readOriginRefs(cwd, wanted);
      if (branchRef === originalRef) throw Error(`The replacement branch matches the original remote branch ${locator}; reconcile before retrying`);
      try { return observed = readOriginRefs(cwd, [baseRef, branchRef, originalRef]); }
      catch (error) {
        throw Error(`Could not verify the current base, replacement branch and original remote branch ${locator}; preserve the branches and retry the same Build: ${error.message}`);
      }
    },
    verify(onto, { prior, supplied } = {}) {
      if (!observed) throw Error('The replacement origin refs were not observed');
      const original = observed.get(originalRef), head = observed.get(branchRef);
      if (original && ![data.published, data.merged.head].includes(original)) {
        throw Error(`Original remote branch ${locator} is not at the verified Land closeout or merged PR head; preserve it and reconcile before retrying this Build`);
      }
      if (observed.get(baseRef) !== onto || (head ? ![prior?.head, supplied].includes(head) : prior)) {
        throw Error('Origin develop or the replacement branch changed; reconcile and retry the same Build');
      }
      return head;
    },
  };
}

function verifyReplacementDraft(row, data, head, { prior } = {}) {
  const open = initialPublication({ ...row, checkout: data.checkout, head: data.onto, branch: data.branch },
    'develop', data.record, data.merged.pr, undefined, prior?.pr, { remoteHead: head });
  if (open?.head && !open.draft) {
    throw Error(`The replacement PR ${open.pr} does not match the verified draft and remote head; reconcile before dispatch`);
  }
  return open;
}

function replacementPredecessor(land, reopening, onUnavailable) {
  if (!checkoutRemoved(land)) throw Error('The original merged publication changed');
  let mergedIssue;
  try {
    if (!isDeepStrictEqual(observeMerged(land), reopening.merged)) throw Error('The original merged publication changed');
  } catch (error) {
    if (!(error instanceof ForgeUnavailable) || !onUnavailable) throw error;
    mergedIssue = error;
  }
  // Approval comes from origin/develop, not evidence written on the replacement branch.
  const proof = reopenedTask(land, reopening.merged);
  if (proof.closed || proof.revision !== reopening.revision || proof.published !== reopening.published) {
    throw Error('The approved TASK revision changed on origin/develop; preserve the candidate and reconcile before dispatch');
  }
  git(land.base, 'merge-base', '--is-ancestor', reopening.onto, proof.onto);
  return { onto: proof.onto, mergedIssue };
}

function verifyReplacement(land, reopening, progress, onUnavailable) {
  const { onto, mergedIssue } = replacementPredecessor(land, reopening, onUnavailable);
  let replacementIssue, publication;
  const origin = replacementOrigin(reopening);
  origin.read(land.base, [`refs/heads/${reopening.branch}`]);
  const remoteHead = origin.verify(onto, progress);
  try { publication = verifyReplacementDraft(land, reopening, remoteHead, progress); }
  catch (error) {
    if (!(error instanceof ForgeUnavailable) || !onUnavailable) throw error;
    replacementIssue = error;
  }
  // Check the durable subject after ruling out contradictory live results. Do not return hosted proof.
  if (mergedIssue || replacementIssue) {
    onUnavailable(mergedIssue ?? replacementIssue, remoteHead);
    return;
  }
  return { open: publication?.head ? publication : null,
    progress: remoteHead && { head: remoteHead, ...(publication?.pr && { pr: publication.pr }) } };
}

function verifyReplacementPublication(attempts, reopening, publication, checkout, origin, checkOriginal, issue, verifyLocalRevision) {
  const old = attempts.find(({ id }) => id === reopening.afterEntry)?.data;
  if (!completedLand(old) || !validReopening(old, reopening) || publication.branch !== reopening.branch ||
      publication.baseBranch !== reopening.merged.baseBranch) {
    throw Error('The original merged publication or replacement branch is unverified');
  }
  checkOriginal(old);
  const { onto, mergedIssue } = replacementPredecessor(old, reopening, issue || verifyLocalRevision);
  origin.verify(onto, { prior: publication });
  // The checkpoint owns the replacement PR. These are the reopening's remaining local binding checks.
  publicationBinding({ ...old, checkout, branch: reopening.branch, head: reopening.onto }, 'develop',
    reopening.record, reopening.merged.pr, undefined, publication.pr);
  if (mergedIssue && !issue) {
    verifyLocalRevision(mergedIssue);
    issue = mergedIssue.message;
  }
  return issue;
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
  const branch = `feature/${replacementSlug(previous, merged)}`;
  const subject = { base, task: run.task, branch };
  let data = run.reopening;
  if (!data) {
    const plan = runProject(requireProjectLifecycle(previous.project), subject, 'worktree', { planReopening: true });
    if (!plan.ok || !plan.completed.includes('checkout_planned')) throw Error(plan.diagnostic ?? 'Project checkout could not be planned');
    data = { task: run.task, context: run.context, afterEntry: run.latest, prepared: !!run.prepared,
      previousCheckout: previous.checkout, merged, ...proof, branch, checkout: plan.checkout };
  }
  if (!validReopening(previous, data)) throw Error('The reopened TASK does not match the recorded replacement target');
  const { checkout } = data;
  authorizeCheckout?.(checkout);
  const origin = replacementOrigin(data);
  origin.read(base, [`refs/heads/${branch}`]);
  verifyReplacementDraft(previous, data, origin.verify(proof.onto));
  git(base, 'merge-base', '--is-ancestor', data.onto, proof.onto);
  if (!run.reopening) append(reopeningType, data); // Bind the command's plan before allocation can create a ref.
  projectWorktree(previous.project, { ...subject, checkout }, data.onto);
  publicationBinding({ ...previous, checkout, branch, head: data.onto }, 'develop', data.record, merged.pr);
  const candidate = readCandidate(checkout);
  if (candidate.head !== data.onto || candidate.branch !== data.branch || revisionEdits(checkout)) {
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
  checkCompletedCloseout(attempts, land, entries, checkOutcomeReceipt);
}

// Keep the verified publication attached to this recovery without rewriting receipts.
export const recoveredPublications = new WeakMap();
export const revisionEdits = checkout => gitOutput(checkout, '--no-optional-locks', '-c', 'core.quotePath=true', 'status', '--porcelain=v1',
  '--untracked-files=all', '--ignore-submodules=none').trimEnd();

// Only the last admitted, settled Engineer on this unchanged publication can leave resumable edits.
export function pendingRevision(previous) {
  if (previous.role !== 'engineer' || previous.revisionPublication?.head !== previous.head || !unchangedRevision(previous)) return;
  const snapshot = revisionSnapshot(previous.checkout);
  if (!snapshot.digest) return;
  const recorded = previous.settledCandidate.edits;
  if (recorded !== snapshot.digest) {
    throw Error('Pending local edits differ from the verified Engineer outcome or could not be recorded. Preserve them and reconcile the checkout.');
  }
  return snapshot;
}

const independentEvidence = request => !request.repair && ['reviewer', 'qa'].includes(request.role);

function cleanReadyRevision(checkout, previous) {
  const current = readCandidate(checkout), expected = historyCandidate(previous);
  if (current.head !== expected.head || current.branch !== expected.branch) throw Error('The ready PR revision candidate changed');
  if (revisionEdits(checkout)) throw Error('The ready PR revision checkout is not clean');
  return current;
}

function verifySettledReadyRevision(attempts, anchor, checkout, admissions, error) {
  const land = attempts[anchor].data, previous = attempts.at(-1).data;
  const current = cleanReadyRevision(checkout, previous);
  const stages = attempts.slice(anchor + 1).map(({ data }) => data);
  const index = stages.findLastIndex(row => row.role === 'engineer' && row.admitted === true);
  const work = stages[index];
  if (current.head === land.publication.head || !work || !matchesDispatch(stages[index - 1], work) || !boundSettlement(work) ||
      work.state !== 'completed' || work.upstreamStatus !== 'completed' || work.reason ||
      work.checkout !== checkout || !sameBuildSubject(work, previous) || !isDeepStrictEqual(work.revisionPublication, land.publication) ||
      work.settledCandidate?.head !== current.head || work.settledCandidate.branch !== current.branch || stages.some(row =>
        row.role === 'land' && row.executionSettled === true && !admissions.noStarts.has(row))) throw error;
  if (previous !== work && !admissions.noStarts.has(previous) &&
      !(settledRevisionAssessor(previous) && matchesDispatch(stages.at(-2), previous))) throw error;
  checkOutcomeReceipt(work);
  git(land.base, '--no-replace-objects', 'merge-base', '--is-ancestor', land.publication.head, current.head);
}

function restoredCheckpoint(attempts, land, restoration, admissions, readRefs) {
  const previous = attempts.at(-1).data;
  const verifyLocalRevision = error => {
    const anchor = attempts.findIndex(entry => entry.id === restoration.afterEntry);
    verifySettledReadyRevision(attempts, anchor, restoration.checkout, admissions, error);
  };
  let issue;
  const publication = verifyRestoredPublication(land, restoration.checkout, error => {
    if (historyCandidate(previous).head === land.publication.head) {
      // Keep the verified baseline retry; initial restoration still requires a live PR result.
      cleanReadyRevision(restoration.checkout, previous);
      if (!admissions.publicationRefusal) throw error;
    } else verifyLocalRevision(error);
    issue = error.message;
  }, readRefs);
  if (land !== previous && !isDeepStrictEqual(previous.revisionPublication, publication)) {
    throw Error('The settled stage is not bound to the restored open PR');
  }
  return { publication, issue, verifyLocalRevision };
}

const replacementBeforeLand = (attempts, reopening, restoration, firstDraft) => reopening && !restoration && !firstDraft &&
  !attempts.some(({ data }) => data.checkout === reopening.checkout && data.role === 'land' && data.admitted === true);

function replacementCheckpoint(attempts, entries, reopening, admissions) {
  const old = attempts.find(entry => entry.id === reopening.afterEntry)?.data;
  const stages = attempts.filter(({ data }) => data.checkout === reopening.checkout).map(({ data }) => data);
  if (!validReopening(old, reopening)) throw Error('The reopened TASK does not match the recorded replacement target');
  checkPriorLand(dirname(reopening.context), old, entries, reopening.prepared);
  const previous = attempts.at(-1).data;
  const warning = previous.checkout === reopening.checkout && previous.publicationAdmissionError &&
    checkReplacementRefusals(attempts, entries, reopening, checkOutcomeReceipt).warning;
  const engineer = replacementEngineer(stages, reopening);
  if (admissions.publicationRefusal && revisionEdits(reopening.checkout)) throw Error('The replacement checkout is not clean');
  const progress = replacementProgress(stages, reopening, engineer);
  let publicationIssue;
  const onUnavailable = engineer ? (error, remoteHead) => {
    const { prior, supplied } = progress;
    requireRegisteredCheckout(old.base, { base: old.base, checkout: reopening.checkout });
    const current = readCandidate(reopening.checkout);
    if (!supplied || current.branch !== reopening.branch || current.head !== supplied) throw Error('The replacement candidate changed');
    if (prior?.pr) {
      // A later no-start may repeat this binding but cannot establish it.
      const index = stages.findLastIndex(row => boundSettlement(row) && sdkTerminalStatus(row.upstreamStatus) &&
        isDeepStrictEqual(row.replacementPublication, prior));
      if (index < 0 || !matchesDispatch(stages[index - 1], stages[index]) || prior.head !== supplied) throw error;
      checkOutcomeReceipt(stages[index]);
      landCheckout({ ...old, checkout: reopening.checkout, branch: reopening.branch }, old.base);
      cleanLandCheckout(reopening.checkout);
    } else {
      // A pushed ref or admitted same-head Work may have left publication effects. A failed read cannot settle them.
      if (prior || remoteHead || stages.some(row => row.role === 'engineer' && row.admitted === true && !row.repair && row.head === supplied)) throw error;
      const index = stages.lastIndexOf(engineer);
      if (!matchesDispatch(stages[index - 1], engineer)) throw error;
      checkOutcomeReceipt(engineer);
      if (revisionEdits(reopening.checkout)) throw Error('The replacement checkout is not clean');
    }
    publicationIssue = error.message;
  } : undefined;
  const verified = verifyReplacement(old, reopening, progress, onUnavailable);
  return { old, stages, engineer, verified, retryWarning: warning, publicationIssue };
}

// Read and classify the saved subject once. Callers present the result or authorize a specific request.
function publicationDecision(attempts, entries, cwd, { reopening, admissions, simplify, simplification,
  cleanupRecovery = true, recheckReadiness = false } = {}) {
  const previous = attempts.at(-1).data;
  const origin = replacementOrigin(reopening);
  let historicalObservation;
  const closeout = closeoutCheckpoint(attempts, cwd, entries, { checkReceipt: checkOutcomeReceipt, origin, recheckReadiness,
    onHistorical: observation => { historicalObservation = observation; } });
  if (closeout) return { closeout };
  if (attempts.some(({ data }) => data.cleanupOnly)) throw Error('Resume cleanup-only Land on its original harness installation');
  const transition = restorationTransition(entries, previous.task, reopening);
  const restoration = activeRestoration(entries, previous.task);
  const firstDraft = firstLandAdmission(attempts, previous);
  admissions ??= buildAdmissions(entries, previous.task, reopening);
  const settledNoOp = simplification?.noOp && simplification.engineer === previous;
  const facts = { transition, restoration, firstDraft, admissions, settledNoOp };
  if (replacementBeforeLand(attempts, reopening, restoration, firstDraft)) {
    const replacement = replacementCheckpoint(attempts, entries, reopening, admissions);
    return { ...facts, replacement, retryWarning: replacement.retryWarning, publicationIssue: replacement.publicationIssue };
  }
  if (!transition && !(previous.role === 'land' && previous.admitted === true || previous.revisionPublication ||
      previous.publicationAdmissionError || previous.deliveryPublication || firstDraft || anchoredDraft(attempts))) return facts;
  const retiredLand = transition && attempts.find(entry => entry.id === transition.afterEntry)?.data;
  if (transition) {
    if (!validRestoration(retiredLand, transition) || !restoration && !checkoutRemoved(retiredLand)) {
      throw Error('The original Land checkout and its restoration could not be verified');
    }
    checkOutcomeReceipt(retiredLand);
    checkCompletedCloseout(attempts, retiredLand, entries, checkOutcomeReceipt);
  }
  const retiredNoOp = !!(settledNoOp && restoration && checkoutRemoved({ base: previous.base, checkout: restoration.checkout }));
  const retirementPending = !!(settledNoOp && restoration && !retiredNoOp && simplification.scope.restoredForCleanup);
  const restored = restoration && !settledNoOp && restoredCheckpoint(attempts, retiredLand, restoration, admissions, origin?.read);
  const verifyRestoration = allowMissing => restored?.publication ?? (restoration &&
    verifyRestoredPublication(retiredLand, restoration.checkout, undefined, origin?.read, allowMissing));
  const ended = historicalObservation?.state ? historicalObservation : undefined;
  const decision = publicationCheckpoint(attempts, entries, cwd, { checkReceipt: checkOutcomeReceipt, firstDraft,
    simplify, restoration, verifyRestoration, retiredNoOp, retirementPending, settledNoOp, admissions,
    cleanupRecovery, historicalObservation: ended ? null : historicalObservation, readRefs: origin?.read });
  if (decision.merged) return { ...decision, cleanNoOp: true, retirementPending };
  const observed = decision.closeout?.publication ?? decision.publication;
  let publicationIssue = decision.publicationIssue ?? restored?.issue;
  if (reopening && observed) {
    publicationIssue = verifyReplacementPublication(attempts, reopening, observed, restoration?.checkout ?? previous.checkout, origin,
      old => checkPriorLand(dirname(old.context), old, entries, reopening.prepared), publicationIssue,
      restored?.verifyLocalRevision ?? decision.verifyLocalRevision);
  } else if (reopening && !decision.retryWarning && !settledLand(previous)) {
    const stages = attempts.filter(({ data }) => data.checkout === reopening.checkout).map(({ data }) => data);
    const old = attempts.find(entry => entry.id === reopening.afterEntry).data;
    verifyReplacement(old, reopening, replacementProgress(stages, reopening));
  }
  if (!observed && completedLand(previous) && (checkoutRemoved(previous) || simplify && previous.publication)) {
    const merged = observeMerged(previous, { noOpen: true, ended });
    if (merged) return { merged };
    if (previous.publication) throw Error('The original PR is no longer the open PR and no verified merge was found');
  }
  return { ...facts, ...decision, assessed: true, retiredLand, retiredNoOp, retirementPending, publicationIssue };
}

export function checkPublicationStage(ctx, request, entries, admissions) {
  if (request.workflow !== 'build') return;
  const attempts = entries.filter(entry => attemptEntry(entry) && entry.data.task === request.task && entry.data.workflow === 'build');
  const latest = attempts.at(-1);
  if (!latest) return;
  const previous = latest.data;
  const pinned = recoveredPublications.get(ctx.sessionManager);
  const reopening = entries.findLast(entry => reopeningEntry(entry) && entry.data.task === request.task)?.data;
  const hold = reason => { throw Error(`${reason}. Reconcile the original Build and same open PR; do not replay a settled stage`); };
  const run = dirname(request.context);
  const native = entries.some(entry => entry.type === 'custom' && entry.customType === intakeType &&
    entry.data.task === request.task && entry.data.run === run);
  let required = pinned?.context === request.context && pinned.prepared;
  const check = (recheckReadiness = false) => {
    let decision;
    try { decision = publicationDecision(attempts, entries, ctx.cwd, { reopening, admissions, recheckReadiness }); }
    catch (error) { hold(error.message); }
    const { closeout, restoration, transition, retiredLand, replacement, firstDraft, revisionReady, delivery, deliveryHead,
      deliveryReviewed, closeoutHead, readinessHold, landRefusal, publication: observed, publicationIssue } = decision;
    if (!closeout && !replacement && !decision.assessed && !decision.merged) return;
    let ledger;
    try { ledger = readDocument(join(run, 'ledger.md')); }
    catch { hold('The original ledger is missing or unreadable'); }
    if (decision.assessed) checkOutcomeReceipt(previous);
    required = reconcilePreparedStart(run, ledger, attempts, { native, required });
    if (closeout) {
      if (closeout.readinessOnly && request.role === 'engineer') {
        throw Error('The original PR was redrafted; this checkpoint does not authorize source changes');
      }
      if (previous.parent !== ctx.sessionManager.getSessionId() || request.checkout !== previous.checkout ||
          request.context !== previous.context || request.base !== previous.base || request.branch !== previous.branch ||
          attempts.some(({ data }) => request.attempt === data.attempt) ||
          request.record !== join(previous.checkout, scopePath(previous.task))) {
        throw Error('The continuation does not match the original Land checkout and a fresh attempt');
      }
      if (!closeout.localHead) throw Error(closeout.issue);
      if (request.head !== closeout.head) throw Error('Current HEAD differs from the requested Land continuation candidate');
      // Remote uncertainty only holds delivery, not independent assessment or actual implementation repair.
      if (request.role === 'land') {
        if (closeout.issue) throw Error(closeout.issue);
        if (closeout.publication) hold('Delivery is already verified. Continue only eligible cleanup from the safe checkout');
        if (['closed', 'merged'].includes(closeout.state)) throw Error(`The original PR ${closeout.pr} is already ${closeout.state}; no replacement publication`);
        if (request.publicationBase !== closeout.baseBranch) throw Error('The continuation changed the intended PR base');
        const scope = activeScope(entries, request.task);
        if (scope) {
          requireCleanScope(scope.checkout);
          verifyScope(scope, { head: closeout.head, branch: closeout.branch }, closeout.head);
        }
      }
      if (closeout.localIssue) throw Error(closeout.localIssue);
      if (request.role === 'engineer' && !request.repair) throw Error('Administrative Land continuation is not an Engineer stage');
      if (request.role === 'land') return { closeout };
      const { attempt, head, branch, baseBranch, localHead, repo, input, readinessOnly, issue } = closeout;
      return { closeout: { attempt, head, branch, baseBranch, localHead, repo, input, readinessOnly, issue, state: 'local' } };
    }
    if (recheckReadiness) hold('Land closeout changed since dispatch preflight');
    if (decision.merged) hold('The original publication is merged; no worker may replay it');
    if (decision.retryWarning && !replacement) hold(decision.retryWarning);
    if (publicationIssue && !independentEvidence(request)) hold(publicationIssue);
    const ownsRun = () => ownsBuild(dirname(run), previous.parent, run);
    if (replacement) {
      const { old, stages, engineer, verified } = replacement;
      if (old.parent !== ctx.sessionManager.getSessionId() || request.context !== reopening.context || request.base !== old.base ||
          request.checkout !== reopening.checkout || request.branch !== reopening.branch ||
          request.record !== join(request.checkout, reopening.record) || !ownsRun()) {
        throw Error('The reopened TASK does not match the lock and recorded replacement target');
      }
      if (!engineer) {
        if (request.role !== 'engineer' || request.repair || request.head !== reopening.onto || revisionEdits(request.checkout)) {
          throw Error('Only a fresh Engineer on the verified replacement base can start the reopened TASK');
        }
      } else {
        replacementCandidate(stages, request, reopening, engineer);
        git(old.base, 'merge-base', '--is-ancestor', reopening.onto, request.head);
      }
      const initial = verified && request.role === 'land' ? initialPublication(request, reopening.merged.baseBranch,
        reopening.record, reopening.merged.pr, originalBuildRepo(request, entries), verified.open?.pr, { open: verified.open }) : undefined;
      return { replacementPublication: verified?.progress, initial, warning: decision.retryWarning, publicationIssue };
    }
    if (previous.parent !== ctx.sessionManager.getSessionId() || dirname(previous.attempt) !== run ||
        previous.context !== request.context || (restoration?.checkout ?? previous.checkout) !== request.checkout || previous.base !== request.base) {
      hold('The publication belongs to another attempt, session or checkout');
    }
    if (transition && (retiredLand.parent !== previous.parent || retiredLand.base !== request.base || retiredLand.context !== request.context ||
        dirname(retiredLand.attempt) !== run || request.checkout !== transition.checkout || !ownsRun() ||
        request.record !== join(request.checkout, scopePath(request.task)))) {
      hold('The restored checkout does not match the original settled Land and Build lock');
    }
    if (transition && (!observed || ['pr', 'baseBranch', 'branch'].some(key => observed[key] !== retiredLand.publication[key]))) {
      hold('The revision no longer matches the restored open PR');
    }
    if (observed && (request.branch !== observed.branch || !observed.removed && readCandidate(request.checkout).branch !== observed.branch)) {
      hold(`The checkout must stay on the original publication branch ${observed.branch}`);
    }
    if (restoration && readCandidate(request.checkout).head !== request.head) hold('The restored candidate changed');
    if (reopening && observed && (request.checkout !== (transition?.checkout ?? reopening.checkout) ||
        request.record !== join(request.checkout, reopening.record) || !ownsRun())) {
      hold('The reopened TASK does not match the lock and recorded replacement target');
    }
    if (readinessHold && (observed.removed || request.repair || !['reviewer', 'qa'].includes(request.role))) hold(readinessHold);
    if ([firstDraft, landRefusal].some(row => row?.landRecord && request.record !== join(request.checkout, row.landRecord))) {
      hold('Use the original TASK record from the Land refusal');
    }
    // For evidence work, a flag-only change does not replace the recovered PR or candidate.
    const matchesPinned = isDeepStrictEqual(pinned?.publication, observed) ||
      readinessHold && isDeepStrictEqual(pinned?.publication, { ...observed, draft: true });
    if (pinned?.entry === latest.id && !matchesPinned) {
      hold('The recovered publication binding changed');
    }
    if (request.role === 'land' && delivery && !observed.draft) {
      hold('Publication is already ready; resume Build to finish only outstanding project retirement');
    }
    if (delivery) {
      if (request.head !== deliveryHead || observed.removed || revisionEdits(request.checkout)) {
        hold('Use the clean settled candidate and exact retained PR for unfinished delivery');
      }
      if (!observed.draft && request.repair) hold('A repair requires the exact unfinished PR to remain in draft');
      if (request.role === 'land' && firstDraft && request.publicationBase !== observed.baseBranch) hold('Use the original publication base verified at first Land');
      if (request.role === 'land' && deliveryHead !== delivery.head && !deliveryReviewed) {
        hold('The repaired candidate needs fresh independent Review');
      }
    } else if (revisionReady || publicationIssue && completedLand(previous)) {
      if (request.head !== observed.head || observed.removed || request.repair || request.role !== 'engineer' &&
          !(independentEvidence(request) && (publicationIssue || restoration && decision.admissions.publicationRefusal))) {
        hold('Only a fresh Engineer revision without a repair debit on the exact open publication can follow completed Land');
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
      if ((request.role === 'land' || restoration && request.role === 'qa') && !attempts.some(({ data }) =>
          data.role === 'reviewer' && data.head === request.head && data.executionSettled === true && data.admitted === true &&
          isDeepStrictEqual(data.revisionPublication, observed) && (!restoration || data.checkout === request.checkout &&
            data.state === 'completed' && data.reportObservation?.changed === true && data.reportObservation.candidate === request.head &&
            data.reportObservation.ownerSession === data.session))) {
        hold('The revised head has no fresh independent Review attempt');
      }
    }
    return { observed, delivery, revisionReady, closeoutHead, readinessHold, landRefusal, publicationIssue };
  };
  const result = check();
  if (!result) return;
  const { observed, ...binding } = result;
  const { removed: _removed, ...publication } = observed ?? {};
  if (binding.warning && ctx.hasUI) ctx.ui.notify(binding.warning, 'warning');
  return { ...binding, publication: observed ? publication : undefined, reopening, restoration: activeRestoration(entries, request.task),
    continueEdits: pinned?.entry === latest.id && !!pinned.edits,
    check() {
      const current = check(!!binding.closeout?.readinessOnly);
      const local = decision => decision?.closeout?.state === 'local' ? { ...decision.closeout, issue: undefined } : decision;
      if (!isDeepStrictEqual(local(current), local(result))) hold('Publication changed since dispatch preflight');
    } };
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

export function claimBuild(taskDir, session, run = undefined, workflow = undefined) {
  if (ownsBuild(taskDir, session)) {
    if (run !== undefined && !ownsBuild(taskDir, session, run)) {
      if (!ownsBuild(taskDir, session, workOwner(taskDir))) throw new Error('The native Build lock is bound to another run.');
      Object.assign(owners.get(taskDir), { run, workflow });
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
  owners.set(taskDir, { session, run, workflow, release() { unlinkSync(file); rmdirSync(lock); } });
}

export function releaseSettledSyncBuilds(session, entries) {
  releaseBuilds(session, undefined, (dir, owner) => owner.workflow === 'sync' &&
    !outstandingAttempt(entries.filter(entry => attemptEntry(entry) && entry.data.context === join(owner.run, 'context.md'))));
}

function syncRunSettled(taskDir, run) {
  // Dispatch can reserve an attempt before Pi saves it in the session history.
  try {
    const base = dirname(dirname(dirname(taskDir))), task = basename(taskDir);
    return readdirSync(run, { withFileTypes: true }).every(child => {
      if (!child.isDirectory()) return !child.isSymbolicLink();
      const { data, uncertain } = readAttemptOutcome(join(run, child.name), task, base, true);
      return !uncertain && (!data || data.workflow === 'sync' && data.context === join(run, 'context.md') && data.executionSettled === true);
    });
  } catch { return false; }
}

export function releaseBuilds(session, taskDir, canRelease = (_dir, _owner) => true) {
  for (const [dir, owner] of owners) {
    if (owner.session !== session || taskDir && dir !== taskDir || !canRelease(dir, owner) ||
        owner.workflow === 'sync' && !syncRunSettled(dir, owner.run)) continue;
    owner.release(); owners.delete(dir);
  }
}
