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
const routineFact = [
  /^Prepared start: \{[^{}]*\}$/, // Identity is checked against the original dispatch by repair-owner.
  /^Base: `[^`]+`; `refs\/heads\/[\w./-]+` and live `origin\/[\w./-]+` at the prepared HEAD\. Publication base: `[\w./-]+`; repository: `[\w./-]+`\. No remote feature branch or PR found at intake\.$/,
  /^Publication base: [\w./-]+\.$/,
  /^TASK is ready-for-agent, standalone(?: and |, )unblocked(?:\.|; native reservation belongs to this run\. No canonical Review or QA report yet\.)$/,
  /^(?:Team Lead, )?Engineer, Reviewer, QA and Land pins: (?:configured (?:fixture )?models?, (?:off|minimal|low|medium|high|xhigh)\.|`[\w./:-]+`, `[\w-]+`; verified installed Pi [\w.-]+ lists model with thinking\. Provider attestation unavailable\.)$/,
  /^(?:Canonical Work\/Land handoffs: (?:work\.md and land\.md\.|`\.runs\/tasks\/[\w./-]+` under base\. Independent reports: `\.runs\/reviews\/[\w./-]+` and `\.runs\/qa\/[\w./-]+` under base\.)|Land handoff: land\.md|\[(?:Work|Review|QA|Land) handoff\]\([^()\s]+\))$/,
  /^Engineer settled with cleanup; (?:checks|verification) (?:are|is) in work\.md\.$/,
  /^Repairs: \d+ used of \d+\.(?: Engineer settled and Work handed off; no publication\.)?$/,
];

const fingerprint = text => createHash('sha256').update(text).digest('hex');

// Complete legacy fact rows can be skipped, but prose is not an authority record. Only the
// original native intake and a new interactive request can admit coordinator interpretation.
export function simplifyLimits(ledger, task, { native = false, interpreted } = {}) {
  const limits = { unresolved: false, noPush: false, noCheckout: false, reviewOnly: false };
  const unknown = [], requests = [];
  const command = `/skill:build ${task}`;
  for (const line of ledger.split(/\r?\n/).map(line => line.trim())) {
    if (!line || line === `# Build ${task}`) continue;
    const note = line.replace(/^[-*] /, '');
    const limit = note.startsWith('Operator limit: ') ? knownLimits.get(note.slice('Operator limit: '.length)) : undefined;
    if (limit) { limits[limit] = true; continue; }
    if (note.startsWith('Request: ')) {
      requests.push(note);
      const legacy = `Request: \`${command}\`. Implement the approved TASK and deliver one ready PR after independent Review and applicable QA. No merge, force push, release`;
      if ([`Request: ${command}`, `Request: \`${command}\``, `${legacy} or deployment.`, `${legacy}, deployment or unrelated work.`].includes(note)) continue;
    } else if (routineFact.some(pattern => pattern.test(note))) continue;
    unknown.push(note);
  }
  const prose = native && requests.length === 1 && unknown.length === 1 && unknown[0] === requests[0] ? requests[0] : undefined;
  if (unknown.length && (!prose || fingerprint(prose) !== interpreted)) {
    limits.unresolved = true;
    if (prose) limits.originalRequest = { text: prose, digest: fingerprint(prose) };
  }
  return limits;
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
