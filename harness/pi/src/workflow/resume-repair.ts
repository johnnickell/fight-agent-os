import { createHash } from 'node:crypto';
import { realpath, stat } from 'node:fs/promises';
import { isAbsolute, relative, resolve, sep } from 'node:path';
import type { ExtensionAPI, ExtensionContext } from '@earendil-works/pi-coding-agent';
import { Type } from 'typebox';

const entryType = 'fight-resume-repair-v1';
const maxFiles = 3;
const maxFileBytes = 64 * 1024;
const maxEvidenceBytes = 12 * 1024;
const timeoutMs = 10_000;
const pathname = Type.String({ minLength: 1, maxLength: 512 });
const parameters = Type.Object({
  question: Type.String({ minLength: 1, maxLength: 400, description: 'The one missing required fact or changed evidence to resolve; no secrets' }),
  sources: Type.Array(Type.Union([
    Type.Object({ path: pathname, offset: Type.Integer({ minimum: 1 }), limit: Type.Integer({ minimum: 1, maximum: 80 }) }, { additionalProperties: false }),
    Type.Object({ path: pathname, literal: Type.String({ minLength: 1, maxLength: 120 }) }, { additionalProperties: false }),
  ]), { minItems: 1, maxItems: maxFiles }),
}, { additionalProperties: false });

const digest = (text: string) => createHash('sha256').update(text, 'utf8').digest('hex');

function repairHistory(ctx: ExtensionContext) {
  const manager = ctx.sessionManager;
  const session = manager.getSessionId();
  const entries = manager.getEntries();
  // Pi skips unparseable JSONL records. A broken parent link is not a fresh allowance.
  const seen = new Set<string>();
  let last: 'spent' | 'retry' | undefined;
  const grounds = new Set<string>();
  for (const entry of entries) {
    if (typeof entry.id !== 'string' || seen.has(entry.id) || (entry.parentId !== null && !seen.has(entry.parentId))) return { corrupt: true };
    seen.add(entry.id);
    if (entry.type !== 'custom' || entry.customType !== entryType) continue;
    const data = entry.data;
    if (data?.session !== session || (data.state !== 'spent' && data.state !== 'retry')) return { corrupt: true };
    if (data.state === 'retry') {
      if (last !== 'spent' || typeof data.grounds !== 'string' || !/^[a-f0-9]{64}$/.test(data.grounds) || grounds.has(data.grounds)) return { corrupt: true };
      grounds.add(data.grounds);
    } else if (last === 'spent') return { corrupt: true };
    last = data.state;
  }
  return { last, grounds };
}

function requireWithin(root: string, path: string) {
  const within = relative(root, path);
  if (!within || isAbsolute(within) || within === '..' || within.startsWith(`..${sep}`)) throw new Error('outside-checkout');
}

async function locate(root: string, path: string) {
  const target = resolve(root, path);
  requireWithin(root, target);
  const absolute = await realpath(target);
  requireWithin(root, absolute);
  const info = await stat(absolute, { bigint: true });
  if (!info.isFile()) throw new Error('not-a-regular-file');
  if (info.size > maxFileBytes) throw new Error('source-byte-limit');
  return { absolute, identity: `${info.dev}:${info.ino}:${info.size}:${info.mtimeNs}:${info.ctimeNs}` };
}

