import { dirname } from 'node:path';
import type { ExtensionAPI, ExtensionContext } from '@earendil-works/pi-coding-agent';
import { allowanceType, attemptEntry, repairAllowance } from './history.mjs';
import { buildTaskDir, claimBuild } from './repair-owner.mjs';

const smallNumbers = 'zero one two three four five six seven eight nine ten eleven twelve thirteen fourteen fifteen sixteen seventeen eighteen nineteen'.split(' ');
const tens = 'zero ten twenty thirty forty fifty sixty seventy eighty ninety'.split(' ');

function wholeNumber(text: string) {
  if (/^\d+$/.test(text)) return Number(text);
  const small = smallNumbers.indexOf(text);
  if (small >= 0) return small;
  const words = /^([a-z]+)(?:[- ]([a-z]+))?$/.exec(text);
  if (!words) return;
  const ten = tens.indexOf(words[1]), one = words[2] ? smallNumbers.indexOf(words[2]) : 0;
  if (ten >= 2 && (words[2] ? one > 0 : one === 0) && one < 10) return 10 * ten + one;
}

/** Recognize a complete operator instruction, never an excerpt or a suggestion */
export function directRepairIncrease(input: string) {
  const text = input.trim().toLowerCase().replace(/[ \t]+/g, ' ');
  const parts = /^(?:(task-\d{5}): )?(?:please )?([^\r\n]+?)(?:(?: for| to) (task-\d{5}))?(?:,? and (continue|resume))?[.!]?$/.exec(text);
  if (!parts) return;
  const [, prefix, instruction, suffix, resume] = parts;
  const add = /^(?:add (.+?)(?: more)?|(?:give (it|this build|task-\d{5})|allow) (.+?) more) repairs?$/.exec(instruction);
  const total = /^(?:set|raise|increase) (?:the )?(?:total|(?:total )?repair (?:limit|allowance|total)) to (.+)$/.exec(instruction);
  const targets = [prefix, suffix, add?.[2]?.startsWith('task-') ? add[2] : undefined].filter(Boolean);
  const amount = wholeNumber(add?.[1] ?? add?.[3] ?? total?.[1] ?? '');
  if (amount === undefined || new Set(targets).size > 1) return;
  return { task: targets[0]?.toUpperCase(), amount, additive: !!add, resume: !!resume,
    key: `${add ? 'add' : 'total'}:${amount}` };
}

/** Save an increase through the same preflight and approval entry for both inputs */
export function saveRepairAllowance(pi: ExtensionAPI, ctx: ExtensionContext, task: string, total: number, inputKey?: string) {
  const approval = repairAllowance(ctx, task, total);
  const last = ctx.sessionManager.getEntries().find(entry => entry.id === approval.afterEntry && attemptEntry(entry));
  const context = last?.type === 'custom' && (last.data as { context?: string }).context;
  if (!context) throw new Error('build-repair-history-required');
  claimBuild(buildTaskDir(ctx.cwd, task), ctx.sessionManager.getSessionId(), dirname(context));
  pi.appendEntry(allowanceType, { ...approval, ...(inputKey && { inputKey }) });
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
