import { isSdkSession, sessionWorkflow } from './authority.mjs';
import { readCandidate, requireRegisteredCheckout } from './target.mjs';
import { completedLand, recoverPublication } from './publication.mjs';

export const attemptEntry = entry => entry.type === 'custom' && entry.customType === 'fight-build-sdk-attempt-v1';
export const sdkTerminalStatus = status => ['completed', 'steered', 'aborted', 'stopped', 'error'].includes(status);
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
  const manager = ctx.sessionManager, workflow = sessionWorkflow(manager);
  if (ctx.mode !== 'tui' || isSdkSession(manager) || workflow?.skill !== 'build' || workflow.mode !== 'default' ||
      workflow.role !== 'qa' || workflow.taskId !== task) throw new Error('build-repair-operator-required');
  const entries = manager.getEntries(), attempts = entries.filter(attemptEntry);
  if (attempts.length && attempts.at(-1).data.executionSettled !== true) throw new Error('stage-execution-unreconciled');
  const entry = attempts.findLast(item => item.data.task === task), previous = entry?.data;
  if (!entry?.id || previous.workflow !== 'build' || previous.executionSettled !== true ||
      previous.parent !== manager.getSessionId() || (workflow.checkout !== null && workflow.checkout !== previous.checkout)) {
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
  if (previous.admitted === false) throw new Error('build-repair-review-retry');
  const candidate = completedLand(previous) && recoverPublication(previous, current) || historyCandidate(previous);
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

// Read-only projection; never claims a run, changes an approval or admits work.
export function settledRepairCounts(ctx, task) {
  const { entries, entry, previous, current } = repairOwner(ctx, task);
  const approval = approvalAfter(entries, task, entry);
  const { head, branch } = historyCandidate(previous);
  const { repairsUsed, repairLimit } = previous;
  if (approvalRequiresReview(previous, current.head) || head !== current.head || !current.branch ||
      (branch ?? approval?.branch ?? current.branch) !== current.branch ||
      (approval?.branch !== undefined && approval.branch !== current.branch) ||
      !Number.isSafeInteger(repairsUsed) || !Number.isSafeInteger(repairLimit) ||
      repairLimit < 1 || repairsUsed < 0 || repairsUsed > repairLimit ||
      (approval && !matchesRepairApproval(approval, previous))) throw new Error('build-repair-history-unverified');
  return { repairsUsed, limit: approval?.limit ?? repairLimit };
}

// Admission guards over Build's existing append-only session evidence. This is
// not a workflow scheduler: Build still inspects reports and chooses every stage.
export function stageHistory(entries, request, parentSession, publication = () => undefined, reopening) {
  const prior = entries.filter(attemptEntry);
  if (prior.at(-1)?.data.executionSettled !== true && prior.length) throw new Error('stage-execution-unreconciled');
  const taskEntries = prior.filter(entry => entry.data.task === request.task);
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
  if (previous && request.repairsUsed !== previous.repairsUsed + (request.repair ? 1 : 0)) {
    throw new Error('stage-repair-accounting-changed');
  }
  // An extended total belongs to the owning Build, not to a fresh or forked coordinator.
  if (request.repairLimit > startingRepairMaximum &&
      (!previous || previous.parent !== parentSession || previous.context !== request.context)) {
    throw new Error('stage-repair-accounting-changed');
  }
  const approval = latest && approvalAfter(entries, request.task, latest);
  if (request.workflow === 'build' && legacyReviewRequired(segment, request.head)) {
    const branch = historyCandidate(previous).branch ?? approval?.branch;
    if (branch !== undefined && branch !== request.branch || request.role !== 'reviewer' || request.repair || request.repairLimit !== previous.repairLimit) {
      throw new Error('stage-repair-accounting-changed: legacy-engineer-review-required');
    }
  }
  // The next stage carries the approved total even when it does not spend a repair.
  if (previous && (previous.repairLimit !== request.repairLimit || approval)) {
    if (!approval || previous.parent !== parentSession || request.workflow !== 'build' || previous.workflow !== 'build' ||
        previous.context !== request.context || !matchesRepairApproval(approval, previous)) throw new Error('stage-repair-accounting-changed');
    const { head, branch } = startingReopening ? { head: reopening.onto, branch: reopening.branch } :
      completedLand(previous) && publication() || historyCandidate(previous);
    const approvedBranch = branch ?? approval.branch;
    const sameBranch = approvedBranch === undefined || approvedBranch === request.branch;
    // An unusable old approval stays on its entry. Review can recover at the unchanged total.
    const reviewFirst = approvalRequiresReview(previous, request.head) &&
      sameBranch && request.role === 'reviewer' && !request.repair && request.repairLimit === previous.repairLimit;
    if (!reviewFirst && (previous.admitted === false || head !== request.head || !sameBranch ||
        approval.limit !== request.repairLimit)) throw new Error('stage-repair-accounting-changed');
  }
  // A fresh coordinator carries the original ledger allowance, including prior
  // process stages. It never assumes a new session means zero consumed repairs.
  if (!previous && request.repair && request.repairsUsed < 1) throw new Error('stage-repair-accounting-invalid');
  if (request.workflow === 'build' && previous &&
      (previous.workflow !== 'build' || previous.parent !== parentSession || previous.context !== request.context)) {
    throw new Error('stage-build-run-changed');
  }
  const pin = same.find(entry => entry.role === request.role);
  if (pin && ['provider', 'model', 'thinking'].some(key => pin[key] !== request[key])) throw new Error('stage-model-pin-changed');
  if (same.some(entry => entry.base !== request.base) || segment.some(entry => entry.checkout !== request.checkout)) throw new Error('stage-target-changed');
}
