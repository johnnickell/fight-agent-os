import { createHash } from 'node:crypto';
import { attemptEntry, historyCandidate } from './history.mjs';
import { completedLand } from './publication.mjs';

export const simplifyType = 'fight-build-simplify-v1';
export const simplifyAttempt = (entry, task) => attemptEntry(entry) && entry.data.task === task && entry.data.workflow === 'build';

// One operator request attached to existing Build history, not a new run or a repair.
export function activeSimplify(entries, task) {
  const index = entries.findLastIndex(entry => entry.type === 'custom' && entry.customType === simplifyType && entry.data.task === task);
  if (index < 0) return;
  const scope = entries[index].data;
  const anchor = entries.findIndex(entry => entry.id === scope.afterEntry);
  if (anchor < 0 || !simplifyAttempt(entries[anchor], task) || anchor >= index) throw Error('Simplify lost its original Build checkpoint');
  if (scope.superseded) return;
  const stages = entries.slice(anchor + 1).filter(entry => simplifyAttempt(entry, task) && entry.data.executionSettled);
  if (stages.some(({ data }) => completedLand(data))) return;
  const engineer = stages.find(({ data }) => data.role === 'engineer' && data.admitted)?.data;
  const noOp = engineer?.state === 'completed' && !engineer.reason && engineer.head === scope.head &&
    engineer.settledCandidate?.head === scope.head && engineer.settledCandidate?.branch === scope.branch &&
    engineer.settledCandidate.edits === null && stages.at(-1)?.data === engineer;
  return { scope, stages, engineer, noOp };
}

const knownLimits = new Map([['no push', 'noPush'], ['do not restore a checkout', 'noCheckout'], ['review only', 'reviewOnly']]);

// Only decision rows describe operator authority. Build verifies target and stage facts from native history and receipts.
export function simplifyLimits(ledger, task, { native = false, interpreted } = {}) {
  const limits = { unresolved: false, noPush: false, noCheckout: false, reviewOnly: false };
  const requests = [];
  for (const line of ledger.split(/\r?\n/)) {
    const note = line.trim().replace(/^[-*] /, '');
    const limit = /^Operator limit:\s*(.*)$/.exec(note);
    if (limit) {
      const key = knownLimits.get(limit[1]);
      if (key) limits[key] = true;
      else limits.unresolved = true;
    } else if (/^(?:Request|Original request|Operator request):/.test(note)) {
      requests.push(note);
    }
  }
  const [original] = requests;
  if (requests.length !== 1 || limits.unresolved) return { ...limits, unresolved: true };
  const command = `/skill:build ${task}`;
  const legacy = `Request: \`${command}\`. Implement the approved TASK and deliver one ready PR after independent Review and applicable QA. No merge, force push, release`;
  if ([`Request: ${command}`, `Request: \`${command}\``, `${legacy} or deployment.`, `${legacy}, deployment or unrelated work.`].includes(original)) return limits;
  if (native && /^(?:Request|Original request):\s*\S/.test(original)) {
    const digest = createHash('sha256').update(original).digest('hex');
    if (digest === interpreted) return limits;
    limits.originalRequest = { text: original, digest };
  }
  return { ...limits, unresolved: true };
}

export function checkSimplifyStage(entries, request, checkClean, closeout, limits = () => ({})) {
  if (request.workflow !== 'build') return false;
  const active = activeSimplify(entries, request.task);
  if (!active) return false;
  const { scope, stages, engineer } = active;
  if (scope.context !== request.context || scope.branch !== request.branch) throw Error('Simplify must keep the original Build run and branch');
  const recorded = limits();
  if (recorded.unresolved) throw Error('Simplify recorded operator authority is unresolved; read the original decision before proceeding');
  if (recorded.reviewOnly) throw Error('The recorded review-only limit holds all cleanup stages');
  if (recorded.noCheckout && scope.restoredForCleanup) throw Error('The recorded checkout limit holds work in the restoration');
  if (request.role === 'land' && (scope.noPush || recorded.noPush)) throw Error('Simplify is local only; the operator excluded publication');
  if (!engineer) {
    if (request.role !== 'engineer' || request.repair || request.head !== scope.head) {
      throw Error('Start simplification with fresh Engineer on the verified head, without a repair debit');
    }
    checkClean();
  } else {
    if (engineer.state !== 'completed' || !engineer.settledCandidate || historyCandidate(engineer).head === scope.head) {
      throw Error('No verified cleanup commit from Engineer. Reconcile any partial work; do not replay or assess an unchanged candidate');
    }
    if (!closeout && request.head !== historyCandidate(stages.at(-1).data).head) {
      throw Error('Simplify must continue from the last verified candidate on the original branch');
    }
    if (request.role === 'engineer' && !request.repair) throw Error('Simplify already ran Engineer; continue with the next unfinished stage');
    if (!closeout && ['qa', 'land'].includes(request.role) && !stages.some(({ data }) => data.role === 'reviewer' && data.head === request.head &&
        data.admitted && data.state === 'completed' && data.reportObservation?.changed === true &&
        data.reportObservation.candidate === request.head && data.reportObservation.ownerSession === data.session)) {
      throw Error('The cleanup candidate requires fresh independent Review');
    }
  }
  return true;
}
