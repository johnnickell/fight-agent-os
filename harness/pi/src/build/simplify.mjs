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
const clarification = 'Cleanup decision: ';
const decisionLine = /^(?:(?:operator\b|request\b|(?:scope )?decision\b|(?:delivery )?limits?:|exclusions?:)|(?:please )?(?:do not\b|don['’]t\b|never\b|no\b|only\b|keep\b|leave\b|review[- ]only\b|local[- ]only\b))/i;

function ordinaryRequest(note, task) {
  if (!note.startsWith('Request: ')) return false;
  const command = `/skill:build ${task}`;
  let text = note.slice('Request: '.length);
  if (text === command || text === `\`${command}\``) return true;
  if (text.startsWith(`\`${command}\`. `)) text = text.slice(command.length + 4);
  const match = /^Implement (the [\w -]+) and deliver one ready PR after independent Review and applicable QA\. No ([^.]+)\.$/.exec(text);
  if (!match || /\b(?:no|not|never|only|without|except|unless|but)\b/i.test(match[1])) return false;
  return match[2].split(/, |,? or /).every(effect => ['merge', 'force push', 'release', 'deployment', 'unrelated work'].includes(effect));
}

// This only carries restrictions from the verified run. New authority comes from the actual operator request.
export function simplifyLimits(ledger, task) {
  const pending = new Set(), restrictions = new Set();
  let malformed = false;
  for (const line of ledger.split(/\r?\n/).map(line => line.trim())) {
    const note = line.replace(/^[-*] /, '');
    if (note.startsWith('Cleanup decision:')) {
      let row;
      try { if (note.startsWith(clarification)) row = JSON.parse(note.slice(clarification.length)); }
      catch { /* Do not accept a partial decision. */ }
      if (!pending.has(row?.decision) || typeof row.evidence !== 'string' || !row.evidence.trim() ||
          !Array.isArray(row.limits) || !row.limits.every(limit => knownLimits.has(limit))) {
        malformed = true;
      } else {
        pending.delete(row.decision);
        for (const limit of row.limits) restrictions.add(knownLimits.get(limit));
      }
    } else if (note.startsWith('Operator limit: ') && knownLimits.has(note.slice('Operator limit: '.length))) {
      restrictions.add(knownLimits.get(note.slice('Operator limit: '.length)));
    } else if ((decisionLine.test(note) || note === line && !/^(?:$|#+\s|\[[^\]]+\]\([^)]+\)$)/.test(line)) &&
        !ordinaryRequest(note, task)) {
      pending.add(line);
    }
  }
  return { unresolved: malformed || pending.size > 0, noPush: restrictions.has('noPush'), noCheckout: restrictions.has('noCheckout'),
    reviewOnly: restrictions.has('reviewOnly') };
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
