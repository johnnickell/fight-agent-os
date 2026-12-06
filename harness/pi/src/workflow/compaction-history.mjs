export const nativeLine = value => `${JSON.stringify(value)}\n`;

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
