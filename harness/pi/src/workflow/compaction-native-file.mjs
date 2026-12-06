import { closeSync, constants, fstatSync, fsyncSync, lstatSync, openSync, readSync } from 'node:fs';
import { awaitingFirstConversation, nativeHistoryMatches, nativeLine } from './compaction-history.mjs';

export const maxNativeHistoryBytes = 16 * 1024 * 1024;
const privateFile = info => info.isFile() && info.uid === process.getuid?.() && !(info.mode & 0o077) && info.nlink === 1;
const sameFile = (a, b) => a.dev === b.dev && a.ino === b.ino;
const held = reason => ({ state: 'held', reason });

/** Admit a bounded, single-writer Pi history; keep the descriptor through a synchronous transition */
export function withNativeHistory(manager, mutate, visit) {
  const path = manager.getSessionFile();
  const header = manager.getHeader();
  if (!path || !header || header.id !== manager.getSessionId()) return held('lineage');
  let fd;
  try {
    fd = openSync(path, (mutate ? constants.O_RDWR : constants.O_RDONLY) | constants.O_NOFOLLOW | constants.O_NONBLOCK);
  } catch (error) {
    return error.code === 'ENOENT' && awaitingFirstConversation(manager.getEntries())
      ? { state: 'not-yet-persisted' } : held('private-file');
  }
  try {
    const before = fstatSync(fd);
    if (!privateFile(before) || before.size > maxNativeHistoryBytes || !sameFile(before, lstatSync(path))) return held('private-file');
    const entries = manager.getEntries();
    const raw = Buffer.alloc(before.size);
    const read = readSync(fd, raw, 0, raw.length, 0);
    const checked = fstatSync(fd);
    if (read !== raw.length || !privateFile(checked) || checked.size !== before.size || checked.ctimeMs !== before.ctimeMs
      || !sameFile(checked, lstatSync(path)) || !nativeHistoryMatches(raw, header, entries)) return held('history');
    return visit({ entries, size: before.size, confirm(entry, type, parentId, data) {
      if (entry?.type !== 'custom' || entry.customType !== type || entry.parentId !== parentId
        || JSON.stringify(entry.data) !== JSON.stringify(data)) return false;
      const expected = Buffer.from(nativeLine(entry));
      const after = fstatSync(fd);
      if (!privateFile(after) || !sameFile(after, lstatSync(path)) || after.size !== before.size + expected.length
        || after.size > maxNativeHistoryBytes) return false;
      const observed = Buffer.alloc(expected.length);
      if (readSync(fd, observed, 0, observed.length, before.size) !== observed.length || !observed.equals(expected)) return false;
      fsyncSync(fd);
      return true;
    } });
  } catch {
    return held('private-file');
  } finally { closeSync(fd); }
}
