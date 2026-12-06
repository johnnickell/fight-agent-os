import { nativeLine } from './compaction-history.mjs';
import { maxNativeHistoryBytes, withNativeHistory } from './compaction-native-file.mjs';
import { answerQuestion, fingerprint, heldQuestion as held, openQuestion, questionEntryType as entryType, resolveQuestion, restoreQuestion } from './compaction-question-policy.mjs';

/** Store one exact open question at a time in a single-writer Pi session, not in model context */
export function checkpointQuestions(manager, appendEntry, liveAuthority, authenticOperatorReply) {
  let appendUncertain = false;
  // No await between checking the active branch, reading authority and confirming the append.
  // The caller must re-read after asynchronous compaction and before acting on an answer.
  function access(mutate) {
    if (appendUncertain) return held('uncertain-question-append');
    const header = manager.getHeader();
    const authority = liveAuthority();
    if (!manager.getSessionFile() || !header || header.id !== manager.getSessionId() || header.parentSession || !fingerprint(authority)) {
      return held('question-lineage-or-authority-unavailable');
    }
    const result = withNativeHistory(manager, !!mutate, ({ entries, size, confirm }) => {
      const branch = new Map(manager.getBranch().map((entry, index) => [entry.id, index]));
      const current = restoreQuestion(entries, branch, header.id, authority);
      if (!mutate || current.state === 'held') return current;
      const data = mutate(current, branch);
      if (!data) return held('question-transition-denied');
      if (Buffer.byteLength(nativeLine(data)) + size + 512 > maxNativeHistoryBytes) return held('private-question-storage-unavailable');
      const parentId = manager.getLeafId();
      const savedData = { ...data, session: header.id, authority };
      appendUncertain = true;
      appendEntry(entryType, savedData);
      const saved = manager.getEntry(manager.getLeafId());
      if (!confirm(saved, entryType, parentId, savedData)) return held('uncertain-question-append');
      appendUncertain = false;
      return data.state === 'open' ? { state: 'open', id: saved.id } : { state: 'answered', id: data.question, reply: saved.id };
    });
    if (appendUncertain) return held('uncertain-question-append');
    if (result.reason === 'history') return held('question-history-mismatch');
    if (result.reason === 'private-file' || result.reason === 'lineage' || result.state === 'not-yet-persisted') {
      return held('private-question-storage-unavailable');
    }
    return result;
  }
  return {
    read: () => access(),
    resolve: question => resolveQuestion(access(), question, () => manager.getBranch(), () => manager.buildContextEntries()[0]),
    open: (text, refs) => access((current, branch) => openQuestion(current, text, refs, branch)),
    reply: (question, answer, provenance) => {
      if (!authenticOperatorReply(provenance)) return held('question-reply-origin-unverified');
      return access(current => answerQuestion(current, question, answer));
    },
  };
}
