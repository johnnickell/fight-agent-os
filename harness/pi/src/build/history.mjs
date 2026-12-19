import { createHash } from 'node:crypto';
import { lstatSync, readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { isDeepStrictEqual } from 'node:util';
import { isSdkSession } from './authority.mjs';
import { canonical, legacyWorktreeRoot, readCandidate, requireRegisteredCheckout, siblingWorktreeRoot } from './target.mjs';
import { completedLand, recoverableCloseout, recoverPublication, settledLand } from './publication.mjs';

export const attemptEntry = entry => entry.type === 'custom' && entry.customType === 'fight-build-sdk-attempt-v1';
export const scopeType = 'fight-build-task-scope-v1';
export const scopeEntry = entry => entry.type === 'custom' && entry.customType === scopeType;
export const activeScope = (entries, task) => entries.findLast(entry => scopeEntry(entry) && entry.data.task === task)?.data;
export const scopeAnchor = (row, scope) => !!row && row.executionSettled === true && row.task === scope.task &&
  ['parent', 'context', 'checkout', 'branch', 'base'].every(key => row[key] === scope[key]) &&
  ['from', 'head'].every(key => /^[a-f0-9]{40}$/.test(scope[key])) && scope.from !== scope.head;
export const restorationType = 'fight-build-open-pr-restoration-v1';
export const restorationEntry = entry => entry.type === 'custom' && entry.customType === restorationType;
export const restorationSlug = land => `${land.task.toLowerCase()}-pr-${land.publication.head.slice(0, 12)}`;
export function validRestoration(land, data) {
  return completedLand(land) && land.publication && /^[0-9a-f]{40}$/.test(land.publication.head) &&
    land.task === data.task && land.context === data.context && land.checkout !== data.checkout &&
    [legacyWorktreeRoot(land.base), siblingWorktreeRoot(land.base)].some(root => data.checkout === join(root, restorationSlug(land)));
}

// A later retained Land ends active restoration, not the checkout transition in history.
export function restorationTransition(entries, task, reopening) {
  const index = entries.findLastIndex(entry => restorationEntry(entry) && entry.data.task === task);
  if (index !== -1 && (!reopening || entries.findIndex(entry => entry.id === reopening.afterEntry) < index)) {
    return entries[index].data;
  }
}

export function activeRestoration(entries, task) {
  const entry = entries.findLast(entry => entry.data?.task === task &&
    (restorationEntry(entry) || attemptEntry(entry) && completedLand(entry.data)));
  return entry && restorationEntry(entry) ? entry.data : undefined;
}
export const outstandingAttempt = entries => [...new Map(entries.filter(attemptEntry)
  .map(({ data }) => [data.attempt, data])).values()].find(row => row.executionSettled !== true);
export const sdkTerminalStatus = status => ['completed', 'steered', 'aborted', 'stopped', 'error'].includes(status);
export const matchesDispatch = (dispatch, outcome) => dispatch?.executionSettled === false && dispatch.attempt === outcome.attempt &&
  Object.keys(dispatch).every(key => key === 'executionSettled' || isDeepStrictEqual(dispatch[key], outcome[key]));
const printable = value => typeof value === 'string' && value.length > 0 && !/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]/u.test(value);
export const dispatchIdentity = row => !!row &&
  ['workflow', 'context', 'route', 'parent', 'task', 'attempt', 'role', 'checkout', 'base', 'branch', 'head',
    'provider', 'model', 'thinking', 'requestDigest'].every(key => printable(row[key])) &&
  row.route === 'upstream-sdk-stage' && /^[0-9a-f]{40}$/.test(row.head) && /^[0-9a-f]{64}$/.test(row.requestDigest) &&
  typeof row.repair === 'boolean' && Number.isSafeInteger(row.repairsUsed) && Number.isSafeInteger(row.repairLimit);

export const boundSettlement = row => dispatchIdentity(row) && row.executionSettled === true && row.admitted === true &&
  row.acceptance === false && /^[\da-f]{8}(?:-[\da-f]{4}){3}-[\da-f]{12}$/i.test(row.session) && row.session !== row.parent &&
  ['provider', 'model', 'thinking'].every(key => row.effective?.[key] === row[key]) &&
  row.reason !== 'stage-final-identity-mismatch' && !row.publicationAdmissionError;

