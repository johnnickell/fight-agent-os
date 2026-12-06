import type { ExtensionAPI, ExtensionContext } from '@earendil-works/pi-coding-agent';
import { Type } from 'typebox';
import { checkpointQuestions } from './compaction-question.mjs';

const shortcut = 'ctrl+alt+y';
const replyOrigin = Symbol('native question shortcut');
const displayText = (text: string) => JSON.stringify(text).replace(/[\u007f-\u009f\u202a-\u202e\u2066-\u2069]/g,
  char => `\\u${char.charCodeAt(0).toString(16).padStart(4, '0')}`);
const result = (value: object) => ({ content: [{ type: 'text' as const, text: JSON.stringify(value) }], details: {} });

/** Keep exact replies in native history; only a keypress in the native editor starts a reply dialog */
export function installCompactionQuestions(pi: ExtensionAPI, authority: (ctx: ExtensionContext) => string | undefined,
  nativeTerminal: (ctx: ExtensionContext) => boolean,
  observeContinuation: (ctx: ExtensionContext, question?: string, checkpoint?: string) => void) {
  let store: ReturnType<typeof checkpointQuestions> | undefined;
  let replying = false;
  let session: string | undefined;
  let compacting = false;
  let revision = 0;
  const changed = () => { revision++; };
  pi.on('input', changed);
  pi.on('session_before_tree', changed);
  pi.on('session_tree', changed);
  pi.on('session_before_compact', () => { compacting = true; changed(); });
  const settled = () => { compacting = false; changed(); };
  pi.on('session_compact', settled);
  pi.on('session_compact_failed', settled);
  pi.on('session_start', (_event, ctx) => {
    settled();
    session = ctx.sessionManager.getSessionId();
    store = nativeTerminal(ctx) ? checkpointQuestions(ctx.sessionManager, pi.appendEntry,
      () => authority(ctx), (source: unknown) => source === replyOrigin) : undefined;
    replying = false;
  });
  pi.on('session_shutdown', () => { store = undefined; session = undefined; changed(); });
  pi.registerTool({ name: 'fight_compaction_question', label: 'Preserve an exact question across compaction',
    description: 'Save a question for the native terminal operator, inspect the pending ID, or retrieve an exact saved question or attributed reply by ID. A reply is evidence, not permission; recheck current instructions, approvals, and uncertain effects before acting.',
    parameters: Type.Object({ action: Type.Union([Type.Literal('open'), Type.Literal('inspect'), Type.Literal('resolve')]),
      question: Type.Optional(Type.String({ maxLength: 4096 })), refs: Type.Optional(Type.Array(Type.String(), { maxItems: 8 })),
      id: Type.Optional(Type.String()) }, { additionalProperties: false }),
    async execute(_id, args, signal, _update, ctx) {
      if (!store || session !== ctx.sessionManager.getSessionId() || !authority(ctx) || signal?.aborted || compacting) {
        if (args.action === 'resolve') observeContinuation(ctx);
        return result({ state: 'held', reason: 'private-native-operator-channel-unavailable' });
      }
      if (args.action === 'open') {
        const saved = store.open(args.question, args.refs ?? []);
        return result(saved.state === 'open' ? { ...saved, next: `Ask the operator to answer with ${shortcut}; do not use ordinary chat as the saved reply.` } : saved);
      }
      if (args.action === 'resolve') {
        const saved = store.resolve(args.id);
        if (saved.state === 'held') {
          observeContinuation(ctx);
          return result(saved);
        }
        observeContinuation(ctx, saved.id, saved.checkpoint);
        const { authority: _authority, ...evidence } = saved;
        return result({ ...evidence, continuation: 'unresolved', next: 'Check current governing instructions, approvals and uncertain operations with their owners before acting.' });
      }
      const saved = store.read();
      return result(saved.state === 'open' || saved.state === 'answered' ? { state: saved.state, id: saved.id } : saved);
    } });
  pi.registerShortcut(shortcut, { description: 'Answer the exact saved Fight question', async handler(ctx) {
    const active = store;
    if (!active || session !== ctx.sessionManager.getSessionId() || !nativeTerminal(ctx) || !ctx.isIdle()
      || ctx.hasPendingMessages() || compacting || replying) return;
    const saved = active.read();
    if (saved.state !== 'open') {
      ctx.ui.notify(saved.state === 'held' ? `Saved question unavailable (${saved.reason}).` : 'No saved question is waiting.', 'info');
      return;
    }
    replying = true;
    const openedAt = revision;
    const leaf = ctx.sessionManager.getLeafId();
    try {
      const answer = await ctx.ui.input(`Answer Fight question ${saved.id}: ${displayText(saved.text)}`);
      if (answer === undefined || active !== store) return;
      if (openedAt !== revision || compacting || !ctx.isIdle() || ctx.hasPendingMessages() || leaf !== ctx.sessionManager.getLeafId()) {
        ctx.ui.notify('Answer not confirmed (session changed while the dialog was open). Reopen the saved question.', 'warning');
        return;
      }
      const replied = active.reply(saved.id, answer, replyOrigin);
      ctx.ui.notify(replied.state === 'answered' ? `Answer saved for ${saved.id}. No work was restarted.` :
        `Answer not confirmed (${replied.reason}).`, replied.state === 'answered' ? 'info' : 'warning');
    } finally {
      if (active === store) replying = false;
    }
  } });
}
