import { SettingsManager, type ExtensionAPI, type ExtensionContext } from '@earendil-works/pi-coding-agent';
import { evaluateTiming, resolveTimingProfile, timingNotice } from './compaction-timing.mjs';

const statusKey = 'fight-compaction';

/** Report context pressure without starting, replacing or cancelling native compaction */
export function installCompactionStatus(pi: ExtensionAPI) {
  let displayed: string | undefined;
  let outcome: string | undefined;

  function notice(ctx: ExtensionContext) {
    const { model } = ctx;
    let native;
    try {
      native = SettingsManager.inMemory(pi.getSettings()).getCompactionSettings(model);
    } catch {
      return;
    }
    const usage = ctx.getContextUsage();
    if (!usage || usage.contextWindow !== model?.contextWindow) return;
    const profile = resolveTimingProfile(model, native);
    const leaf = ctx.sessionManager.getLeafId();
    return timingNotice(profile, evaluateTiming(profile, {
      leaf, profile: profile.id, kind: 'estimated', tokens: usage.tokens,
    }, leaf));
  }

  function display(ctx: ExtensionContext, message = outcome ?? notice(ctx)) {
    if (!ctx.hasUI || message === displayed) return;
    displayed = message;
    ctx.ui.setStatus(statusKey, message);
  }

  pi.on('session_start', (_event, ctx) => {
    displayed = outcome = undefined;
    display(ctx);
  });
  pi.on('model_select', (_event, ctx) => { display(ctx); });
  pi.on('turn_end', (_event, ctx) => { display(ctx); });
  pi.on('before_agent_start', (event, ctx) => {
    const message = outcome ?? notice(ctx);
    display(ctx, message);
    if (message) return { systemPrompt: `${event.systemPrompt}\n\nFight compaction: ${message}` };
  });
  pi.on('session_compact', (_event, ctx) => {
    outcome = undefined;
    display(ctx);
  });
  pi.on('session_compact_failed', (event, ctx) => {
    outcome = `Pi compaction ${event.aborted ? 'was cancelled' : 'failed'}. No checkpoint was saved by this attempt; Pi may continue.`;
    display(ctx);
  });
}