export const priorReportReadError = 'Cannot read the prior canonical report; recover the original bytes before replacing it';
export const priorReportChangedError = 'Prior canonical report disagrees with original Build evidence; reconcile it before replacement';
export const dirtyPrerequisiteCheckout = 'stage-hosted-prerequisite-needs-clean-checkout';
export function admissionPrerequisite(row) {
  if (row?.workflow !== 'build') return;
  if (row.reason === 'stage-fight-extensions-unavailable') return 'extensions';
  if (row.reason === 'stage-task-scope-changed') return 'scope';
  if (row.reason === 'stage-report-retention-unverified') return 'retention';
  if (row.reason === 'stage-prior-report-unverified') {
    // Older receipts used one reason and field for canonical reads and retention writes.
    if (row.reportRetentionError && ![priorReportReadError, priorReportChangedError].includes(row.reportRetentionError)) return 'retention';
    return 'report';
  }
}
export const reconcileStage = (row, detail = '') => new Error(`${detail ? `${detail}. ` : ''}Reconcile the ${row.role} SDK attempt at ${row.attempt} with its owning Pi session ${row.parent}. Verify whether it started and settle its effects before any replacement.`);

const buildAttempts = (entries, task) => entries.filter(entry => attemptEntry(entry) && entry.data.task === task && entry.data.workflow === 'build');

function retainedBeforeBinding(row) {
  const copy = row.priorReport, observation = row.reportObservation;
  const report = row.role === 'qa' ? join(row.base, '.runs/qa', row.task, 'qa.md') :
    row.role === 'reviewer' ? join(row.base, '.runs/reviews', row.task, 'review.md') : undefined;
  return !!report && /^TASK-\d{5}$/.test(row.task) && copy.path === join(row.attempt, 'prior-report.md') && copy.canonical === report &&
    /^[a-f0-9]{64}$/.test(copy.digest) && observation?.path === report && observation.digest === copy.digest &&
    observation.changed === false && observation.ownerSession === null && observation.candidate === row.head;
}

function evidenceBytes(file) {
  const stat = lstatSync(file);
  if (!stat.isFile() || stat.size < 1 || stat.size > 128 * 1024 || !canonical(file)) throw Error('Invalid SDK evidence file');
  return readFileSync(file);
}

export function checkOutcomeReceipt(row) {
  let receipt;
  try { receipt = JSON.parse(evidenceBytes(join(row.attempt, 'sdk-outcome.json'))); }
  catch { throw Error('The original SDK outcome is missing or unreadable'); }
  if (!isDeepStrictEqual(receipt, row)) throw Error('The original SDK outcome disagrees with Pi history');
}

function reportReceipt(row) {
  const run = dirname(row.context);
  if (dirname(row.attempt) !== run || dirname(run) !== join(row.base, '.runs/build', row.task)) throw reconcileStage(row);
  try { checkOutcomeReceipt(row); } catch (error) { throw reconcileStage(row, error.message); }
}

function verifyReportBytes(row, file) {
  try {
    if (createHash('sha256').update(evidenceBytes(file)).digest('hex') !== row.priorReport.digest) throw reconcileStage(row);
  } catch { throw reconcileStage(row); }
}

function verifyReportSuccessor(refusal, row) {
  const observation = row.reportObservation;
  try {
    reportReceipt(row);
    if (observation?.path !== refusal.priorReport.canonical || observation.ownerSession !== row.session ||
        observation.candidate !== row.head || !/^[a-f0-9]{64}$/.test(observation.digest) ||
        observation.changed !== (observation.digest !== refusal.priorReport.digest)) throw reconcileStage(row);
  } catch { throw reconcileStage(refusal); }
}

