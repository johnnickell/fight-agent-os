import { dirname } from 'node:path';
import type { ExtensionAPI, ExtensionContext } from '@earendil-works/pi-coding-agent';
import { allowanceType, attemptEntry, repairAllowance } from './history.mjs';
import { buildTaskDir, claimBuild } from './repair-owner.mjs';

export function saveRepairAllowance(pi: ExtensionAPI, ctx: ExtensionContext, task: string, total: number) {
  const approval = repairAllowance(ctx, task, total);
  const last = ctx.sessionManager.getEntries().find(entry => entry.id === approval.afterEntry && attemptEntry(entry));
  const context = last?.type === 'custom' && (last.data as { context?: string }).context;
  if (!context) throw new Error('build-repair-history-required');
  claimBuild(buildTaskDir(ctx.cwd, task), ctx.sessionManager.getSessionId(), dirname(context));
  pi.appendEntry(allowanceType, approval);
  ctx.ui.setStatus('fight-build-resume', `${task}: ${approval.repairsUsed} used, ${approval.limit} approved, ${approval.limit - approval.repairsUsed} available`);
  ctx.ui.notify(`${task}: ${approval.repairsUsed} repairs used. Approved total ${approval.limit}; ${approval.limit - approval.repairsUsed} available. No repair started.`, 'info');
}

export function repairApprovalError(error: unknown, task?: string) {
  const message = error instanceof Error ? error.message : 'Repair allowance unavailable';
  switch (message) {
    case 'build-repair-limit-invalid': return 'No new approval recorded. Give a larger positive whole-number total that Pi can store exactly.';
    case 'build-repair-checkout-required': return 'No new approval recorded. Verify the original registered Build checkout and repository before retrying.';
    case 'build-repair-candidate-changed': return 'No new approval recorded. The checkout must be on the Build’s recorded branch and commit before increasing this total.';
    case 'build-repair-admission-held': return `No new approval recorded. Use /skill:build ${task} to check the refused stage's prerequisite. A different stage or a higher limit does not resolve the refusal.`;
    case 'build-repair-review-required':
    case 'build-repair-review-retry':
      return `No new approval recorded. ${message.endsWith('retry') ? 'Retry' : 'Run'} independent Review of the current candidate on the Build branch, with the last stage’s repair total and unchanged usage. Try the increase after Review binds and settles.`;
    case 'build-repair-history-required': return 'No new approval recorded. The requested Build has no matching settled attempt in this history.';
    default: return message;
  }
}
