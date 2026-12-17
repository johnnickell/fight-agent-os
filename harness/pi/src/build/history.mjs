import { isDeepStrictEqual } from 'node:util';
import { isSdkSession } from './authority.mjs';
import { readCandidate, requireRegisteredCheckout } from './target.mjs';
import { recoverPublication, settledLand } from './publication.mjs';

export const attemptEntry = entry => entry.type === 'custom' && entry.customType === 'fight-build-sdk-attempt-v1';
export const outstandingAttempt = entries => [...new Map(entries.filter(attemptEntry)
  .map(({ data }) => [data.attempt, data])).values()].find(row => row.executionSettled !== true);
export const sdkTerminalStatus = status => ['completed', 'steered', 'aborted', 'stopped', 'error'].includes(status);
export const matchesDispatch = (dispatch, outcome) => dispatch?.executionSettled === false && dispatch.attempt === outcome.attempt &&
  Object.keys(dispatch).every(key => key === 'executionSettled' || isDeepStrictEqual(dispatch[key], outcome[key]));
export const priorReportReadError = 'Cannot read the prior canonical report; recover the original bytes before replacing it';
export const priorReportChangedError = 'Prior canonical report disagrees with original Build evidence; reconcile it before replacement';
export const dirtyPrerequisiteCheckout = 'stage-hosted-prerequisite-needs-clean-checkout';
export function admissionPrerequisite(row) {
  if (row?.workflow !== 'build') return;
  if (row.reason === 'stage-fight-extensions-unavailable') return 'extensions';
  if (row.reason === 'stage-report-retention-unverified') return 'retention';
  if (row.reason === 'stage-prior-report-unverified') {
    // Older receipts used one reason and field for canonical reads and retention writes.
    if (row.reportRetentionError && ![priorReportReadError, priorReportChangedError].includes(row.reportRetentionError)) return 'retention';
    return 'report';
  }
}
export const reconcileStage = row => new Error(`Reconcile the ${row.role} SDK attempt at ${row.attempt} with its owning Pi session ${row.parent}. Verify whether it started and settle its effects before any replacement.`);

const buildAttempts = (entries, task) => entries.filter(entry => attemptEntry(entry) && entry.data.task === task && entry.data.workflow === 'build');

function noStart(row, prior, previous) {
  const prerequisite = admissionPrerequisite(row);
  const checkout = row?.workflow === 'build' && row.reason === dirtyPrerequisiteCheckout;
  if (!prerequisite && !checkout) return;
  const dispatched = row.id && row.state === 'error' && row.upstreamStatus === 'error' && prior === 1 &&
    matchesDispatch(previous, row);
  const preflight = prerequisite && prerequisite !== 'extensions' && row.id === null && row.state === 'not-started' &&
    row.upstreamStatus === null && prior === 0;
  if (row.route !== 'upstream-sdk-stage' || !(dispatched || preflight) || row.executionSettled !== true || row.admitted !== false ||
      row.acceptance !== false || row.session !== null || row.effective !== null || row.publication || row.publicationError ||
      row.publicationAdmissionError || row.settledCandidate || row.landHead || row.retiredHead || row.landReadiness ||
      row.reportObservation?.changed || checkout && (row.repair !== false || !/^[a-f0-9]{64}$/.test(row.requestDigest) ||
        row.outputHead || row.priorReport || row.priorReportError || row.reportRetentionError)) throw reconcileStage(row);
  return row;
}

export function refusedStage(entries, task) {
  const rows = buildAttempts(entries, task).map(entry => entry.data);
  const row = rows.pop();
  return noStart(row, rows.filter(other => other.attempt === row?.attempt).length, rows.at(-1));
}