function noStart(row, prior, previous) {
  const prerequisite = admissionPrerequisite(row);
  const checkout = row?.workflow === 'build' && row.reason === dirtyPrerequisiteCheckout;
  const publication = row?.workflow === 'build' && row.reason === 'stage-publication-changed';
  if (!prerequisite && !checkout && !publication) return;
  const dispatched = printable(row.id) && row.state === 'error' && row.upstreamStatus === 'error' && prior === 1 &&
    matchesDispatch(previous, row);
  const preflight = ['report', 'retention'].includes(prerequisite) && row.id === null && row.state === 'not-started' &&
    row.upstreamStatus === null && prior === 0;
  if (!(dispatched || preflight)) throw reconcileStage(row, 'The refusal does not match its dispatch');
  if (row.route !== 'upstream-sdk-stage' || row.executionSettled !== true || row.admitted !== false ||
      row.acceptance !== false || row.session !== null || row.effective !== null || row.publication || row.publicationError ||
      row.settledCandidate || row.landHead || row.retiredHead || row.landReadiness || row.localLand || row.outputHead ||
      row.priorReport && !(dispatched && prerequisite === 'extensions' && dispatchIdentity(row) && retainedBeforeBinding(row)) ||
      row.reportObservation?.changed || (publication ? !printable(row.publicationAdmissionError) : row.publicationAdmissionError) ||
      (prerequisite === 'scope' ? !row.scopeAdmissionError : row.scopeAdmissionError) ||
      (checkout || publication) && (!dispatchIdentity(row) || row.priorReportError || row.reportRetentionError ||
        row.repair && (!publication || row.role !== 'engineer' || row.repairsUsed < 1 || row.repairsUsed > row.repairLimit))) {
    if (dispatchIdentity(row)) reportReceipt(row);
    throw reconcileStage(row, 'Cannot verify that the attempt settled without starting');
  }
  return row;
}

export function admissionRefusal(attempts, index = attempts.length - 1) {
  const row = attempts[index]?.data;
  return noStart(row, attempts.slice(0, index).filter(({ data }) => data.attempt === row?.attempt).length,
    attempts[index - 1]?.data);
}

export function refusedStage(entries, task) {
  return admissionRefusal(buildAttempts(entries, task));
}

// A reserved repair and a same-head Work prerequisite are different assignments.
const admissionAssignment = row => row.repair ? 'repair' : row.role;

// Project outstanding admission prerequisites from the existing attempt history. An unrelated
// attempt cannot resolve them; its owner must bind and settle on that subject before its hold ends.
const workPublicationRefusal = row => row?.role === 'engineer' && !row.repair && row.reason === 'stage-publication-changed';

function admissionFacts(entries, task, replacement) {
  const segment = replacement ? entries.slice(entries.findIndex(entry => entry.id === replacement.afterEntry) + 1) : entries;
  const holds = new Map(), seen = new Map(), retained = new Map(), noStarts = new Set(), heldAtDispatch = new Map();
  let previous, checkoutRefusal, publicationRefusal;
  for (const { data: row } of buildAttempts(segment, task)) {
    const assignment = admissionAssignment(row), held = holds.get(assignment);
    if (held) heldAtDispatch.set(row, held);
    const count = seen.get(row.attempt) ?? 0;
    if (row.executionSettled === true) {
      const refusal = noStart(row, count, previous);
      if (refusal) noStarts.add(row);
      if (workPublicationRefusal(refusal)) publicationRefusal = refusal;
      if (refusal?.reason === dirtyPrerequisiteCheckout) {
        // A reopened draft can bind same-head Work before it has a Land delivery binding.
        const replacementDraft = replacement?.onto && row.head !== replacement.onto &&
          ['checkout', 'context', 'branch'].every(key => row[key] === replacement[key]) &&
          row.replacementPublication?.head === row.head && printable(row.replacementPublication.pr);
        // No worker bound, so this does not supersede any original refusal.
        if (!(checkoutRefusal || row.role === 'engineer' && (holds.size || row.deliveryPublication || replacementDraft))) {
          throw reconcileStage(row);
        }
        reportReceipt(row);
        checkoutRefusal = row;
      } else if (refusal && (admissionPrerequisite(refusal) || refusal.repair || workPublicationRefusal(refusal))) {
        if (held && !sameRefusalAssignment(held, row)) throw reconcileStage(held);
        reportReceipt(row);
        const oldReport = retained.get(assignment);
        if (row.priorReport) {
          verifyReportBytes(row, row.priorReport.path);
          if (oldReport && oldReport.priorReport.digest !== row.priorReport.digest) throw reconcileStage(row);
          retained.set(assignment, row);
        }
        holds.set(assignment, row);
      } else if (!refusal && holds.size) {
        if (count !== 1 || !matchesDispatch(previous, row) || !boundSettlement(row) ||
            !sdkTerminalStatus(row.state) || !sdkTerminalStatus(row.upstreamStatus) ||
            held && !sameRefusalAssignment(held, row)) throw reconcileStage(row);
        if (held) reportReceipt(row);
        // A bound Work error can leave hosted effects without completing the prerequisite.
        const unfinishedWork = assignment === 'engineer' && publicationRefusal &&
          (row.state !== 'completed' || row.upstreamStatus !== 'completed' || row.reason || !row.settledCandidate);
        if (held && !unfinishedWork) {
          if (assignment === 'engineer') publicationRefusal = undefined;
          if (retained.has(assignment)) {
            verifyReportSuccessor(retained.get(assignment), row);
            retained.delete(assignment);
          }
          holds.delete(assignment);
          const prerequisite = held.repair && holds.get('engineer');
          // Keep the other assignment on the unchanged head; a proven new commit makes that subject obsolete.
          if (prerequisite && row.state === 'completed' && row.upstreamStatus === 'completed' && !row.reason &&
              row.settledCandidate?.branch === row.branch && /^[a-f0-9]{40}$/.test(row.settledCandidate.head) &&
              row.settledCandidate.head !== row.head) {
            holds.delete('engineer');
            publicationRefusal = undefined;
          }
        }
      }
      if ([...holds.values()].some(hold => !sameCandidate(hold, historyCandidate(row), row))) throw reconcileStage(row);
      if (!holds.size && checkoutRefusal && matchesDispatch(previous, row) && boundSettlement(row)) checkoutRefusal = undefined;
    }
    previous = row;
    seen.set(row.attempt, count + 1);
  }
  return { holds, checkoutRefusal, publicationRefusal, noStarts, heldAtDispatch, retained };
}