/** Use Pi's permission-checked tools and consume the allowance before the first read */
export function installResumeRepair(pi: ExtensionAPI, admission: (ctx: ExtensionContext) => string | undefined,
  operator: (ctx: ExtensionContext) => boolean) {
  let continuation = false;
  let appendFailed = false;
  pi.on('session_start', (event, ctx) => {
    appendFailed = false;
    continuation = event.reason !== 'new' && ctx.sessionManager.getBranch().some(entry =>
      entry.type === 'compaction' || (entry.type === 'message' && entry.message.role === 'assistant'));
  });
  pi.on('session_compact', () => { continuation = true; });

  const hold = (ctx: ExtensionContext) => {
    if (!ctx.sessionManager.getSessionFile()) return 'persistent-session-required';
    if (ctx.sessionManager.getHeader()?.parentSession) return 'original-session-required';
    if (!admission(ctx)) return 'workflow-unavailable';
    if (appendFailed) return 'repair-persistence-failed';
  };
  const append = (ctx: ExtensionContext, state: 'spent' | 'retry', grounds?: string) => {
    try { pi.appendEntry(entryType, { session: ctx.sessionManager.getSessionId(), state, ...(grounds ? { grounds } : {}) }); }
    catch { appendFailed = true; throw new Error('repair-persistence-failed'); }
  };

  pi.registerCommand('fight-retry-repair', {
    description: 'Open one more resume repair pass after the operator supplies new grounds',
    handler: async (args, ctx) => {
      if (!operator(ctx)) return;
      const unavailable = hold(ctx);
      if (unavailable) { ctx.ui.notify(`Resume repair held: ${unavailable}`, 'warning'); return; }
      const prior = repairHistory(ctx);
      const reason = args.trim();
      if (prior.corrupt || prior.last !== 'spent' || !reason || reason.length > 400 || prior.grounds?.has(digest(reason))) {
        ctx.ui.notify('No pass opened. A spent pass and new grounds from its owner are required; corrupt history cannot be retried.', 'warning');
        return;
      }
      try { append(ctx, 'retry', digest(reason)); }
      catch { ctx.ui.notify('Resume repair held: repair-persistence-failed', 'warning'); return; }
      ctx.ui.notify('One pass available. Tell the agent what changed. No workflow authority changed.', 'info');
    },
  });

  pi.registerTool({ name: 'fight_resume_repair', label: 'Recover resume evidence',
    description: 'Spend one resume repair pass on a missing fact or changed supporting evidence using exact authorized sources in the selected checkout. Does not validate authority, answer pending questions, or replay effects.',
    parameters,
    reachesTools: () => ['read', 'grep'],
    async execute(_id, { question, sources }, signal, _update, ctx) {
      const held = (reason: string, filesAttempted = 0) => ({
        content: [{ type: 'text' as const, text: `Resume repair held: ${reason}. Keep dependent work paused.` }],
        details: { state: 'held', reason, filesAttempted },
      });
      const unavailable = hold(ctx);
      if (unavailable) return held(unavailable);
      if (!continuation) return held('resume-or-compaction-required');
      if (!question.trim()) return held('required-fact-not-identified');
      const prior = repairHistory(ctx);
      if (prior.corrupt) return held('repair-history-corrupt');
      if (prior.last === 'spent') return held('repair-pass-spent');
      if (signal?.aborted) return held('repair-interrupted');
      if (typeof ctx.executeTool !== 'function') return held('native-nested-tools-unavailable');
      const selected = admission(ctx)!;
      try { append(ctx, 'spent'); } catch { return held('repair-persistence-failed'); }

      const timeout = AbortSignal.timeout(timeoutMs);
      const bounded = signal ? AbortSignal.any([signal, timeout]) : timeout;
      const check = () => {
        if (bounded.aborted) throw new Error(timeout.aborted ? 'repair-time-limit' : 'repair-interrupted');
        if (admission(ctx) !== selected) throw new Error('workflow-changed');
      };
      let filesAttempted = 0;
      let bytes = 0;
      const evidence = [];
      const paths = new Set<string>();
      try {
        check();
        const root = await realpath(selected);
        for (const source of sources) {
          check();
          const before = await locate(root, source.path);
          check();
          if (paths.has(before.absolute)) return held('duplicate-source', filesAttempted);
          paths.add(before.absolute);
          const path = before.absolute;
          filesAttempted++;
          const result = 'literal' in source
            ? await ctx.executeTool('grep', { path, pattern: source.literal, literal: true, limit: 8 }, { signal: bounded })
            : await ctx.executeTool('read', { path, offset: source.offset, limit: source.limit }, { signal: bounded });
          check();
          if (result.isError) return held('native-source-denied-or-unavailable', filesAttempted);
          const { content, details } = result.result;
          const block = content[0];
          if (content.length !== 1 || block?.type !== 'text' || !block.text.trim() || /[\0\uFFFD]/u.test(block.text)
            || (details && typeof details === 'object' && ['truncation', 'linesTruncated', 'matchLimitReached'].some(key => key in details))
            || ('literal' in source && block.text === 'No matches found')) return held('source-incomplete-or-invalid', filesAttempted);
          bytes += Buffer.byteLength(block.text);
          if (bytes > maxEvidenceBytes) return held('evidence-byte-limit', filesAttempted);
          const after = await locate(root, source.path);
          if (after.absolute !== before.absolute || after.identity !== before.identity) return held('source-changed-during-read', filesAttempted);
          check();
          evidence.push({ ...source, path: relative(root, path), evidenceSha256: digest(block.text), text: block.text });
        }
      } catch (error) {
        const code = error instanceof Error ? error.message : '';
        return held(['outside-checkout', 'not-a-regular-file', 'source-byte-limit', 'repair-time-limit', 'repair-interrupted', 'workflow-changed'].includes(code)
          ? code : 'source-inaccessible-or-missing', filesAttempted);
      }
      return {
        content: [{ type: 'text' as const, text: JSON.stringify({ state: 'evidence-only', evidence,
          next: 'Revalidate current scope, authority, exact pending questions, operation owners and evidence before dependent work.' }) }],
        details: { state: 'evidence-only', filesAttempted, bytes },
      };
    },
  });
}