// Project outstanding admission prerequisites from the existing attempt history. An unrelated
// attempt cannot resolve them; the role must bind and settle on that subject before its hold ends.
export function admissionRefusals(entries, task, reopening, verifyCheckoutRefusal = () => {}) {
  const segment = reopening ? entries.slice(entries.findIndex(entry => entry.id === reopening.afterEntry) + 1) : entries;
  const holds = new Map(), seen = new Map();
  let previous, checkoutRefusal;
  for (const { data: row } of buildAttempts(segment, task)) {
    const count = seen.get(row.attempt) ?? 0;
    if (row.executionSettled === true) {
      const refusal = noStart(row, count, previous), held = holds.get(row.role);
      if (refusal?.reason === dirtyPrerequisiteCheckout) {
        // No worker bound, so this does not supersede any role’s original refusal.
        if (!holds.size || !(checkoutRefusal || row.role === 'engineer' && [...holds.keys()].some(role => role !== row.role))) {
          throw reconcileStage(row);
        }
        checkoutRefusal = row;
      } else if (refusal) {
        if (held && !sameRefusalSubject(held, row)) throw reconcileStage(held);
        holds.set(row.role, row);
      } else if (holds.size) {
        const matched = matchesDispatch(previous, row);
        const bound = matched && row.admitted === true && row.acceptance === false && row.session && row.session !== row.parent &&
          row.reason !== 'stage-final-identity-mismatch' && sdkTerminalStatus(row.state) && sdkTerminalStatus(row.upstreamStatus) &&
          ['provider', 'model', 'thinking'].every(key => row.effective?.[key] === row[key]);
        if (bound && held && sameRefusalSubject(held, row)) holds.delete(row.role);
        else if (!(bound && !held || matched && unadmittedPublication(row))) throw reconcileStage(row);
      }
      if ([...holds.values()].some(hold => !sameCandidate(hold, historyCandidate(row), row))) throw reconcileStage(row);
      if (!holds.size) checkoutRefusal = undefined;
    }
    previous = row;
    seen.set(row.attempt, count + 1);
  }
  if (checkoutRefusal) verifyCheckoutRefusal(checkoutRefusal);
  return holds;
}

// Publication admission has its own retry and custody rules; it never clears an admission prerequisite.
export const unadmittedPublication = row => row.executionSettled === true && row.admitted === false &&
  row.session === null && row.effective === null && row.state === 'error' && row.reason === 'stage-publication-changed' &&
  row.acceptance === false && row.publicationAdmissionError && !row.publicationError && !row.settledCandidate && row.repair === false;

const sameCandidate = (hold, candidate, subject) => hold.head === candidate.head && hold.branch === candidate.branch &&
  ['parent', 'task', 'checkout', 'context', 'base', 'repairLimit', 'repairsUsed'].every(key => hold[key] === subject[key]);
const sameRefusalSubject = (hold, row) => sameCandidate(hold, row, row) && hold.repair === row.repair &&
  ['provider', 'model', 'thinking'].every(key => hold[key] === row[key]);