export function buildAdmissions(entries, task, reopening) {
  const facts = admissionFacts(entries, task, restorationTransition(entries, task, reopening) ?? reopening);
  // Only unresolved backups constrain the current bytes; historic replay verifies the private copy instead.
  for (const row of facts.retained.values()) verifyReportBytes(row, row.priorReport.canonical);
  return facts;
}

const sameCandidate = (hold, candidate, subject) => hold.head === candidate.head && hold.branch === candidate.branch &&
  ['parent', 'task', 'checkout', 'context', 'base', 'repairLimit', 'repairsUsed'].every(key => hold[key] === subject[key]);
const sameRefusalSubject = (hold, row) => sameCandidate(hold, row, row) && admissionAssignment(hold) === admissionAssignment(row) &&
  ['provider', 'model', 'thinking'].every(key => hold[key] === row[key]);
const sameRefusalAssignment = (hold, row) => sameRefusalSubject(hold, row) && (!hold.repair || hold.requestDigest === row.requestDigest);

const allowanceType = 'fight-build-repair-allowance-v1';
export const approvalAfter = (entries, task, attempt) => entries.findLast(entry => entry.type === 'custom' &&
  entry.customType === allowanceType && entry.data.task === task && entry.data.afterEntry === attempt.id)?.data;
const missingEngineerOutput = attempt => attempt?.role === 'engineer' && !attempt.settledCandidate;
export const legacyReviewRequired = (attempts, head) => {
  const index = attempts.findLastIndex(attempt => attempt.role !== 'reviewer' || attempt.admitted !== false);
  const previous = attempts[index];
  return previous?.workflow === 'build' && missingEngineerOutput(previous) &&
    (previous.head !== head || attempts.slice(index + 1).some(attempt => attempt.head !== previous.head));
};
export const historyCandidate = attempt => attempt.settledCandidate ?? { head: attempt.head, branch: attempt.branch };
export const matchesRepairApproval = (approval, previous) => approval.previousLimit === previous.repairLimit &&
  approval.repairsUsed === previous.repairsUsed && Number.isSafeInteger(approval.limit) && approval.limit > previous.repairLimit;
// Publication verification is a separate effect; a settled publication error does not change recorded spend.
export const recordedRepairCount = (row, approval) => row?.executionSettled === true &&
  [row.repairsUsed, row.repairLimit].every(Number.isSafeInteger) && row.repairsUsed >= 0 &&
  row.repairLimit >= 1 && row.repairsUsed <= row.repairLimit && (!approval || matchesRepairApproval(approval, row))
  ? { used: row.repairsUsed, limit: approval?.limit ?? row.repairLimit } : null;
export const approvalRequiresReview = (previous, head) => previous.admitted === false ||
  (missingEngineerOutput(previous) && previous.head !== head);

