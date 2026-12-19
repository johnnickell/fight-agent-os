import { dirname } from 'node:path';
import { SessionManager, type ExtensionAPI, type ExtensionContext, type AgentToolUpdateCallback } from '@earendil-works/pi-coding-agent';
import { Type } from 'typebox';
import { continueStage, runStage, type StageOptions, type StageOutcome, type StageRequest } from './build/stages.mjs';
import { isSdkSession } from './build/authority.mjs';
import { attemptEntry, correctionType, repairAllowance, repairCorrection } from './build/history.mjs';
import { buildTaskDir, claimBuild } from './build/repair-owner.mjs';
import { stageRole } from './stage-roles.mjs';
import { inChildSessionContext } from '../vendor/pi-subagents/src/child-context.ts';

/** Execute fresh role owners for an explicitly selected Build or Sync coordinator */
export default function installBuildStages(pi: ExtensionAPI) {
  let running = false;
  pi.registerCommand('fight-repair-limit', {
    description: 'Raise the total repair allowance in its owning Build session: /fight-repair-limit TASK-NNNNN TOTAL',
    handler: async (args, ctx) => {
      const match = /^(TASK-\d{5})\s+(\d+)$/.exec(args.trim());
      try {
        if (!match) throw new Error('Usage: /fight-repair-limit TASK-NNNNN TOTAL (a positive whole number)');
        if (running) throw new Error('Wait for the active stage before recording a new repair limit.');
        const approval = repairAllowance(ctx, match[1], Number(match[2]));
        const last = ctx.sessionManager.getEntries().findLast(entry => attemptEntry(entry) &&
          entry.type === 'custom' && entry.data?.task === approval.task && entry.data?.workflow === 'build');
        const context = last?.type === 'custom' && (last.data as { context?: string }).context;
        if (!context) throw new Error('build-repair-history-required');
        claimBuild(buildTaskDir(ctx.cwd, approval.task), ctx.sessionManager.getSessionId(), dirname(context));
        pi.appendEntry('fight-build-repair-allowance-v1', approval);
        ctx.ui.setStatus('fight-build-resume', `${approval.task}: ${approval.repairsUsed} used, ${approval.limit} approved, ${approval.limit - approval.repairsUsed} available`);
        ctx.ui.notify(`${approval.task}: ${approval.repairsUsed} repairs used. Approved total ${approval.limit}; ${approval.limit - approval.repairsUsed} available. No repair started.`, 'info');
      } catch (error) {
        let message = error instanceof Error ? error.message : 'Repair allowance unavailable';
        if (message === 'build-repair-limit-invalid') {
          message = 'Enter a larger positive whole number that Pi can store exactly.';
        }
        if (message === 'build-repair-checkout-required') {
          message = 'No new approval recorded. Verify the original registered Build checkout and repository before retrying.';
        }
        if (message === 'build-repair-candidate-changed') {
          message = 'No new approval recorded. The checkout must be on the Build’s recorded branch and commit before increasing this total.';
        }
        if (message === 'build-repair-admission-held') {
          message = `No new approval recorded. Use /skill:build ${match?.[1]} to check the refused stage's prerequisite. A different stage or a higher limit does not resolve the refusal.`;
        }
        if (message === 'build-repair-review-required' || message === 'build-repair-review-retry') {
          const action = message === 'build-repair-review-retry' ? 'Retry' : 'Run';
          message = `No new approval recorded. ${action} independent Review of the current candidate on the Build branch, using the last stage’s repair total and unchanged usage. Once Review binds and settles, enter /fight-repair-limit again.`;
        }
        if (message === 'build-repair-history-required') message = 'No new approval recorded. The requested Build has no matching settled attempt in this history.';
        ctx.ui.notify(message, 'warning');
      }
    },
  });
  pi.registerCommand('fight-repair-correct', {
    description: 'Correct a proven legacy implementation debit: /fight-repair-correct TASK-NNNNN ATTEMPT REASON',
    handler: async (args, ctx) => {
      try {
        const match = /^(TASK-\d{5})[ \t]+([\w-]+)[ \t]+(.+)$/.exec(args.trim());
        if (!match) throw new Error('Usage: /fight-repair-correct TASK-NNNNN ATTEMPT REASON (attempt directory name and evidence-backed reason)');
        if (running || !ctx.isIdle()) throw new Error('Wait for the active stage before correcting repair usage.');
        const [, task, attempt, reason] = match;
        const correction = repairCorrection(ctx, task, attempt, reason);
        const taskDir = buildTaskDir(ctx.cwd, task);
        if (dirname(correction.run) !== taskDir) throw new Error('Open the original Build from its own repository.');
        claimBuild(taskDir, ctx.sessionManager.getSessionId(), correction.run);
        pi.appendEntry(correctionType, correction.data);
        const { repairsUsed: used, repairLimit: limit } = correction.data;
        const counts = `${used} used, ${limit} approved, ${limit - used} available`;
        ctx.ui.setStatus('fight-build-resume', `${task}: ${counts}`);
        ctx.ui.notify(`${task}: corrected ${attempt}. ${counts}. No stage started.`, 'info');
      } catch (error) {
        ctx.ui.notify(error instanceof Error ? error.message : 'Repair correction unavailable', 'warning');
      }
    },
  });
  const shutdown = new Set<() => void>();
  pi.events.on('subagents:settings_changed', () => { for (const cancel of shutdown) cancel(); });
  pi.on('session_shutdown', () => {
    for (const cancel of shutdown) cancel(); shutdown.clear();
  });
  const executeStage = async (task: string, showAccounting: boolean, signal: AbortSignal | undefined,
    update: AgentToolUpdateCallback<unknown> | undefined, ctx: ExtensionContext, run: (options: StageOptions) => Promise<StageOutcome>) => {
    if (running) throw new Error('A Build or Sync stage is still running.');
    if (isSdkSession(ctx.sessionManager) || inChildSessionContext()) throw new Error('stage-sdk-worker-cannot-dispatch');
    running = true;
    try {
      const directory = ctx.sessionManager.getSessionDir();
      const outcome = await run({ registry: (globalThis as Record<symbol, unknown>)[Symbol.for('pi-subagents:manager')], signal,
        findSession: (cwd, id) => SessionManager.findById(cwd, id, directory) ?? SessionManager.findById(cwd, id),
        dispatched(identity: unknown) {
          pi.appendEntry('fight-build-sdk-attempt-v1', { ...(identity as object), executionSettled: false });
        },
        onShutdown(cancel: () => void) { shutdown.add(cancel); return () => shutdown.delete(cancel); },
        progress(value: unknown) { update?.({ content: [{ type: 'text', text: JSON.stringify(value) }], details: value }); },
      });
      pi.appendEntry('fight-build-sdk-attempt-v1', outcome);
      if (showAccounting && ctx.hasUI) {
        const { repairsUsed, repairLimit } = outcome;
        ctx.ui.setStatus('fight-build-resume', `${task}: ${repairsUsed} used, ${repairLimit} approved, ${repairLimit - repairsUsed} available`);
      }
      return { content: [{ type: 'text' as const, text: JSON.stringify(outcome) }], details: outcome,
        isError: !outcome.admitted || outcome.state !== 'completed' || !!outcome.reason || !outcome.executionSettled };
    } finally { running = false; }
  };
  pi.registerTool({ name: 'fight_build_continue_stage', label: 'Continue a refused Build stage', defaultActive: !inChildSessionContext(),
    description: 'For an already authorized Build in its owning session, recheck one settled extension, report identity or backup refusal and continue the exact assignment once if corrected. Use the original attempt path. No worker starts while proof is missing. Do not call again after a new refusal; route the missing prerequisite to its owner. Neither this tool nor a restart claim authorizes new effects.',
    parameters: Type.Object({ task: Type.String({ pattern: '^TASK-\\d{5}$' }), attempt: Type.String() }, { additionalProperties: false }),
    executionMode: 'sequential',
    execute(_id, refused, signal, update, ctx) {
      return executeStage(refused.task, true, signal, update, ctx, options => continueStage(pi, ctx, refused, options));
    },
  });
  pi.registerTool({ name: 'fight_build_stage', label: 'Build or Sync stage (SDK)', defaultActive: !inChildSessionContext(),
    description: 'Run one Work, Review, QA or Land stage on a verified TASK. Reviewer dispatch runs independent Standards and Spec workers concurrently; supply reviewBase (exact comparison commit). For standalone TASK Review set standaloneReview. Retry an incomplete pair on the same subject to reuse its intact pass; use reviewRetry only to challenge named findings in one pass. Include sync only for accepted integration or updating the same PR. SDK workers cannot dispatch nested stages. Read canonical reports; execution does not establish acceptance.',
    prepareArguments(args) {
      const input = args as { role?: unknown };
      return { ...input, role: stageRole(input?.role) ?? input?.role } as StageRequest;
    },
    parameters: Type.Object({ task: Type.String({ pattern: '^TASK-\\d{5}$' }),
      role: Type.Union([Type.Literal('engineer'), Type.Literal('reviewer'), Type.Literal('qa'), Type.Literal('land')]),
      checkout: Type.String(), base: Type.String(), branch: Type.String(), context: Type.String(), record: Type.String(),
      head: Type.String({ pattern: '^[a-f0-9]{40}$' }), attempt: Type.String(),
      publicationBase: Type.Optional(Type.String({ description: 'Target-policy base branch, independently resolved before first GitHub-backed Build Land' })),
      provider: Type.String(), model: Type.String(), thinking: Type.String(), timeout: Type.Integer({ minimum: 1, maximum: 21600 }),
      reviewBase: Type.Optional(Type.String({ pattern: '^[a-f0-9]{40}$' })),
      standaloneReview: Type.Optional(Type.Boolean()),
      reviewRetry: Type.Optional(Type.Object({ pass: Type.Union([Type.Literal('standards'), Type.Literal('spec')]),
        findings: Type.String({ minLength: 1, maxLength: 8192 }) }, { additionalProperties: false })),
      sync: Type.Optional(Type.Object({ pr: Type.String(), baseBranch: Type.String(), baseHead: Type.String(),
        publishedHead: Type.String() }, { additionalProperties: false })),
      repair: Type.Boolean(), repairsUsed: Type.Integer({ minimum: 0 }), repairLimit: Type.Integer({ minimum: 1 }),
    }, { additionalProperties: false }),
    executionMode: 'sequential',
    execute(_id, request, signal, update, ctx) {
      return executeStage(request.task, !request.sync && !request.standaloneReview, signal, update, ctx,
        options => runStage(pi, ctx, request, options));
    },
  });

}
