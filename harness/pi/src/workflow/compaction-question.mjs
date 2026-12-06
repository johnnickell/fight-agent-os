import { fitsNativeAppend } from './compaction-history.mjs';
import { withNativeHistory } from './compaction-native-file.mjs';
import { answerQuestion, heldQuestion as held, openQuestion, questionAppendResult, questionEntryType as entryType,
  questionStorageResult, questionStoreDenial, replyOriginDenial, resolveQuestion, restoreQuestion } from './compaction-question-policy.mjs';

/** Store one exact open question at a time in a single-writer Pi session, not in model context */
export function checkpointQuestions(manager, appendEntry, liveAuthority, authenticOperatorReply) {
  let appendUncertain = false;
  // No await between checking the active branch, reading authority and confirming the append.
  // The caller must re-read after asynchronous compaction and before acting on an answer.
  function access(mutate) {
    if (appendUncertain) return held('uncertain-question-append');
    const header = manager.getHeader();
    const authority = liveAuthority();
    const denied = questionStoreDenial(header, manager.getSessionId(), manager.getSessionFile(), authority);
    if (denied) return held(denied);
    const result = withNativeHistory(manager, !!mutate, ({ entries, size, confirm }) => {
      const branch = new Map(manager.getBranch().map((entry, index) => [entry.id, index]));
      const current = restoreQuestion(entries, branch, header.id, authority);
      if (!mutate || current.state === 'held') return current;
      const data = mutate(current, branch);
      if (!data) return held('question-transition-denied');
      if (!fitsNativeAppend(data, size)) return held('private-question-storage-unavailable');
      const parentId = manager.getLeafId();
      const savedData = { ...data, session: header.id, authority };
      appendUncertain = true;
      appendEntry(entryType, savedData);
      const saved = manager.getEntry(manager.getLeafId());
      const confirmed = confirm(saved, entryType, parentId, savedData);
      appendUncertain = !confirmed;
      return questionAppendResult(data, saved?.id, confirmed);
    });
    return questionStorageResult(result, appendUncertain);
  }
  return {
    read: () => access(),
    resolve: question => resolveQuestion(access(), question, () => manager.getBranch(), () => manager.buildContextEntries()[0]),
    open: (text, refs) => access((current, branch) => openQuestion(current, text, refs, branch)),
    reply: (question, answer, provenance) => {
      return replyOriginDenial(authenticOperatorReply(provenance)) ?? access(current => answerQuestion(current, question, answer));
    },
  };
}
