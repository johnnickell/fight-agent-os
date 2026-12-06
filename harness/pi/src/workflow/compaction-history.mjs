export const nativeLine = value => `${JSON.stringify(value)}\n`;
export const maxNativeHistoryBytes = 16 * 1024 * 1024;
export const fitsNativeAppend = (data, size) => Buffer.byteLength(nativeLine(data)) + size + 512 <= maxNativeHistoryBytes;
export const matchesNativeAppend = (entry, type, parentId, data) => entry?.type === 'custom' && entry.customType === type
  && entry.parentId === parentId && JSON.stringify(entry.data) === JSON.stringify(data);

export const privateNativeFile = (isFile, { uid, mode, nlink }, currentUid) => isFile && uid === currentUid && !(mode & 0o077) && nlink === 1;

export function timingStorageDenial(result, { allowLazy = false, appendStarted = false } = {}) {
  if (result.state === 'verified' || (allowLazy && result.state === 'not-yet-persisted')) return undefined;
  return appendStarted ? 'unconfirmed-append' : result.reason ?? result.state;
}

/** Check that Pi's parsed entries are a complete, ordered native history */
export function nativeHistoryMatches(raw, header, entries) {
  const ids = new Set();
  for (const entry of entries) {
    if (typeof entry?.id !== 'string' || !entry.id || ids.has(entry.id)
      || (entry.parentId !== null && !ids.has(entry.parentId))) return false;
    ids.add(entry.id);
  }
  return raw.equals(Buffer.from(nativeLine(header) + entries.map(nativeLine).join('')));
}

/** Distinguish Pi's lazy first write from loss of an existing conversation */
export function awaitingFirstConversation(entries) {
  return !entries.some(entry => entry.type === 'message' && ['user', 'assistant'].includes(entry.message?.role));
}
