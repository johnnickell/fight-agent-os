import { dirname } from 'node:path';
import type { ExtensionAPI } from '@earendil-works/pi-coding-agent';
import { Type } from 'typebox';
import { runStage, type StageRequest } from './build/stages.mjs';
import { isSdkSession, sessionWorkflow } from './build/authority.mjs';
import { attemptEntry, repairAllowance, settledRepairCounts } from './build/history.mjs';
import { completedLand } from './build/publication.mjs';
import { buildTaskDir, claimBuild, ownsBuild } from './build/repair-owner.mjs';
import { stageRole } from './stage-roles.mjs';

/** Execute fresh role owners for an explicitly selected Build or Sync coordinator */
export default function installBuildStages(pi: ExtensionAPI) {
  let running = false, unresolved = false;
  pi.on('session_start', (_event, ctx) => {
    const prior = [...ctx.sessionManager.getEntries()].reverse().find(entry =>
      entry.type === 'custom' && entry.customType === 'fight-build-sdk-attempt-v1');
    unresolved = prior?.type === 'custom' && (prior.data as { executionSettled?: boolean })?.executionSettled !== true;
  });
  pi.registerCommand('fight-repair-limit', {
    description: 'Raise the total repair allowance in its owning Build session: /fight-repair-limit TASK-NNNNN TOTAL',
    handler: async (args, ctx) => {
      const match = /^(TASK-\d{5})\s+(\d+)$/.exec(args.trim());
      try {
        if (!match) throw new Error('Usage: /fight-repair-limit TASK-NNNNN TOTAL (a positive whole number)');
        if (running || unresolved) throw new Error('Settle the current stage before changing the repair limit.');
        const approval = repairAllowance(ctx, match[1], Number(match[2]));
        const last = ctx.sessionManager.getEntries().findLast(entry => attemptEntry(entry) &&
          entry.type === 'custom' && (entry.data as { task?: string })?.task === approval.task);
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
        if (match && ['build-repair-operator-required', 'build-repair-history-required'].includes(message)) {
          message = `No new approval recorded. In an interactive Pi terminal in the same repository, enter /skill:build ${match[1]} to recover its owning Build. Then retry /fight-repair-limit if needed.`;
        }
        ctx.ui.notify(message, 'warning');
      }
    },
  });
  const shutdown = new Set<() => void>();
  pi.events.on('subagents:settings_changed', () => { for (const cancel of shutdown) cancel(); });
  pi.on('session_shutdown', () => {
    for (const cancel of shutdown) cancel(); shutdown.clear();
  });
  pi.registerTool({ name: 'fight_build_stage', label: 'Build or Sync stage (SDK)', defaultActive: false,
    description: 'Execute one fresh Work/Review/QA/Land owner through the bundled engine. Build assigns all four roles. Sync assigns accepted integration and same-PR Land only. Requires coordinator authority for the TASK and verified checkout. SDK subordinates cannot dispatch. No scheduler, fallback or acceptance; inspect canonical reports and original repair ledger before advancement.',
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
      sync: Type.Optional(Type.Object({ pr: Type.String(), baseBranch: Type.String(), baseHead: Type.String(),
        publishedHead: Type.String() }, { additionalProperties: false })),
      repair: Type.Boolean(), repairsUsed: Type.Integer({ minimum: 0 }), repairLimit: Type.Integer({ minimum: 1 }),
    }, { additionalProperties: false }),
    executionMode: 'sequential',
    async execute(_id, request, signal, update, ctx) {
      if (running) throw new Error('A Build or Sync stage is still running.');
      if (unresolved) throw new Error('Reconcile the existing SDK stage attempt with its owning Pi session before any replacement. For Land after verified cleanup, follow the original host exit procedure in harness/pi/SUBAGENTS.md.');
      const selected = sessionWorkflow(ctx.sessionManager);
      if (ctx.mode === 'tui' && selected?.skill === 'build' && selected.launcher === null && !isSdkSession(ctx.sessionManager) &&
          /^TASK-\d{5}$/.test(request.task)) {
        const taskDir = buildTaskDir(ctx.cwd, request.task), parent = ctx.sessionManager.getSessionId();
        if (!ownsBuild(taskDir, parent)) throw new Error(`Select /skill:build ${request.task} in this repository to acquire its native Build lock before dispatch.`);
        if (!ownsBuild(taskDir, parent, dirname(request.context))) throw new Error('Stage must use the run bound to the native Build lock.');
      }
      running = true;
      try {
        const outcome = await runStage(pi, ctx, request, { registry: (globalThis as Record<symbol, unknown>)[Symbol.for('pi-subagents:manager')], signal,
          dispatched(identity: unknown) {
            unresolved = true;
            pi.appendEntry('fight-build-sdk-attempt-v1', { ...(identity as object), executionSettled: false });
          },
          onShutdown(cancel: () => void) { shutdown.add(cancel); return () => shutdown.delete(cancel); },
          progress(value: unknown) { update?.({ content: [{ type: 'text', text: JSON.stringify(value) }], details: value }); },
        });
        unresolved = outcome.executionSettled !== true;
        pi.appendEntry('fight-build-sdk-attempt-v1', outcome);
        if (selected?.skill === 'build' && ctx.mode === 'tui') {
          ctx.ui.setStatus('fight-build-resume', `${request.task}: ${request.repairsUsed} used, ${request.repairLimit} approved, ${request.repairLimit - request.repairsUsed} available`);
        }
        return { content: [{ type: 'text', text: JSON.stringify(outcome) }], details: outcome,
          isError: !outcome.admitted || outcome.state !== 'completed' || !!outcome.reason || !outcome.executionSettled };
      } finally { running = false; }
    },
  });
  pi.on('before_agent_start', (event, ctx) => {
    const manager = ctx.sessionManager, workflow = sessionWorkflow(manager);
    const active = pi.getActiveTools().filter(name => name !== 'fight_build_stage');
    if (!isSdkSession(manager) && (workflow?.skill === 'build' || workflow?.skill === 'sync') && workflow.mode === 'default') active.push('fight_build_stage');
    pi.setActiveTools(active);

    const sections = event.systemPromptOptions.sections;
    delete sections.fight_build_repairs;
    const task = workflow?.taskId;
    if (ctx.mode !== 'tui' || isSdkSession(manager) || workflow?.skill !== 'build' || workflow.mode !== 'default' ||
        workflow.launcher !== null || !task || !/^TASK-\d{5}$/.test(task)) return;
    const latest = manager.getEntries().findLast(entry => entry.type === 'custom' && attemptEntry(entry) && entry.data?.task === task);
    if (latest?.type !== 'custom' || completedLand(latest.data)) return; // Published recovery keeps its own handoff.
    try {
      const header = manager.getHeader(), parent = manager.getSessionId();
      if (running || unresolved || !manager.getSessionFile() || header?.id !== parent || header.parentSession ||
          !ownsBuild(buildTaskDir(ctx.cwd, task), parent, dirname(latest.data.context))) throw new Error('unverified Build owner');
      const { repairsUsed, limit } = settledRepairCounts(ctx, task);
      sections.fight_build_repairs = `${task}: Verified Build repair allowance at turn start: ${repairsUsed} used, ${limit} approved, ${limit - repairsUsed} available. Use these counts instead of stale Markdown or chat. Use any later verified stage result for updated counts. This does not admit a stage or replace independent Review or QA.`;
    } catch {
      sections.fight_build_repairs = `${task}: Repair held. Pi could not verify the current Build repair allowance. Do not infer approval from Markdown or chat or dispatch a repair. Reconcile the owning Build run and candidate first.`;
    }
  });
}
