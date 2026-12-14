import { fileURLToPath } from 'node:url';
import type { ExtensionAPI, ExtensionContext } from '@earendil-works/pi-coding-agent';
import { auditPacket, runAuditTeam } from './audit-team.mjs';

const agentFile = fileURLToPath(new URL('../agents/fight-explorer.md', import.meta.url));

/** Only an operator command can start this read-only audit; there is no model-callable dispatcher */
export function installAuditTeam(pi: ExtensionAPI, admitted: (ctx: ExtensionContext) => boolean) {
  let active: AbortController | undefined, unresolved = false, closing = false;
  const cancel = () => active?.abort();
  pi.on('session_start', () => { closing = false; });
  pi.on('session_shutdown', () => { closing = true; cancel(); });
  pi.on('before_agent_start', cancel);
  pi.events.on('subagents:settings_changed', cancel);
  pi.registerCommand('fight-audit-runs', {
    description: 'Read an approved Audit Runs evidence packet: /fight-audit-runs team|single /absolute/packet.json (or cancel)',
    handler(args, ctx) {
      if (ctx.mode !== 'tui') return;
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
        ctx.ui.notify('Use /fight-audit-runs team|single /absolute/packet.json (or cancel).', 'warning');
        return;
      }
      const [, mode, path] = match;
      let packet;
      try { packet = auditPacket(path); }
      catch { ctx.ui.notify('Use a readable, regular Audit Runs JSON packet of at most 16 KiB. Check the documented format and limits.', 'warning'); return; }
      const controller = new AbortController();
      active = controller;
      const registry = (globalThis as Record<symbol, unknown>)[Symbol.for('pi-subagents:manager')];
      ctx.ui.setStatus('fight-audit-runs', `Audit Runs (${mode}) · /fight-audit-runs cancel`);
      void runAuditTeam({ packet, mode, registry, agentFile, pi, ctx, signal: controller.signal }).then(result => {
        unresolved = result.calls.some(call => call.status === 'settlement-unconfirmed' || call.status === 'record-unavailable');
        if (closing) return;
        const { report, review, scope, coverage, usage, calls, elapsedMs, interrupted } = result;
        const lines = coverage.map(item => `- ${item.question}: ${item.status ?? 'assigned to single auditor'} (${item.refs.join(', ')})` +
          (item.invalidCitations ? `; ${item.invalidCitations} invalid citations removed` : '') +
          (item.gaps?.length ? `; gaps: ${item.gaps.join('; ')}` : ''));
        const routing = calls.map(call => `- ${call.role}: ${call.status}; configured ${call.configured}/${call.thinking}, observed ${call.observed ?? 'none'}`);
        pi.sendMessage({ customType: 'fight-audit-runs', display: true, details: result,
          content: `${report.text ?? 'No final synthesis. See partial coverage below.'}\n\nScope: ${scope}\n${lines.join('\n')}` +
            `\n\n${mode} audit${interrupted ? ' interrupted' : ''}: ${elapsedMs} ms; ${usage.requests} requests; ` +
            `${usage.observedTokens ?? 'unknown'} observed tokens from ${usage.samples}/${usage.requests} usage samples; ` +
            `estimated cost ${usage.observedEstimatedUsd === null ? 'unknown' : `$${usage.observedEstimatedUsd.toFixed(6)}`}.\n${routing.join('\n')}` +
            (review?.text ? `\n\nCitation review:\n${review.text}` : '') }, { triggerTurn: false });
      }).catch(error => {
        if (!closing) ctx.ui.notify(`${error instanceof Error ? error.message : 'Audit unavailable'} The ordinary single-auditor skill remains available.`, 'warning');
      }).finally(() => {
        active = undefined;
        if (!closing) ctx.ui.setStatus('fight-audit-runs', undefined);
      });
    },
  });
}