function repairOwner(ctx, task) {
  const manager = ctx.sessionManager;
  if (isSdkSession(manager)) throw new Error('stage-sdk-worker-cannot-dispatch');
  const entries = manager.getEntries(), attempts = entries.filter(entry => attemptEntry(entry) &&
    entry.data.task === task && entry.data.workflow === 'build');
  if (outstandingAttempt(attempts)) throw new Error('stage-execution-unreconciled');
  const entry = attempts.at(-1), previous = entry?.data;
  if (!entry?.id || previous.parent !== manager.getSessionId()) {
    throw new Error('build-repair-history-required');
  }
  let current;
  try {
    requireRegisteredCheckout(ctx.cwd, previous);
    current = readCandidate(previous.checkout);
  } catch { throw new Error('build-repair-checkout-required'); }
  return { entries, entry, previous, current };
}

export function repairAllowance(ctx, task, limit) {
  const { entries, entry, previous, current } = repairOwner(ctx, task);
  const reopening = entries.findLast(entry => entry.type === 'custom' && entry.customType === 'fight-build-reopening-v1' && entry.data.task === task)?.data;
  if (buildAdmissions(entries, task, reopening).holds.size) throw new Error('build-repair-admission-held');
  if (previous.admitted === false) throw new Error('build-repair-review-retry');
  const candidate = settledLand(previous) && recoverPublication(previous, current) || historyCandidate(previous);
  const approval = approvalAfter(entries, task, entry);
  const branch = candidate.branch ?? approval?.branch;
  if (!current.branch || (branch !== undefined && branch !== current.branch)) throw new Error('build-repair-candidate-changed');
  if (candidate.head !== current.head) {
    if (missingEngineerOutput(previous) || !approval) throw new Error('build-repair-review-required');
    throw new Error('build-repair-candidate-changed');
  }
  if (!Number.isSafeInteger(limit) || limit <= (approval?.limit ?? previous.repairLimit)) throw new Error('build-repair-limit-invalid');
  return { task, afterEntry: entry.id, previousLimit: previous.repairLimit, repairsUsed: previous.repairsUsed, limit, branch: current.branch };
}

