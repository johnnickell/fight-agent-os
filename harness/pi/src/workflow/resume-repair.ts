import { createHash } from 'node:crypto';
import { closeSync, fstatSync, openSync, readSync, statSync } from 'node:fs';
import { realpath, stat } from 'node:fs/promises';
import { isAbsolute, relative, resolve, sep } from 'node:path';
import type { ExtensionAPI, ExtensionContext } from '@earendil-works/pi-coding-agent';
import { Type } from 'typebox';

const entryType = 'fight-resume-repair-v1';
const maxFiles = 3;
const maxFileBytes = 64 * 1024;
const maxEvidenceBytes = 12 * 1024;
const maxSessionBytes = 4 * 1024 * 1024;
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
  const stored = sessionFileInfo(ctx);
  if (!stored) return {};
  const seen = new Set<string>();
  let last: 'spent' | 'retry' | undefined;
  const grounds = new Set<string>();
  // Pi skips malformed lines. Account for every stored byte using only its already-loaded entries.
  let bytes = lineBytes(manager.getHeader());
  for (const entry of manager.getEntries()) {
    bytes += lineBytes(entry);
    if (bytes > maxSessionBytes || typeof entry.id !== 'string' || seen.has(entry.id) || (entry.parentId !== null && !seen.has(entry.parentId))) return { corrupt: true };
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
  if (bytes !== stored.size) return { corrupt: true };
  return { last, grounds, stored };
}

const lineBytes = (entry: unknown) => Buffer.byteLength(JSON.stringify(entry)) + 1;

function sessionFileInfo(ctx: ExtensionContext) {
  try {
    const path = ctx.sessionManager.getSessionFile();
    if (!path || !ctx.sessionManager.getHeader()) return;
    const info = statSync(path);
    if (info.isFile() && info.size <= maxSessionBytes) return info;
  } catch { /* Native persistence cannot be established. */ }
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
  const append = (ctx: ExtensionContext, stored: NonNullable<ReturnType<typeof sessionFileInfo>>, state: 'spent' | 'retry', grounds?: string) => {
    try {
      pi.appendEntry(entryType, { session: ctx.sessionManager.getSessionId(), state, ...(grounds ? { grounds } : {}) });
      const entry = ctx.sessionManager.getEntry(ctx.sessionManager.getLeafId() ?? '');
      if (entry?.type === 'custom' && entry.customType === entryType && entry.data?.state === state) {
        const expected = Buffer.from(`${JSON.stringify(entry)}\n`);
        const fd = openSync(ctx.sessionManager.getSessionFile()!, 'r');
        try {
          const after = fstatSync(fd);
          const tail = Buffer.alloc(expected.length);
          if (after.dev === stored.dev && after.ino === stored.ino && after.size <= maxSessionBytes
            && after.size === stored.size + expected.length
            && readSync(fd, tail, 0, tail.length, stored.size) === tail.length && tail.equals(expected)) return true;
        } finally { closeSync(fd); }
      }
    } catch { /* Keep the session held after any uncertain append. */ }
    appendFailed = true;
    return false;
  };

  pi.registerCommand('fight-retry-repair', {
    description: 'Open one more resume repair pass after the operator supplies new grounds',
    handler: async (args, ctx) => {
      if (!operator(ctx)) return;
      const unavailable = hold(ctx);
      if (unavailable) { ctx.ui.notify(`Resume repair held: ${unavailable}`, 'warning'); return; }
      const prior = repairHistory(ctx);
      const reason = args.trim();
      if (!prior.stored || prior.last !== 'spent' || !reason || reason.length > 400 || prior.grounds?.has(digest(reason))) {
        ctx.ui.notify('No pass opened. A spent pass and new grounds from its owner are required; corrupt history cannot be retried.', 'warning');
        return;
      }
      if (!append(ctx, prior.stored, 'retry', digest(reason))) {
        ctx.ui.notify('Resume repair held: repair-persistence-failed', 'warning');
        return;
      }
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
      const deadline = performance.now() + timeoutMs;
      const unavailable = hold(ctx);
      if (unavailable) return held(unavailable);
      if (!continuation) return held('resume-or-compaction-required');
      if (!question.trim()) return held('required-fact-not-identified');
      const prior = repairHistory(ctx);
      if (!prior.stored) return held(prior.corrupt ? 'repair-history-corrupt' : 'repair-persistence-unavailable');
      if (prior.last === 'spent') return held('repair-pass-spent');
      if (signal?.aborted) return held('repair-interrupted');
      if (typeof ctx.executeTool !== 'function') return held('native-nested-tools-unavailable');
      const selected = admission(ctx)!;
      if (!append(ctx, prior.stored, 'spent')) return held('repair-persistence-failed');

      const timeout = new AbortController();
      const timer = setTimeout(() => timeout.abort(), Math.max(0, Math.ceil(deadline - performance.now())));
      const bounded = signal ? AbortSignal.any([signal, timeout.signal]) : timeout.signal;
      const abortReason = () => timeout.signal.aborted || performance.now() >= deadline ? 'repair-time-limit' : 'repair-interrupted';
      const check = () => {
        if (bounded.aborted || performance.now() >= deadline) throw new Error(abortReason());
        if (admission(ctx) !== selected) throw new Error('workflow-changed');
      };
      let filesAttempted = 0;
      let bytes = 0;
      const repair = async () => {
        const observed = new Map<string, Awaited<ReturnType<typeof locate>>>();
        const evidence = [];
        check();
        const root = await realpath(selected);
        for (const source of sources) {
          check();
          const before = await locate(root, source.path);
          check();
          if ([...observed.values()].some(item => item.absolute === before.absolute)) return held('duplicate-source', filesAttempted);
          observed.set(source.path, before);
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
          evidence.push({ ...source, resolvedPath: relative(root, path), sourceVersion: digest(before.identity),
            evidenceSha256: digest(block.text), text: block.text });
        }
        const currentRoot = await realpath(selected);
        const stable = currentRoot === root && (await Promise.all([...observed].map(async ([path, before]) => {
          const current = await locate(root, path);
          return current.absolute === before.absolute && current.identity === before.identity;
        }))).every(Boolean);
        check();
        if (!stable) return held('source-changed-during-pass', filesAttempted);
        const text = JSON.stringify({ state: 'evidence-only', evidence,
          next: 'Revalidate current scope, authority, exact pending questions, operation owners and evidence before dependent work.' });
        if (Buffer.byteLength(text) > maxEvidenceBytes) return held('evidence-byte-limit', filesAttempted);
        check();
        return { content: [{ type: 'text' as const, text }], details: { state: 'evidence-only', filesAttempted, bytes } };
      };
      const onAbort = Promise.withResolvers<ReturnType<typeof held>>();
      const stop = () => onAbort.resolve(held(abortReason(), filesAttempted));
      bounded.addEventListener('abort', stop, { once: true });
      try {
        return await Promise.race([repair(), onAbort.promise]);
      } catch (error) {
        const code = error instanceof Error ? error.message : '';
        return held(['outside-checkout', 'not-a-regular-file', 'source-byte-limit', 'repair-time-limit', 'repair-interrupted', 'workflow-changed'].includes(code)
          ? code : 'source-inaccessible-or-missing', filesAttempted);
      } finally {
        clearTimeout(timer);
        bounded.removeEventListener('abort', stop);
      }
    },
  });
}
