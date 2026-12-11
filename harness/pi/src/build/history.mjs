import { execFileSync } from 'node:child_process';
import { isSdkSession, sessionWorkflow } from './authority.mjs';

const attemptEntry = entry => entry.type === 'custom' && entry.customType === 'fight-build-sdk-attempt-v1';
const allowanceType = 'fight-build-repair-allowance-v1';
const startingRepairMaximum = 10;
const approvalAfter = (entries, task, attempt) => entries.findLast(entry => entry.type === 'custom' &&
  entry.customType === allowanceType && entry.data.task === task && entry.data.afterEntry === attempt.id)?.data;
const missingEngineerOutput = attempt => attempt.role === 'engineer' && !attempt.settledCandidate;

function atEngineerInput(attempt) {
  try {
    return execFileSync('git', ['-C', attempt.checkout, 'rev-parse', '--show-toplevel', 'HEAD'], {
      encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'], timeout: 5000, maxBuffer: 1024 * 1024,
    }).trimEnd() === `${attempt.checkout}\n${attempt.head}`;
  } catch { return false; }
}

export function repairAllowance(ctx, task, limit) {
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
  const approvedTotal = approvalAfter(entries, task, entry)?.limit ?? previous.repairLimit;
  if (!Number.isSafeInteger(limit) || limit <= approvedTotal) throw new Error('build-repair-limit-invalid');
  if (missingEngineerOutput(previous) && !atEngineerInput(previous)) throw new Error('build-repair-review-required');
  return { task, afterEntry: entry.id, previousLimit: previous.repairLimit, repairsUsed: previous.repairsUsed, limit };
}

// Admission guards over Build's existing append-only session evidence. This is
// not a workflow scheduler: Build still inspects reports and chooses every stage.
export function stageHistory(entries, request, parentSession) {
  const prior = entries.filter(attemptEntry);
  if (prior.at(-1)?.data.executionSettled !== true && prior.length) throw new Error('stage-execution-unreconciled');
  const taskEntries = prior.filter(entry => entry.data.task === request.task);
  const same = taskEntries.map(entry => entry.data);
  const latest = taskEntries.at(-1), previous = latest?.data;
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
  // The next stage carries the approved total even when it does not spend a repair.
  if (previous && (previous.repairLimit !== request.repairLimit || approval)) {
    const { head, branch } = previous.settledCandidate ?? { head: previous.head };
    if (!approval || previous.parent !== parentSession || request.workflow !== 'build' || previous.workflow !== 'build' ||
        previous.context !== request.context || approval.previousLimit !== previous.repairLimit ||
        approval.repairsUsed !== previous.repairsUsed || !Number.isSafeInteger(approval.limit) ||
        approval.limit <= previous.repairLimit) throw new Error('stage-repair-accounting-changed');
    // Leave a stranded legacy approval on its old entry. Only Review may advance at the unchanged total.
    const reviewFirst = missingEngineerOutput(previous) && head !== request.head &&
      request.role === 'reviewer' && !request.repair && request.repairLimit === previous.repairLimit;
    if (!reviewFirst && (head !== request.head || (branch !== undefined && branch !== request.branch) ||
        approval.limit !== request.repairLimit)) throw new Error('stage-repair-accounting-changed');
  }
  // A fresh coordinator carries the original ledger allowance, including prior
  // process stages. It never assumes a new session means zero consumed repairs.
  if (!previous && request.repair && request.repairsUsed < 1) throw new Error('stage-repair-accounting-invalid');
  const pin = same.find(entry => entry.role === request.role);
  if (pin && ['provider', 'model', 'thinking'].some(key => pin[key] !== request[key])) throw new Error('stage-model-pin-changed');
  if (same.some(entry => entry.checkout !== request.checkout || entry.base !== request.base)) throw new Error('stage-target-changed');
}
