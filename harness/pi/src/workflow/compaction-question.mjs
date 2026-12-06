import { closeSync, constants, fstatSync, fsyncSync, lstatSync, openSync, readSync } from 'node:fs';

const entryType = 'fight-compaction-question-v1';
const maxFileBytes = 16 * 1024 * 1024;
const line = value => `${JSON.stringify(value)}\n`;
const boundedText = value => typeof value === 'string' && !!value.trim() && Buffer.byteLength(value) <= 4096;
const fingerprint = value => typeof value === 'string' && /^[a-f0-9]{64}$/.test(value);
const held = reason => ({ state: 'held', reason });
const sameFile = (a, b) => a.dev === b.dev && a.ino === b.ino;
const privateFile = info => info.isFile() && info.uid === process.getuid() && !(info.mode & 0o077) && info.nlink === 1;

/** Store one exact open question at a time in a single-writer Pi session, not in model context */
export function checkpointQuestions(manager, appendEntry, liveAuthority, authenticOperatorReply) {
  let appendUncertain = false;
  // No await between checking the active branch, reading authority and confirming the append.
  // The caller must re-read after asynchronous compaction and before acting on an answer.
  function access(mutate) {
    if (appendUncertain) return held('uncertain-question-append');
    const path = manager.getSessionFile();
    const header = manager.getHeader();
    const authority = liveAuthority();
    if (!path || !header || header.id !== manager.getSessionId() || header.parentSession || !fingerprint(authority)) {
      return held('question-lineage-or-authority-unavailable');
    }
    let fd;
    try {
      fd = openSync(path, (mutate ? constants.O_RDWR : constants.O_RDONLY) | constants.O_NOFOLLOW | constants.O_NONBLOCK);
      const before = fstatSync(fd);
      if (!privateFile(before) || before.size > maxFileBytes || !sameFile(before, lstatSync(path))) {
        return held('private-question-storage-unavailable');
      }
      const entries = manager.getEntries();
      const branch = new Map(manager.getBranch().map((entry, index) => [entry.id, index]));
      const raw = Buffer.alloc(before.size);
      // Pi can skip malformed JSONL. Do not infer an open or absent question from a partial read.
      if (readSync(fd, raw, 0, raw.length, 0) !== raw.length || fstatSync(fd).size !== before.size
        || !raw.equals(Buffer.from(line(header) + entries.map(line).join('')))) return held('question-history-mismatch');
      const validRefs = (refs, upper) => Array.isArray(refs) && refs.length <= 8 && new Set(refs).size === refs.length
        && refs.every(ref => typeof ref === 'string' && branch.has(ref) && branch.get(ref) < upper);
      let current = { state: 'none' };
      for (const entry of entries) {
        if (entry.type !== 'custom' || entry.customType !== entryType) continue;
        const data = entry.data;
        if (!branch.has(entry.id) || data?.session !== header.id || !fingerprint(data.authority)) return held('question-lineage-mismatch');
        if (data.state === 'open' && current.state !== 'open' && boundedText(data.text) && validRefs(data.refs, branch.get(entry.id))) {
          current = { state: 'open', id: entry.id, authority: data.authority, text: data.text, refs: [...data.refs] };
        } else if (data.state === 'answered' && current.state === 'open' && data.question === current.id
          && data.authority === current.authority && boundedText(data.answer)) {
          current = { ...current, state: 'answered', answer: data.answer, reply: entry.id };
        } else return held('question-history-mismatch');
      }
      if (current.authority && current.authority !== authority) return held('question-authority-changed');
      if (!mutate) return current;
      const data = mutate(current, refs => validRefs(refs, branch.size));
      if (!data) return held('question-transition-denied');
      if (Buffer.byteLength(line(data)) + before.size + 512 > maxFileBytes) return held('private-question-storage-unavailable');
      const parentId = manager.getLeafId();
      appendUncertain = true;
      appendEntry(entryType, { ...data, session: header.id, authority });
      const saved = manager.getEntry(manager.getLeafId());
      if (saved?.type !== 'custom' || saved.customType !== entryType || saved.parentId !== parentId
        || JSON.stringify(saved.data) !== JSON.stringify({ ...data, session: header.id, authority })) return held('uncertain-question-append');
      const expected = Buffer.from(line(saved));
      const observed = Buffer.alloc(expected.length);
      const after = fstatSync(fd);
      if (!privateFile(after) || !sameFile(after, lstatSync(path)) || after.size !== before.size + expected.length
        || readSync(fd, observed, 0, observed.length, before.size) !== observed.length || !observed.equals(expected)) {
        return held('uncertain-question-append');
      }
      fsyncSync(fd);
      appendUncertain = false;
      return data.state === 'open' ? { state: 'open', id: saved.id } : { state: 'answered', id: data.question, reply: saved.id };
    } catch {
      return held(appendUncertain ? 'uncertain-question-append' : 'private-question-storage-unavailable');
    } finally {
      if (fd !== undefined) closeSync(fd);
    }
  }
  return {
    read: () => access(),
    resolve(question) {
      const current = access();
      if (current.state === 'held') return current;
      if (!question || current.id !== question) return held('question-id-mismatch');
      const checkpoint = manager.getBranch().findLast(entry => entry.type === 'compaction');
      if (checkpoint && (manager.buildContextEntries()[0]?.id !== checkpoint.id
        || (checkpoint.firstKeptEntryId !== checkpoint.id && !manager.getBranch().some(entry => entry.id === checkpoint.firstKeptEntryId)))) {
        return held('question-checkpoint-unconfirmed');
      }
      return { ...current, checkpoint: checkpoint?.id };
    },
    open: (text, refs) => access((current, validRefs) => current.state !== 'open' && boundedText(text) && validRefs(refs)
      ? { state: 'open', text, refs: [...refs] } : undefined),
    reply: (question, answer, provenance) => {
      if (!authenticOperatorReply(provenance)) return held('question-reply-origin-unverified');
      return access(current => current.state === 'open' && question === current.id && boundedText(answer)
        ? { state: 'answered', question, answer } : undefined);
    },
  };
}
