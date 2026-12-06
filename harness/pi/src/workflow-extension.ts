import { createHash } from 'node:crypto';
import { closeSync, constants, fstatSync, openSync, readSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { Type } from 'typebox';
import type { ExtensionAPI, ExtensionContext } from '@earendil-works/pi-coding-agent';
import { WorkflowAccess, skillEffects } from './workflow/access.mjs';
import { inChildSessionContext } from '../vendor/pi-subagents/src/child-context.ts';
import { closeWorkflow, stageIdentity, isSdkSession, publishWorkflow, rememberSdkSession, stageBinding } from './build/authority.mjs';
import { installStatusFooter } from './status-footer.ts';
import { installResumeRepair } from './workflow/resume-repair.ts';
import { installCompactionStatus } from './workflow/compaction-status.ts';
import { installCompactionQuestions } from './workflow/compaction-questions.ts';

const ruleSource = new URL('../WORKFLOW_RULE.md', import.meta.url);
const rule = readFileSync(ruleSource, 'utf8');

/** Read bounded governing evidence, not approvals or a general workspace snapshot */
function instruction(path: string | URL, optional = false) {
  let fd: number | undefined;
  try {
    fd = openSync(path, constants.O_RDONLY | constants.O_NONBLOCK);
    const info = fstatSync(fd);
    if (!info.isFile() || info.size > 128 * 1024) throw Error('instruction unavailable');
    const bytes = Buffer.alloc(info.size + 1);
    const count = readSync(fd, bytes, 0, bytes.length, 0);
    const after = fstatSync(fd);
    if (count !== info.size || after.mtimeMs !== info.mtimeMs || after.ctimeMs !== info.ctimeMs) throw Error('instruction changed');
    return bytes.subarray(0, count).toString('utf8');
  } catch (error) {
    if (optional && fd === undefined && (error as NodeJS.ErrnoException).code === 'ENOENT') return null;
    throw error;
  } finally { if (fd !== undefined) closeSync(fd); }
}

/** Preserve session-local workflow authority independently of providers and file tools */
export default function installWorkflow(pi: ExtensionAPI) {
  installStatusFooter(pi);
  const childFactory = inChildSessionContext();
  let workflow = new WorkflowAccess('review');
  let sessionId = '', failure: string | undefined;
  const status = (ctx: ExtensionContext) => {
    const binding = stageBinding(ctx.sessionManager);
    return { state: failure ? 'held' : 'active', reason: failure ?? null, phase: workflow.role,
      workflow: { skill: workflow.skill, effect: skillEffects[workflow.skill], taskId: workflow.taskId,
        checkout: workflow.checkout, mode: workflow.mode, launcherRole: workflow.launcher },
      ...(binding ? { stage: { role: binding.role, skill: binding.skill, task: binding.task, attempt: binding.attempt,
        parent: binding.parent, candidate: binding.head, evidenceBase: binding.base, canonicalReport: binding.report,
        coordinator: binding.workflow, sync: binding.sync, effects: binding.effects, live: binding.live } } : {}) };
  };
  const persistRole = (role: string) => {
    try { pi.appendEntry('fight-workflow-role-v3', workflow.checkpoint(sessionId, role)); }
    catch (error) {
      failure = 'workflow-role-persistence-failed';
      try { pi.appendEntry('fight-workflow-role-v3', workflow.checkpoint(sessionId, 'reviewer')); } catch { /* Remain held */ }
      throw error;
    }
  };
  const hold = (ctx: ExtensionContext, error: unknown) => {
    failure = failure === 'workflow-role-persistence-failed' ? failure :
      error instanceof Error && 'code' in error && typeof error.code === 'string' ? error.code : 'workflow-unavailable';
    publishWorkflow(ctx.sessionManager, new WorkflowAccess('review', { checkout: ctx.cwd }));
    const recovery = failure === 'workflow-skill-not-loaded'
      ? 'Check the skill name and whether Pi loaded it, then correct the interactive selection.'
      : 'Correct the interactive workflow selection; persistence failures require storage repair and reload.';
    if (ctx.mode === 'tui') ctx.ui.notify(`Fight workflow held: ${failure}. ${recovery} Native tools remain unchanged.`, 'warning');
  };
  pi.registerTool({ name: 'fight_workflow_status', label: 'Inspect Fight workflow',
    description: 'Inspect session-local workflow skill, effect, subject, selected checkout and trusted stage binding. Read-only; no provider access or file-tool gate.',
    parameters: Type.Object({}, { additionalProperties: false }), promptGuidelines: [rule],
    async execute(_id, _args, _signal, _update, ctx) {
      const value = status(ctx);
      return { content: [{ type: 'text', text: JSON.stringify(value) }], details: value };
    } });
  pi.on('session_start', (_event, ctx) => {
    sessionId = ctx.sessionManager.getSessionId(); failure = undefined;
    try {
      if (childFactory) rememberSdkSession(ctx.sessionManager);
      const binding = stageBinding(ctx.sessionManager), sdk = isSdkSession(ctx.sessionManager);
      workflow = binding?.live ? new WorkflowAccess(binding.skill, { taskId: binding.task, checkout: binding.checkout }) :
        WorkflowAccess.restore({ phase: sdk ? 'review' : process.env.FIGHT_WORKFLOW_PHASE, sessionId,
          taskId: sdk ? undefined : process.env.FIGHT_WORKFLOW_TASK,
          checkout: sdk ? ctx.cwd : process.env.FIGHT_WORKFLOW_CHECKOUT ?? ctx.cwd,
          entries: ctx.sessionManager.getEntries(), parentSession: ctx.sessionManager.getHeader()?.parentSession });
      persistRole(workflow.role);
      publishWorkflow(ctx.sessionManager, workflow);
    } catch (error) { workflow = new WorkflowAccess('review', { checkout: ctx.cwd }); hold(ctx, error); }
  });
  pi.on('input', (event, ctx) => {
    const binding = stageBinding(ctx.sessionManager);
    if (binding) {
      if (!stageIdentity({ sessionManager: ctx.sessionManager, model: ctx.model, thinkingLevel: ctx.thinkingLevel }, binding.parent) || failure) {
        binding.failure = 'stage-initialized-admission-mismatch';
        return { action: 'handled' as const };
      }
      binding.admitted = true;
      return;
    }
    // SDK input may report "interactive" but is not an operator selection.
    if (isSdkSession(ctx.sessionManager) || failure === 'workflow-role-persistence-failed') return;
    try {
      const hasSkill = (name: string) => pi.getCommands().some(command =>
        command.source === 'skill' && command.name === `skill:${name}`);
      if (workflow.input(event.text, event.source, hasSkill, persistRole)) {
        failure = undefined; publishWorkflow(ctx.sessionManager, workflow);
      }
    } catch (error) { hold(ctx, error); }
  });
  pi.registerCommand('fight-workflow', { description: 'Inspect workflow or explicitly select role engineer|reviewer|qa|land in native TUI',
    handler: async (args, ctx) => {
      const action = args.trim();
      if (action.startsWith('role ')) {
        if (ctx.mode !== 'tui' || isSdkSession(ctx.sessionManager) || stageBinding(ctx.sessionManager) || failure === 'workflow-role-persistence-failed') return;
        try { workflow.select(action.slice(5).trim(), persistRole); failure = undefined; publishWorkflow(ctx.sessionManager, workflow); }
        catch (error) { hold(ctx, error); }
      }
      const value = JSON.stringify(status(ctx), null, 2);
      if (ctx.hasUI) ctx.ui.notify(value, failure ? 'warning' : 'info');
      else console.error(`Fight workflow: ${value}`);
    } });
  installResumeRepair(pi, ctx => {
    const binding = stageBinding(ctx.sessionManager);
    if (failure || (binding && !binding.live)) return;
    return workflow.checkout ?? ctx.cwd;
  }, ctx => ctx.mode === 'tui' && !isSdkSession(ctx.sessionManager) && !stageBinding(ctx.sessionManager));
  const currentAuthority = (ctx: ExtensionContext) => {
    const value = status(ctx);
    if (value.state !== 'active' || (value.stage && !value.stage.live) || sessionId !== ctx.sessionManager.getSessionId()) return;
    return createHash('sha256').update(rule).update(JSON.stringify(value)).digest('hex');
  };
  const observeContinuation = installCompactionStatus(pi, currentAuthority, () => workflow.role,
    ctx => stageBinding(ctx.sessionManager)?.live === true);
  installCompactionQuestions(pi, ctx => {
    const active = currentAuthority(ctx);
    if (!active) return;
    try {
      if (instruction(ruleSource) !== rule) return;
      const root = workflow.checkout ?? ctx.cwd;
      const governing = instruction(resolve(root, 'AGENTS.md'), true);
      const skill = pi.getCommands().find(command => command.name === `skill:${workflow.skill}` && command.source === 'skill');
      return createHash('sha256').update(JSON.stringify([active, governing, skill ? instruction(skill.sourceInfo.path) : null])).digest('hex');
    } catch { /* No question transition on unavailable governing evidence. */ }
  }, ctx => ctx.mode === 'tui' && !isSdkSession(ctx.sessionManager) && !stageBinding(ctx.sessionManager), observeContinuation);
  pi.on('session_shutdown', (_event, ctx) => { closeWorkflow(ctx.sessionManager); });
}
