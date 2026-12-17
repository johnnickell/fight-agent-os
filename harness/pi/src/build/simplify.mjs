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

// Explicit restrictions in the existing ledger fence native effects. Unclassified limit entries
// require conversational resolution rather than assuming that either effect is allowed.
export function simplifyLimits(ledger) {
  const noPush = /\b(?:no[- ]push|local[- ]only|(?:do not|don['’]t|never|without)\s+(?:push|publish|open a (?:PR|pull request)))\b/i;
  const noCheckout = /\b(?:leave|keep)\b[^.!?\n]*\b(?:worktree|checkout)\b[^.!?\n]*\bretired\b|\b(?:do not|don['’]t|never|without|no)\s+(?:create|allocate|restore|add|recreate)\b[^.!?\n]*\b(?:worktree|checkout)\b/i;
  const unresolved = [...ledger.matchAll(/^\s*[-*]?\s*Operator limits?:\s*(.+)$/gim)]
    .some(([, limit]) => !noPush.test(limit) && !noCheckout.test(limit));
  return { unresolved, noPush: unresolved || noPush.test(ledger), noCheckout: unresolved || noCheckout.test(ledger) };
}

export function checkSimplifyStage(entries, request, checkClean, closeout, limits = () => ({})) {
  if (request.workflow !== 'build') return false;
  const active = activeSimplify(entries, request.task);
  if (!active) return false;
  const { scope, stages, engineer } = active;
  if (scope.context !== request.context || scope.branch !== request.branch) throw Error('Simplify must keep the original Build run and branch');
  if (request.role === 'land' && (scope.noPush || limits().noPush)) throw Error('Simplify is local only; the operator excluded publication');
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
