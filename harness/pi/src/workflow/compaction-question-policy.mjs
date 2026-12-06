export const questionEntryType = 'fight-compaction-question-v1';
const boundedText = value => typeof value === 'string' && !!value.trim() && Buffer.byteLength(value) <= 4096;
export const fingerprint = value => typeof value === 'string' && /^[a-f0-9]{64}$/.test(value);
export const heldQuestion = reason => ({ state: 'held', reason });

/** Admit only unique earlier references on the active native branch */
export function validQuestionRefs(refs, branch, upper = branch.size) {
  return Array.isArray(refs) && refs.length <= 8 && new Set(refs).size === refs.length
    && refs.every(ref => typeof ref === 'string' && branch.has(ref) && branch.get(ref) < upper);
}

export function openQuestion(current, text, refs, branch) {
  if (current.state !== 'open' && boundedText(text) && validQuestionRefs(refs, branch)) {
    return { state: 'open', text, refs: [...refs] };
  }
}

export function questionToolAvailable(currentSession, authority, aborted, compacting) {
  return currentSession && !!authority && !aborted && !compacting;
}

export function replyDialogAvailable(terminal, idle, pending, compacting, replying) {
  return terminal && idle && !pending && !compacting && !replying;
}

export function questionInspection(saved) {
  return saved.state === 'open' || saved.state === 'answered' ? { state: saved.state, id: saved.id } : saved;
}

export function questionEvidence(saved) {
  if (saved.state === 'held') return saved;
  const { authority: _authority, ...evidence } = saved;
  return { ...evidence, continuation: 'unresolved', next: 'Check current governing instructions, approvals and uncertain operations with their owners before acting.' };
}

/** @returns {[string, 'info' | 'warning']} */
export function replyNotice(replied, id) {
  return replied.state === 'answered' ? [`Answer saved for ${id}. No work was restarted.`, 'info']
    : [`Answer not confirmed (${replied.reason}).`, 'warning'];
}

export function questionStoreDenial(header, session, path, authority) {
  if (!path || !header || header.id !== session || header.parentSession || !fingerprint(authority)) {
    return 'question-lineage-or-authority-unavailable';
  }
}

export function questionStorageResult(result, appendUncertain) {
  if (appendUncertain) return heldQuestion('uncertain-question-append');
  if (result.reason === 'history') return heldQuestion('question-history-mismatch');
  if (result.reason === 'private-file' || result.reason === 'lineage' || result.state === 'not-yet-persisted') {
    return heldQuestion('private-question-storage-unavailable');
  }
  return result;
}

export function questionAppendResult(data, savedId, confirmed) {
  if (!confirmed) return heldQuestion('uncertain-question-append');
  return data.state === 'open' ? { state: 'open', id: savedId } : { state: 'answered', id: data.question, reply: savedId };
}

export function replyOriginDenial(authentic) {
  return authentic ? undefined : heldQuestion('question-reply-origin-unverified');
}

export function answerQuestion(current, question, answer) {
  if (current.state === 'open' && question === current.id && boundedText(answer)) {
    return { state: 'answered', question, answer };
  }
}

/** Reconstruct the exact question only on the original lineage and under current authority */
export function restoreQuestion(entries, branch, session, authority) {
  let current = { state: 'none' };
  for (const entry of entries) {
    if (entry.type !== 'custom' || entry.customType !== questionEntryType) continue;
    const data = entry.data;
    if (!branch.has(entry.id) || data?.session !== session || !fingerprint(data.authority)) return heldQuestion('question-lineage-mismatch');
    if (data.state === 'open' && current.state !== 'open' && boundedText(data.text) && validQuestionRefs(data.refs, branch, branch.get(entry.id))) {
      current = { state: 'open', id: entry.id, authority: data.authority, text: data.text, refs: [...data.refs] };
    } else if (data.state === 'answered' && current.authority === data.authority && answerQuestion(current, data.question, data.answer)) {
      current = { ...current, state: 'answered', answer: data.answer, reply: entry.id };
    } else return heldQuestion('question-history-mismatch');
  }
  return current.authority && current.authority !== authority ? heldQuestion('question-authority-changed') : current;
}

export function resolveQuestion(current, question, branch, contextStart) {
  if (current.state === 'held') return current;
  if (!question || current.id !== question) return heldQuestion('question-id-mismatch');
  const active = branch();
  const checkpoint = active.findLast(entry => entry.type === 'compaction');
  if (checkpoint && (contextStart()?.id !== checkpoint.id
    || (checkpoint.firstKeptEntryId !== checkpoint.id && !active.some(entry => entry.id === checkpoint.firstKeptEntryId)))) {
    return heldQuestion('question-checkpoint-unconfirmed');
  }
  return { ...current, checkpoint: checkpoint?.id };
}

export const safeQuestionDisplay = text => JSON.stringify(text).replace(/[\u007f-\u009f\u202a-\u202e\u2066-\u2069]/g,
  char => `\\u${char.charCodeAt(0).toString(16).padStart(4, '0')}`);

export function questionDialogIsCurrent(opened, current) {
  return opened.revision === current.revision && opened.leaf === current.leaf
    && !current.compacting && current.idle && !current.pending;
}
