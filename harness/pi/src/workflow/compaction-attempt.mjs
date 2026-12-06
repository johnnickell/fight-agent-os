const terminal = new Set(['cancel', 'cancelled', 'run-aborted', 'profile-changed', 'superseded',
  'native-attempted', 'checkpoint-saved', 'native-cancelled', 'native-failed']);
const nativeTerminal = new Set(['checkpoint-saved', 'native-cancelled', 'native-failed']);

export const matchingNativeAttempt = (attempt, mode) => attempt?.mode === mode ? attempt : undefined;
export const ownsNativeOutcome = (request, attempt) => !!request && attempt?.owner === request.id;
export const keepsManualInvocation = (attempt, mode) => mode === 'manual' && !!matchingNativeAttempt(attempt, mode)?.owner;
export const tracksEarlyRequest = (request, interrupted) => !!request && !interrupted;
export const pendingEarlyRequest = (request, interrupted) => tracksEarlyRequest(request, interrupted) && !request.started;

export function explicitEarlyCancellation(request) {
  if (!request) return 'none';
  return request.started ? 'reconcile' : 'cancelled';
}

export function settledEarlyRequest(request, interrupted, storageHold, aborted) {
  if (!pendingEarlyRequest(request, interrupted) || storageHold) return;
  return aborted ? { action: 'run-aborted' } : { action: 'dispatch', id: request.id };
}

export function earlyRequestDenial(request, timing, profile) {
  if (request) return 'An earlier request is unresolved. Inspect its original outcome before requesting again.';
  if (!timing.earlyRequest || !profile.id) return 'Early compaction is only available from notice and recommendation.';
}

export function earlySessionAvailable(path, parent, boundChild) {
  return !!path && (!parent || boundChild());
}

export const dispatchedEarlyRequest = (request, dispatch, args, storageHold) => !!request && !!dispatch && args === dispatch && !storageHold;
export const unconfirmedEarlyRequest = (request, owner, storageHold) => request?.id === owner && !storageHold;

/** Identify a unique new native checkpoint on the original lineage, never by summary content */
export function newActiveCheckpoint(entries, activeId, start) {
  if (!start?.leaf) return undefined;
  const candidates = entries.slice(start.entryCount)
    .filter(entry => entry.type === 'compaction' && entry.parentId === start.leaf);
  if (candidates.length === 1 && candidates[0].id === activeId) return activeId;
}

/** Read attempt transitions in native file order, independent of the selected tree branch */
export function unresolvedTimingAttempts(entries, session, entryType) {
  const outstanding = new Map();
  const onBranch = new Map();
  for (const entry of entries) {
    const previous = onBranch.get(entry.parentId);
    onBranch.set(entry.id, previous);
    const data = entry.data;
    if (entry.type !== 'custom' || entry.customType !== entryType || data?.session !== session) continue;
    if (['requested', 'starting'].includes(data.event) && data.request?.id) {
      const id = data.request.id;
      if (data.event === 'starting' || !outstanding.has(id)) {
        outstanding.set(id, { ...data.request, started: data.event === 'starting' });
      }
      onBranch.set(entry.id, id);
    } else if (terminal.has(data.event)) {
      const id = data.attempt ?? previous; // Older entries prove only their own branch's outcome.
      const request = outstanding.get(id);
      if (request && (!request.started || nativeTerminal.has(data.event))) outstanding.delete(id);
      if (previous === id) onBranch.delete(entry.id);
    }
  }
  return [...outstanding.values()];
}