// Admission guards over Build's existing append-only session evidence. This is
// not a workflow scheduler: Build still inspects reports and chooses every stage.
export function stageHistory(entries, request, parentSession, publication = () => undefined, reopening, admissions) {
  const taskEntries = entries.filter(entry => attemptEntry(entry) && entry.data.task === request.task &&
    entry.data.workflow === request.workflow && (request.workflow !== 'sync' || entry.data.context === request.context));
  const pending = outstandingAttempt(entries.filter(entry => attemptEntry(entry) &&
    (entry.data.task === request.task || entry.data.checkout === request.checkout)));
  if (pending) throw new Error(`stage-execution-unreconciled: ${reconcileStage(pending).message}`);
  const same = taskEntries.map(entry => entry.data);
  const latest = taskEntries.at(-1), previous = latest?.data;
  const restoration = request.workflow === 'build' ? restorationTransition(entries, request.task, reopening) : undefined;
  const replacement = restoration ?? reopening;
  const anchor = replacement && taskEntries.findIndex(entry => entry.id === replacement.afterEntry);
  const segment = replacement ? same.slice(anchor + 1) : same;
  if (restoration) {
    const land = same[anchor];
    if (!validRestoration(land, restoration) || request.context !== restoration.context ||
        request.checkout !== restoration.checkout || request.branch !== land.branch || segment.some(row =>
          row.branch !== land.branch || completedLand(row) &&
          ['pr', 'baseBranch', 'branch'].some(key => row.publication?.[key] !== land.publication[key]))) {
      throw new Error('stage-target-changed');
    }
  }
  const startingReopening = !restoration && reopening && latest?.id === reopening.afterEntry;
  // Keep the original intake across stage retries in this Sync run.
  const intake = same.find(entry => entry.workflow === 'sync' && entry.context === request.context);
  if (request.workflow === 'sync' && intake &&
      ['pr', 'baseBranch', 'baseHead', 'publishedHead'].some(key => intake.sync?.[key] !== request.sync?.[key])) {
    throw new Error('sync-pr-subject-changed');
  }
  if (!Number.isSafeInteger(request.repairLimit) || request.repairLimit < 1 ||
      !Number.isSafeInteger(request.repairsUsed) || request.repairsUsed < 0 || request.repairsUsed > request.repairLimit ||
      typeof request.repair !== 'boolean' || request.repair && request.role !== 'engineer') throw new Error('stage-repair-accounting-invalid');
  if (request.workflow === 'sync' && request.repair) throw new Error('stage-repair-accounting-invalid: Sync never spends a repair');
  // Sync verifies the Build allowance independently of its own attempt history.
  if (request.workflow !== 'sync' && !previous && (request.repair || request.repairsUsed !== 0)) {
    throw new Error('stage-repair-accounting-invalid: no prior repair record');
  }
  const scope = request.workflow === 'build' && !reopening && !restoration && activeScope(entries, request.task);
  const adopting = scope && latest?.id === scope.afterEntry;
  if (adopting && (!scopeAnchor(previous, scope) || request.head !== scope.head || request.branch !== scope.branch ||
      parentSession !== scope.parent || !['engineer', 'reviewer'].includes(request.role))) {
    throw new Error('Use fresh independent Review of the adopted TASK revision, or Engineer for remaining implementation.');
  }
  if (scope && !adopting && ['qa', 'land'].includes(request.role) &&
      !segment.slice(taskEntries.findIndex(entry => entry.id === scope.afterEntry) + 1).some(row =>
        row.role === 'reviewer' && row.head === request.head && row.branch === request.branch &&
        row.admitted === true && row.executionSettled === true && row.state === 'completed') &&
      !segment.some(completedLand) && !(segment.some(recoverableCloseout) && publication()?.localHead)) {
    throw new Error('The revised TASK needs fresh independent Review of this candidate');
  }
  const holds = request.workflow === 'build' ? (admissions ?? admissionFacts(entries, request.task, replacement)).holds : new Map();
  const refusal = holds.get(admissionAssignment(request));
  const hold = row => new Error(`Use a fresh ${row.role} attempt for the original Build candidate ${row.head} and unchanged repair accounting after Pi verifies its prerequisite.`);
  const subject = { ...request, parent: parentSession };
  for (const row of holds.values()) {
    const separatePrerequisite = refusal?.repair && row.role === 'engineer' && !row.repair;
    if (!sameCandidate(row, request, subject) || row.attempt === request.attempt ||
        request.repair && row !== refusal && !separatePrerequisite) throw hold(row);
  }
  if (refusal && !sameRefusalSubject(refusal, subject)) throw hold(refusal);
  if (previous && request.repairsUsed !== previous.repairsUsed + (request.repair && !refusal ? 1 : 0)) {
    throw new Error('stage-repair-accounting-changed');
  }
  const approval = latest && approvalAfter(entries, request.task, latest);
  if (!adopting && !refusal && request.workflow === 'build' && legacyReviewRequired(segment, request.head)) {
    const branch = historyCandidate(previous).branch ?? approval?.branch;
    if (branch !== undefined && branch !== request.branch || request.role !== 'reviewer' || request.repair || request.repairLimit !== previous.repairLimit) {
      throw new Error('stage-repair-accounting-changed: legacy-engineer-review-required');
    }
  }
  // The next stage carries the approved total even when it does not spend a repair.
  if (!refusal && previous && (previous.repairLimit !== request.repairLimit || approval)) {
    if (!approval || previous.parent !== parentSession || request.workflow !== 'build' || previous.workflow !== 'build' ||
        previous.context !== request.context || !matchesRepairApproval(approval, previous)) throw new Error('stage-repair-accounting-changed');
    const { head, branch } = adopting ? scope : startingReopening ? { head: reopening.onto, branch: reopening.branch } :
      (completedLand(previous) || recoverableCloseout(previous) || previous.closeoutFrom) && publication() || historyCandidate(previous);
    const approvedBranch = branch ?? approval.branch;
    const sameBranch = approvedBranch === undefined || approvedBranch === request.branch;
    // An unusable old approval stays on its entry. Review can recover at the unchanged total.
    const reviewFirst = approvalRequiresReview(previous, request.head) &&
      sameBranch && request.role === 'reviewer' && !request.repair && request.repairLimit === previous.repairLimit;
    if ((!reviewFirst || adopting) && ((!adopting && previous.admitted === false) || head !== request.head || !sameBranch ||
        approval.limit !== request.repairLimit)) throw new Error('stage-repair-accounting-changed');
  }
  if (request.workflow === 'build' && previous &&
      (previous.workflow !== 'build' || previous.parent !== parentSession || previous.context !== request.context)) {
    throw new Error('stage-build-run-changed');
  }
  const pin = same.find(entry => entry.role === request.role);
  if (pin && ['provider', 'model', 'thinking'].some(key => pin[key] !== request[key])) throw new Error('stage-model-pin-changed');
  if (same.some(entry => entry.base !== request.base) || segment.some(entry => entry.checkout !== request.checkout)) throw new Error('stage-target-changed');
  return refusal || undefined;
}