const allowanceType = 'fight-build-repair-allowance-v1';
export const startingRepairMaximum = 10;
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
  if (admissionRefusals(entries, task, reopening).size) throw new Error('build-repair-admission-held');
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
export function stageHistory(entries, request, parentSession, publication = () => undefined, reopening,
  deliveryState = () => undefined, verifyRefusals = () => {}) {
  const taskEntries = entries.filter(entry => attemptEntry(entry) && entry.data.task === request.task &&
    entry.data.workflow === request.workflow && (request.workflow !== 'sync' || entry.data.context === request.context));
  const pending = outstandingAttempt(entries.filter(entry => attemptEntry(entry) &&
    (entry.data.task === request.task || entry.data.checkout === request.checkout)));
  if (pending) throw new Error(`stage-execution-unreconciled: ${reconcileStage(pending).message}`);
  const same = taskEntries.map(entry => entry.data);
  const latest = taskEntries.at(-1), previous = latest?.data;
  const segment = reopening ? same.slice(taskEntries.findIndex(entry => entry.id === reopening.afterEntry) + 1) : same;
  const startingReopening = reopening && latest?.id === reopening.afterEntry;
  // Keep the original intake across stage retries in this Sync run.
  const intake = same.find(entry => entry.workflow === 'sync' && entry.context === request.context);
  if (request.workflow === 'sync' && intake &&
      ['pr', 'baseBranch', 'baseHead', 'publishedHead'].some(key => intake.sync?.[key] !== request.sync?.[key])) {
    throw new Error('sync-pr-subject-changed');
  }
  if (!Number.isSafeInteger(request.repairLimit) || request.repairLimit < 1 ||
      !Number.isSafeInteger(request.repairsUsed) || request.repairsUsed < 0 || request.repairsUsed > request.repairLimit ||
      typeof request.repair !== 'boolean' || request.repair && request.role !== 'engineer') throw new Error('stage-repair-accounting-invalid');
  if (!previous && (request.repair || request.repairsUsed !== 0)) throw new Error('stage-repair-accounting-invalid: no prior repair record');
  let checkoutRefusal;
  const holds = request.workflow === 'build' ? admissionRefusals(entries, request.task, reopening, row => { checkoutRefusal = row; }) : new Map();
  const refusal = holds.get(request.role), land = previous?.deliveryPublication && deliveryState()?.landRefusal;
  const hold = row => new Error(`Use only a fresh ${row.role} attempt for the original Build candidate ${row.head} and unchanged repair accounting, after Pi verifies the prerequisite.`);
  const subject = { ...request, parent: parentSession };
  for (const row of holds.values()) {
    if (!sameCandidate(row, request, subject) || row.attempt === request.attempt || request.repair && row !== refusal) throw hold(row);
  }
  if (refusal && !sameRefusalSubject(refusal, subject)) throw hold(refusal);
  // A Land refusal on a captured draft still holds publication and source work; it does not hold assessment.
  if (land?.deliveryPublication && request.role === 'engineer') throw hold(land);
  verifyRefusals(holds, checkoutRefusal);
  if (previous && request.repairsUsed !== previous.repairsUsed + (request.repair && !refusal ? 1 : 0)) {
    throw new Error('stage-repair-accounting-changed');
  }
  // An extended total belongs to the owning Build, not to a fresh or forked coordinator.
  if (request.repairLimit > startingRepairMaximum &&
      (!previous || previous.parent !== parentSession || previous.context !== request.context)) {
    throw new Error('stage-repair-accounting-changed');
  }
  const approval = latest && approvalAfter(entries, request.task, latest);
  if (!refusal && request.workflow === 'build' && legacyReviewRequired(segment, request.head)) {
    const branch = historyCandidate(previous).branch ?? approval?.branch;
    if (branch !== undefined && branch !== request.branch || request.role !== 'reviewer' || request.repair || request.repairLimit !== previous.repairLimit) {
      throw new Error('stage-repair-accounting-changed: legacy-engineer-review-required');
    }
  }
  // The next stage carries the approved total even when it does not spend a repair.
  if (!refusal && previous && (previous.repairLimit !== request.repairLimit || approval)) {
    if (!approval || previous.parent !== parentSession || request.workflow !== 'build' || previous.workflow !== 'build' ||
        previous.context !== request.context || !matchesRepairApproval(approval, previous)) throw new Error('stage-repair-accounting-changed');
    const { head, branch } = startingReopening ? { head: reopening.onto, branch: reopening.branch } :
      settledLand(previous) && publication() || historyCandidate(previous);
    const approvedBranch = branch ?? approval.branch;
    const sameBranch = approvedBranch === undefined || approvedBranch === request.branch;
    // An unusable old approval stays on its entry. Review can recover at the unchanged total.
    const reviewFirst = approvalRequiresReview(previous, request.head) &&
      sameBranch && request.role === 'reviewer' && !request.repair && request.repairLimit === previous.repairLimit;
    if (!reviewFirst && (previous.admitted === false || head !== request.head || !sameBranch ||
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
