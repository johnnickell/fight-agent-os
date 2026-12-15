import { fileURLToPath } from 'node:url';
import type { ExtensionAPI, ExtensionContext } from '@earendil-works/pi-coding-agent';
import { matchesKey, replaceControlCharacters, stripTerminalSequences, Text, truncateToWidth } from '@earendil-works/pi-tui';
import { auditPacket, runAuditTeam } from './audit-team.mjs';

const agentFile = fileURLToPath(new URL('../agents/fight-explorer.md', import.meta.url));
const reportType = 'fight-audit-runs';
const reopen = 'Reopen with /fight-audit-runs show';
const terminalText = (text: string) => stripTerminalSequences(text).split('\n').map(replaceControlCharacters).join('\n');
type AuditResult = Awaited<ReturnType<typeof runAuditTeam>>;
type SavedReport = { content: string; result: AuditResult };

function reportContent(result: AuditResult) {
  const { mode, report, review, scope, coverage, usage, calls, elapsedMs, interrupted } = result;
  const lines = coverage.map(item => `- ${item.question}: ${item.status ?? 'assigned to single auditor'} (${item.refs.join(', ')})` +
    (item.invalidCitations ? `; ${item.invalidCitations} invalid citations removed` : '') +
    (item.gaps?.length ? `; gaps: ${item.gaps.join('; ')}` : ''));
  const routing = calls.map(call => `- ${call.role}: ${call.status}; configured ${call.configured}/${call.thinking}, observed ${call.observed ?? 'none'}`);
  const observations = !report.text && coverage.flatMap(item => (item.observations ?? [])
    .map(({ ref, claim }) => `- Explorer ${item.assignment} [${ref}]: ${claim}`));
  return `${report.text ?? 'No final synthesis. See partial coverage below.'}\n\nScope: ${scope}\n${lines.join('\n')}` +
    (observations && observations.length ? `\n\nUnreconciled explorer observations (citation labels checked; claims not accepted):\n${observations.join('\n')}` : '') +
    `\n\n${mode} audit${interrupted ? ' interrupted' : ''}: ${elapsedMs} ms; ${usage.requests} requests; ` +
    `${usage.observedTokens ?? 'unknown'} observed tokens from ${usage.samples}/${usage.requests} usage samples; ` +
    `estimated cost ${usage.observedEstimatedUsd === null ? 'unknown' : `$${usage.observedEstimatedUsd.toFixed(6)}`}.\n${routing.join('\n')}` +
    (review?.text ? `\n\nCitation review:\n${review.text}` : '');
}

async function showLastReport(ctx: ExtensionContext) {
  if (!ctx.isIdle()) { ctx.ui.notify('Wait for the parent turn to finish before opening a report.', 'warning'); return; }
  let content: string | undefined;
  for (const entry of ctx.sessionManager.getBranch().reverse()) {
    if (entry.type === 'custom' && entry.customType === reportType && typeof entry.data?.content === 'string') {
      content = entry.data.content;
      break;
    }
    if (entry.type === 'custom_message' && entry.customType === reportType && typeof entry.content === 'string') {
      content = entry.content;
      break;
    }
  }
  if (!content) { ctx.ui.notify('No saved Audit Runs report on this session branch.', 'warning'); return; }
  const text = new Text(terminalText(content), 1, 0);
  await ctx.ui.custom<void>((tui, theme, _keys, done) => {
    let offset = 0, pageSize = 1;
    return {
      render(width) {
        const lines = text.render(width);
        pageSize = Math.max(1, tui.terminal.rows - 10);
        offset = Math.max(0, Math.min(offset, lines.length - pageSize));
        const footer = `${offset + 1}–${Math.min(offset + pageSize, lines.length)}/${lines.length} · ↑/↓ scroll · PgUp/PgDn page · Esc close`;
        return [theme.fg('accent', truncateToWidth('Saved Audit Runs report', width)), ...lines.slice(offset, offset + pageSize),
          theme.fg('dim', truncateToWidth(footer, width))];
      },
      invalidate: () => text.invalidate(),
      handleInput(data) {
        if (matchesKey(data, 'escape')) { done(); return; }
        if (matchesKey(data, 'up')) offset--;
        else if (matchesKey(data, 'down')) offset++;
        else if (matchesKey(data, 'pageUp')) offset -= pageSize;
        else if (matchesKey(data, 'pageDown')) offset += pageSize;
        else return;
        tui.requestRender();
      },
    };
  });
}

/** Only an operator command can start this read-only audit; there is no model-callable dispatcher */
export function installAuditTeam(pi: ExtensionAPI, admitted: (ctx: ExtensionContext) => boolean) {
  let active: AbortController | undefined, unresolved = false, closing = false;
  const cancel = () => active?.abort();
  pi.on('session_start', () => { closing = false; });
  pi.on('session_shutdown', () => { closing = true; cancel(); });
  pi.on('before_agent_start', cancel);
  pi.events.on('subagents:settings_changed', cancel);
  pi.registerEntryRenderer<SavedReport>(reportType, entry => typeof entry.data?.content === 'string' ?
    new Text(`Audit Runs report\n\n${terminalText(entry.data.content)}\n\n${reopen}`, 1, 1) : undefined);
  pi.registerCommand(reportType, {
    description: 'Read an approved Audit Runs packet: team|single /absolute/packet.json, cancel, or show',
    async handler(args, ctx) {
      if (ctx.mode !== 'tui') return;
      if (args.trim() === 'show') { await showLastReport(ctx); return; }
      if (args.trim() === 'cancel') { cancel(); return; }
      if (!admitted(ctx) || !ctx.isIdle()) {
        ctx.ui.notify('Select Audit Runs in an idle native Pi session without a stage binding or deterministic policy. No audit started.', 'warning');
        return;
      }
      if (active || unresolved) {
        ctx.ui.notify('An audit is active or did not confirm settlement. Do not restart it until the original workers stop.', 'warning');
        return;
      }
      const match = /^(team|single)\s+(\/[^\r\n]+)$/.exec(args.trim());
      if (!match) {
        ctx.ui.notify('Use /fight-audit-runs team|single /absolute/packet.json, cancel, or show.', 'warning');
        return;
      }
      const [, mode, path] = match;
      let packet;
      try { packet = auditPacket(path); }
      catch { ctx.ui.notify('Use a readable, regular Audit Runs JSON packet of at most 16 KiB. Check the documented format and limits.', 'warning'); return; }
      const controller = new AbortController();
      const owner = ctx.sessionManager.getSessionId();
      const ownsSession = () => !closing && ctx.sessionManager.getSessionId() === owner;
      active = controller;
      const registry = (globalThis as Record<symbol, unknown>)[Symbol.for('pi-subagents:manager')];
      ctx.ui.setStatus('fight-audit-runs', `Audit Runs (${mode}) · /fight-audit-runs cancel`);
      void runAuditTeam({ packet, mode, registry, agentFile, pi, ctx, signal: controller.signal }).then(result => {
        unresolved = result.calls.some(call => call.status === 'settlement-unconfirmed' || call.status === 'record-unavailable');
        if (!ownsSession()) return;
        pi.appendEntry<SavedReport>(reportType, { content: reportContent(result), result });
      }).catch(error => {
        if (ownsSession()) ctx.ui.notify(`${error instanceof Error ? error.message : 'Audit unavailable'} The ordinary single-auditor skill remains available.`, 'warning');
      }).finally(() => {
        active = undefined;
        if (ownsSession()) ctx.ui.setStatus(reportType, undefined);
      });
    },
  });
}
