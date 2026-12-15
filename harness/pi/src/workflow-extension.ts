import { createHash } from 'node:crypto';
import { closeSync, constants, fstatSync, mkdirSync, openSync, readSync, readFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { isDeepStrictEqual } from 'node:util';
import { Type } from 'typebox';
import { SessionManager, type ExtensionAPI, type ExtensionContext } from '@earendil-works/pi-coding-agent';
import { buildCheckpoint, buildResumeHandoffs, buildTaskDir, checkBuildOwner, claimBuild, intakeRun, intakeType, ownsBuild, pendingRevision, prepareReopening, recoveredPublications, releaseBuilds, resolveBuild, revisionEdits } from './build/repair-owner.mjs';
import { admissionPrerequisite, attemptEntry } from './build/history.mjs';
import { checkAdmissionRecovery } from './build/stages.mjs';
import { publicationDiff } from './build/publication.mjs';
import { requireRegisteredCheckout } from './build/target.mjs';
import { WorkflowAccess, isQuestion, skillEffects } from './workflow/access.mjs';
import { agentOsBase, requireCanonicalRunRoot, selectTaskCheckout } from './workflow/task-checkout.mjs';
import { inChildSessionContext } from '../vendor/pi-subagents/src/child-context.ts';
import { closeWorkflow, stageIdentity, isSdkSession, publishWorkflow, rememberSdkSession, sessionWorkflow, stageBinding } from './build/authority.mjs';
import { installStatusFooter } from './status-footer.ts';
import { installResumeRepair } from './workflow/resume-repair.ts';
import { installCompactionStatus } from './workflow/compaction-status.ts';
import { installCompactionQuestions } from './workflow/compaction-questions.ts';

import { installAuditTeam } from './audit-team-extension.ts';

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
  let sessionId = '', failure: string | undefined, question: string | undefined;
  const status = (ctx: ExtensionContext) => {
    const binding = stageBinding(ctx.sessionManager);
    return { state: failure ? 'held' : 'active', reason: failure ?? null, phase: workflow.role,
      workflow: { skill: workflow.skill, effect: question ? 'inspect' : skillEffects[workflow.skill], taskId: workflow.taskId,
        ...(question ? { question } : {}),
        checkout: workflow.checkout, mode: workflow.mode, launcherRole: workflow.launcher },
      ...(binding ? { stage: { role: binding.role, skill: binding.skill, task: binding.task, attempt: binding.attempt,
        parent: binding.parent, candidate: binding.head, evidenceBase: binding.base, evidenceDir: binding.evidenceDir, canonicalReport: binding.report,
        coordinator: binding.workflow, sync: binding.sync, effects: binding.effects, live: binding.live } } : {}) };
  };
  installAuditTeam(pi, ctx => !failure && !question && workflow.skill === 'audit-runs' && workflow.mode === 'default' &&
    workflow.launcher === null && sessionId === ctx.sessionManager.getSessionId() &&
    !childFactory && !isSdkSession(ctx.sessionManager) && !stageBinding(ctx.sessionManager) &&
    pi.getFlag('fight-tool-policy') === undefined);
  const persistRole = (role: string, boundBuild?: string) => {
    try { pi.appendEntry('fight-workflow-role-v3', { ...workflow.checkpoint(sessionId, role), ...(boundBuild && { boundBuild }) }); }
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
  const hasSkill = (name: string) => pi.getCommands().some(command =>
    command.source === 'skill' && command.name === `skill:${name}`);
  const workOwner = (taskDir: string) => join(taskDir, 'active', 'work');
  const selectedCheckout = ({ checkout, branch, head }: { checkout: string; branch: string; head: string }) =>
    `Native Pi selected ${checkout} on ${branch} at ${head}. Use only this checkout for source and Git work; Pi’s working directory has not changed.`;
  pi.on('session_start', async (event, ctx) => {
    sessionId = ctx.sessionManager.getSessionId(); failure = undefined; question = undefined;
    try {
      const handoff = buildResumeHandoffs.get(sessionId);
      const recovering = handoff && event.reason === 'resume' && event.previousSessionFile === handoff.from &&
        ctx.sessionManager.getSessionFile() === handoff.run.file;
      if (childFactory) rememberSdkSession(ctx.sessionManager);
      const binding = stageBinding(ctx.sessionManager), sdk = isSdkSession(ctx.sessionManager);
      workflow = binding?.live ? new WorkflowAccess(binding.skill, { taskId: binding.task, checkout: binding.checkout }) :
        WorkflowAccess.restore({ phase: sdk ? 'review' : process.env.FIGHT_WORKFLOW_PHASE, sessionId,
          taskId: sdk ? undefined : process.env.FIGHT_WORKFLOW_TASK,
          checkout: sdk ? ctx.cwd : process.env.FIGHT_WORKFLOW_CHECKOUT ??
            (recovering ? handoff.run.originalCwd ?? ctx.cwd : ctx.cwd),
          entries: ctx.sessionManager.getEntries(), parentSession: ctx.sessionManager.getHeader()?.parentSession });
      if (ctx.mode === 'tui' && workflow.skill === 'work' && workflow.nativeCheckout && workflow.taskId && workflow.checkout) {
        if (!ctx.sessionManager.getSessionFile() || ctx.sessionManager.getHeader()?.parentSession) {
          throw Error('Resume the saved Work session in an ordinary, unforked Pi terminal.');
        }
        const base = agentOsBase(ctx.cwd);
        if (!base) throw Error('The saved Work session no longer matches its Agent OS repository.');
        requireCanonicalRunRoot(base);
        const taskDir = buildTaskDir(base, workflow.taskId);
        const owned = ownsBuild(taskDir, sessionId, workOwner(taskDir));
        claimBuild(taskDir, sessionId, workOwner(taskDir));
        try { selectTaskCheckout(base, workflow.taskId, workflow.checkout, true); }
        catch (error) { if (!owned) releaseBuilds(sessionId, taskDir); throw error; }
      }
      persistRole(workflow.role);
      publishWorkflow(ctx.sessionManager, workflow);
      if (recovering) {
        buildResumeHandoffs.delete(sessionId);
        try { handoff.continueBuild = await selectRecovered(ctx, handoff.run, handoff.requestedCheckout); }
        catch (error) {
          handoff.error = error;
          if (failure) hold(ctx, error);
        }
      }
    } catch (error) {
      if (!workflow.nativeCheckout) workflow = new WorkflowAccess('review', { checkout: ctx.cwd });
      hold(ctx, error);
      if (ctx.mode === 'tui' && error instanceof Error) ctx.ui.notify(error.message, 'warning');
    }
  });
  type RecoveredBuild = Awaited<ReturnType<typeof resolveBuild>>;
  let pendingBuild: { run: RecoveredBuild; requestedCheckout?: string } | undefined;
  const counts = (run: RecoveredBuild) => `${run.repairsUsed} used, ${run.limit} approved, ${run.limit - run.repairsUsed} available`;
  const revisionCommand = (task: string) => `/skill:build ${task} --revise <request>`;
  const taskEvidenceDetails = (run: RecoveredBuild) => run.evidenceDir
    ? `Canonical TASK evidence: ${run.evidenceDir}. Follow the handoff links recorded in the ledger.`
    : run.evidenceIssue;
  const publicationDetails = (run: RecoveredBuild, edits: string, all = false) => {
    const { pr, baseBranch, branch, head } = run.publication;
    const rows = edits.split('\n'), limit = all ? rows.length : 12;
    const legacy = run.legacyInput ? `\nThe original Land receipt did not record a publication.\nChanges since Land input ${run.legacyInput}:\n${publicationDiff(run.previous.base, run.legacyInput, head)}\n` : '';
    return `${run.task}: verified open ${pr}\n${branch} into ${baseBranch} at ${head}\nCheckout: ${run.previous.checkout}\nLedger: ${run.ledger}\n${taskEvidenceDetails(run)}\n${counts(run)}.\n${legacy}` +
      (edits ? `Pending local edits:\n${rows.slice(0, limit).join('\n')}${rows.length > limit ? '\n… Use git status for the rest.' : ''}` : 'No pending local edits.');
  };
  const continuation = (run: RecoveredBuild, revision?: string, checkout = workflow.checkout) => {
    if (run.reserved) {
      const target = checkout ? `Use the original registered checkout ${checkout}.` :
        'Follow the project’s isolated checkout rules. Check for existing TASK work before allocating a checkout.';
      return `Resume initial preparation of the original ${run.task} Build in ${run.run}. Read the Build skill and verify prerequisites. ${target} Preserve the original scope and starting allowance. Write the first ledger.md (including Prepared start), context.md and attempts there. No stage has started. Stop if prior preparation or conflicting evidence appears.`;
    }
    const start = `Continue the original ${run.task} Build in ${run.run}, without expanding the original operator scope. Read the current Build skill, ${run.ledger}, ${run.context}, and the current canonical reports. ${taskEvidenceDetails(run)}`;
    if (admissionPrerequisite(run.previous)) {
      const row = run.previous;
      const reopened = run.reopening && !run.publication ? ` The old PR ${run.reopening.merged.pr} and its acceptance are historical. Use the replacement checkout and preserve any operator restriction on a new PR.` : '';
      return `${start} Pi verified the corrected prerequisite for the settled refusal at ${row.attempt}. Only a fresh ${row.role} attempt in ${row.checkout}, on ${row.branch} at ${row.head}, can follow under normal admission. Keep repair: ${row.repair} and ${counts(run)} unchanged. Pi will check again before dispatch. Prior reports and acceptance are unchanged.${reopened}`;
    }
    if (run.reopening && !run.publication) return `${start} ${run.reopening.merged.pr} merged into develop. The old PR and retired checkout are historical, and prior acceptance does not cover the reopened TASK. Use ${run.reopening.checkout} on ${run.reopening.branch}, prepared from origin/develop at ${run.reopening.onto}. Repair accounting: ${counts(run)}; recovery debits nothing. The replacement branch is for one new PR to develop. If a separate operator restriction still prohibits a new PR, stop and get that exact decision before dispatch. ${run.merged ? 'Start with fresh Engineer (not a repair), then obtain fresh independent Review, applicable QA and authorized Land.' : run.previous?.publicationAdmissionError ? `Request a fresh ${run.previous.role} attempt only, on the same candidate with no repair charge. Do not replay the earlier attempt.` : 'Read the last settled replacement attempt and continue from verified progress without replaying it.'} Keep the old reports and role pins.`;
    if (!run.previous) return `${start} The native intake has no SDK dispatch. Pi verified the prepared candidate and starting allowance: ${counts(run)}. Use the original target and accounting for the first stage. If the prepared evidence conflicts, stop and reconcile the original ledger; do not start a replacement Build.`;
    const settled = `Reconcile the original ledger and prior findings with the settled ${run.previous.role} outcome at ${run.previous.attempt} in ${run.previous.checkout}.`;
    const published = !run.publication ? '' : ` Pi verified the original open PR ${run.publication.pr} into ${run.publication.baseBranch}, branch ${run.publication.branch}, at ${run.publication.head}. Keep all local edits. ${revision ? 'Start with a fresh Engineer in a new attempt on that head, with repair: false. ' : ''}A substantive revision needs fresh independent Review, applicable QA and exact revised-head hosted proof on this same PR.`;
    const next = run.reviewHead
      ? `${run.previous.admitted === false ? 'The previous stage did not bind to the candidate.' : 'The legacy Engineer did not record an output commit.'} Only fresh independent Review of current HEAD ${run.reviewHead} on the recorded branch can proceed, with the last stage's total, unchanged usage, and repair: false. Keep the old approval in history without applying it to this Review. After Review binds and settles, the operator can use /fight-repair-limit again.`
      : run.reopening && run.previous.publicationAdmissionError && !run.publication
        ? 'Pi rechecked the replacement and the previous Engineer never bound. Start a fresh Engineer attempt on this same replacement checkout with repair: false.'
        : 'Choose the next unfinished step from current evidence. Reconcile the ledger with the saved approval; do not seek it again.';
    return `${start} ${settled} Repair accounting for continuation: ${counts(run)}. Recovery does not debit a repair.${published} ${next} Never replay a settled stage or infer acceptance.${revision ? `\n\nOperator's requested revision:\n${revision}` : ''}`;
  };
  const locateBuild = (ctx: ExtensionContext, task: string, initialCheckout?: string) => {
    const directory = ctx.sessionManager.getSessionDir();
    return resolveBuild({ cwd: ctx.cwd, task, current: sessionId, initialCheckout,
      find: (cwd: string, id: string) => SessionManager.findById(cwd, id, directory) ?? SessionManager.findById(cwd, id) });
  };
  const selectRecovered = async (ctx: ExtensionContext, run: RecoveredBuild, requestedCheckout?: string,
    { revision = false, confirmed = false, edits }: { revision?: boolean; confirmed?: boolean; edits?: string } = {}): Promise<boolean> => {
    const manager = ctx.sessionManager, entries = manager.getEntries();
    if (ctx.mode !== 'tui' || isSdkSession(manager) || stageBinding(manager) || failure === 'workflow-role-persistence-failed' ||
        manager.getHeader()?.parentSession || manager.getSessionId() !== run.parent ||
        entries.findLast(buildCheckpoint)?.id !== run.checkpoint || !ownsBuild(run.taskDir, run.parent, run.run) || !hasSkill('build')) {
      throw new Error(`${run.task}: Pi could not verify the original Build session and checkpoint. Check the loaded Build skill and reconcile the original evidence before retrying.`);
    }
    if (run.reserved) {
      const current = await locateBuild(ctx, run.task, run.initialCheckout);
      if (!isDeepStrictEqual(run, current) || manager.getSessionFile() !== run.file || failure) {
        throw Error('The original Build reservation changed. Recheck its session and run before preparing it.');
      }
    }
    await checkAdmissionRecovery(ctx, run.task, (globalThis as Record<symbol, unknown>)[Symbol.for('pi-subagents:manager')]);
    const canReturn = run.prepared && run.previous?.executionSettled === true && run.previous.role !== 'land' &&
      !run.publication && !run.merged && !run.reopening && !run.reviewHead && !revision;
    const proceed = workflow.resumeBuild({ entries, sessionId, checkpoint: run.reopening?.afterEntry && run.merged ? run.reopening.afterEntry : run.checkpoint,
      task: run.task, target: run.previous?.checkout ?? run.checkout, cwd: ctx.cwd, originalCwd: run.originalCwd ?? ctx.cwd,
      settled: !!(run.prepared || run.revisionReady) && run.previous?.executionSettled === true && !run.merged && !run.reopening,
      reserved: run.reserved, checkReserved: (checkout: string) => requireRegisteredCheckout(ctx.cwd, { checkout, base: run.base }),
      initialCheckout: run.initialCheckout, returnToBuild: canReturn ? (confirmed ? 'confirmed' : 'prompt') : undefined,
      ...(run.merged ? { recordedCheckout: run.reopening?.checkout, requestedCheckout,
        prepare: (authorize: (checkout: string) => void) => {
          run.reopening = prepareReopening(run, (type: string, data: unknown) => pi.appendEntry(type, data), entries, authorize);
          return run.reopening?.checkout;
        } } : {}) }, hasSkill, (role: string) => persistRole(role, run.initialCheckout || confirmed ? run.checkpoint : undefined));
    if (proceed === 'confirm') {
      const checkout = run.previous.checkout;
      const evidence = () => [instruction(run.ledger), instruction(run.context)];
      const before = evidence(), last = entries.at(-1)?.id;
      if (revisionEdits(checkout)) throw Error('Pending edits in the original checkout. Reconcile them before returning to Build.');
      const details = `${run.task} at ${checkout}\n${counts(run)}.\nReturn to the settled Build after unscoped Writing or Land? Keep its history and original scope.`;
      if (!await ctx.ui.confirm('Return to the original Build?', details)) {
        ctx.ui.notify('Build return declined. No stage started or assignment changed.', 'info');
        return false;
      }
      const current = await locateBuild(ctx, run.task);
      if (manager.getEntries().at(-1)?.id !== last || !isDeepStrictEqual(run, current) ||
          !isDeepStrictEqual(before, evidence()) || revisionEdits(checkout)) {
        throw Error('Build evidence changed during confirmation. Reconcile the original Build before retrying.');
      }
      return selectRecovered(ctx, current, undefined, { confirmed: true });
    }
    if (!proceed) {
      ctx.ui.notify(`${run.task}: ${run.merged.pr} is merged, and this TASK is still done on origin/develop. ${counts(run)}. No replacement checkout or stage.`, 'info');
      return false;
    }
    if (run.publication) recoveredPublications.set(manager, { entry: entries.findLast(attemptEntry)?.id,
      publication: run.publication, context: run.context, prepared: run.prepared, legacyInput: run.legacyInput, revision, edits });
    failure = undefined;
    publishWorkflow(manager, workflow);
    return true;
  };
  const showRecovered = (ctx: ExtensionContext, run: RecoveredBuild) => {
    if (run.reserved) {
      ctx.ui.setStatus('fight-build-resume', `${run.task}: reserved, before first preparation`);
      return;
    }
    ctx.ui.setStatus('fight-build-resume', `${run.task}: ${counts(run)}${run.reviewHead ? ' (Review only)' : !run.previous ? ' (before first dispatch)' : ''}`);
    if (run.retryWarning) ctx.ui.notify(run.retryWarning, 'warning');
  };
  // Session switches are only supported from a command. The deferred command carries no
  // authority of its own: only the original TUI input can supply its one pending switch.
  pi.registerCommand('fight-build-resume-session', {
    description: 'Internal handoff for /skill:build; takes no user arguments',
    handler: async (args, ctx) => {
      const pending = pendingBuild;
      if (args || !pending || ctx.mode !== 'tui' || isSdkSession(ctx.sessionManager)) return;
      pendingBuild = undefined;
      const { run, requestedCheckout } = pending;
      let adopted = false;
      const handoff: { run: RecoveredBuild; from: string | undefined; requestedCheckout?: string; continueBuild?: boolean; error?: unknown } =
        { run, requestedCheckout, from: ctx.sessionManager.getSessionFile() };
      try {
        if (typeof ctx.switchSession !== 'function') throw new Error('This Pi terminal cannot switch sessions through an extension. Reopen the original Build terminal.');
        buildResumeHandoffs.set(run.parent, handoff);
        await ctx.switchSession(run.file, { withSession: async next => {
          try {
            if (handoff.error) throw handoff.error;
            if (handoff.continueBuild === false) return;
            const restored = sessionWorkflow(next.sessionManager);
            if (buildResumeHandoffs.has(run.parent) || restored?.skill !== 'build') {
              throw new Error(`${run.task}: Pi did not restore the Build selection. Reopen the exact original session and enter /skill:build ${run.task} there.`);
            }
            adopted = true;
            showRecovered(next, run);
            if (run.revisionReady) {
              await next.sendMessage({ customType: 'fight-build-publication-status', display: true,
                content: `${publicationDetails(run, revisionEdits(run.previous.checkout))}\nTo revise, enter ${revisionCommand(run.task)} here.` },
              { triggerTurn: false });
            } else await next.sendUserMessage(continuation(run, undefined, restored.checkout));
          } catch (error) { next.ui.notify(error instanceof Error ? error.message : 'Build continuation unavailable.', 'warning'); }
        } });
      } catch (error) { if (!adopted) ctx.ui.notify(error instanceof Error ? error.message : 'Pi session switch unavailable.', 'warning'); }
      finally {
        buildResumeHandoffs.delete(run.parent);
        if (!adopted) releaseBuilds(run.parent, run.taskDir);
      }
    },
  });
  pi.on('input', async (event, ctx) => {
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
      if (ctx.mode === 'tui' && event.source === 'interactive' && event.text.startsWith('/skill:work ')) {
        const requested = new WorkflowAccess('local', { checkout: ctx.cwd });
        requested.input(event.text, event.source, hasSkill);
        const { taskId: task } = requested;
        if (requested.mode === 'default' && /^TASK-\d{5}$/.test(task ?? '')) {
          try {
            if (workflow.launcher !== null) {
              if (workflow.skill !== 'work' || task !== workflow.taskId || requested.checkout && requested.checkout !== workflow.checkout) {
                throw Error('The trusted launcher controls this Work assignment. Use its original TASK and checkout.');
              }
              return;
            }
            const base = agentOsBase(ctx.cwd);
            if (base) {
              if (!ctx.isIdle() || !ctx.sessionManager.getSessionFile() || ctx.sessionManager.getHeader()?.parentSession) {
                throw Error('Select Work in an idle, saved, unforked Pi terminal.');
              }
              const saved = workflow.savedWork({ entries: ctx.sessionManager.getEntries(), sessionId, task,
                checkout: requested.checkout });
              if (!saved && workflow.taskId && (workflow.taskId !== task || !['work', 'ask', 'what', 'ci', 'simplify'].includes(workflow.skill))) {
                throw Error('This terminal already has a different assignment. Resume it or start Work in an unassigned terminal.');
              }
              requireCanonicalRunRoot(base);
              const taskDir = buildTaskDir(base, task!), owner = workOwner(taskDir), owned = ownsBuild(taskDir, sessionId, owner);
              claimBuild(taskDir, sessionId, owner);
              try {
                const target = selectTaskCheckout(base, task!, saved?.checkout ?? requested.checkout, !!saved);
                workflow.input(event.text, event.source, hasSkill, persistRole, { checkout: target.checkout,
                  kind: saved?.kind ?? (requested.checkout ? 'explicit' : 'default') });
                failure = undefined; publishWorkflow(ctx.sessionManager, workflow);
                return { action: 'transform' as const, text: `${event.text}\n\n${selectedCheckout(target)}` };
              } catch (error) { if (!owned) releaseBuilds(sessionId, taskDir); throw error; }
            }
          } catch (error) {
            ctx.ui.notify(error instanceof Error ? error.message : 'Work checkout unavailable.', 'warning');
            return { action: 'handled' as const };
          }
        }
      }
      if (ctx.mode === 'tui' && event.source === 'interactive' && /^\/skill:build( |$)/.test(event.text)) {
        const revise = /^\/skill:build (TASK-\d{5}) --revise(?:\s+([\s\S]*))?$/.exec(event.text.trim());
        const revision = revise?.[2]?.trim();
        const selection = revise ? `/skill:build ${revise[1]}` : event.text;
        const requested = new WorkflowAccess('local', { checkout: ctx.cwd });
        try {
          requested.input(selection, event.source, hasSkill);
          if (!requested.taskId) {
            ctx.ui.notify('Select one TASK with /skill:build TASK-NNNNN. Your workflow is unchanged.', 'warning');
            return { action: 'handled' as const };
          }
        } catch (error) {
          if ((error as { code?: string }).code !== 'workflow-subject-required') throw error;
          ctx.ui.notify('Use /skill:build TASK-NNNNN with a hyphen and five digits. Your workflow is unchanged.', 'warning');
          return { action: 'handled' as const };
        }
        if (requested.mode === 'default' && /^TASK-\d{5}$/.test(requested.taskId ?? '')) {
          try {
            if (!ctx.isIdle() || pendingBuild) throw new Error('Wait for the current Pi operation to settle before selecting Build.');
            if (!ctx.sessionManager.getSessionFile()) throw new Error('Build needs a saved Pi session. Restart Pi without --no-session.');
            if (workflow.launcher !== null) throw new Error('A trusted launcher controls this session. Open an ordinary Pi terminal in the same repository to select Build by TASK ID.');
            if (ctx.sessionManager.getHeader()?.parentSession) throw new Error('Open an ordinary, unforked Pi session in the same repository to select Build by TASK ID.');
            const task = requested.taskId!, manager = ctx.sessionManager;
            const command = `/skill:build ${task}`, text = selection.trim(), path = requested.checkout;
            const explicit = path && [path, `"${path}"`, `'${path}'`].some(value => text === `${command} --checkout ${value}`) ? path : undefined;
            const locate = () => locateBuild(ctx, task, explicit);
            checkBuildOwner(buildTaskDir(ctx.cwd, task), sessionId);
            const run = await locate();
            const merged = run.merged ?? (!run.revisionReady && run.reopening?.merged);
            if (revise && merged) {
              ctx.ui.notify(`${task}: ${merged.pr} is merged and cannot be updated. Enter /skill:build ${task} to check the current TASK and continue any approved revision. No work started.`, 'info');
              return { action: 'handled' as const };
            }
            if (revise && (!revision || !run.revisionReady || run.publication.removed || run.parent !== sessionId)) {
              throw new Error(`Revision needs a request and the original Pi session with a settled open PR and retained checkout. Recover with /skill:build ${task}, then enter ${revisionCommand(task)} there.`);
            }
            if (run.file) {
              const requestedCheckout = run.merged || run.initialCheckout ? explicit : undefined;
              if (text !== command && !requestedCheckout) throw new Error(`Use ${command} without scope or checkout options to recover the original Build.`);
              if (workflow.taskId !== null && workflow.taskId !== task && !isQuestion(workflow.skill)) {
                throw new Error(`This terminal is assigned to ${workflow.taskId}. Open an unassigned Pi terminal in the same repository and enter /skill:build ${task}.`);
              }
              if (run.publication?.removed) {
                ctx.ui.notify(`${task}: verified ${run.publication.pr} at ${run.publication.head}; ${counts(run)}. Land removed ${run.previous.checkout}. No checkout was selected.\nLedger: ${run.ledger}\n${taskEvidenceDetails(run)}\nReconcile the original checkout with its owner before requesting a revision.`, 'info');
                return { action: 'handled' as const };
              }
              if (run.parent === sessionId) {
                const owned = ownsBuild(run.taskDir, sessionId, run.run);
                claimBuild(run.taskDir, sessionId, run.run);
                let current = run;
                let approvedEdits: string | undefined;
                try {
                  if (run.revisionReady) {
                    const edits = revisionEdits(run.previous.checkout);
                    const details = publicationDetails(run, edits);
                    if (!revision) {
                      await selectRecovered(ctx, run); showRecovered(ctx, run);
                      ctx.ui.notify(`${details}\nTo revise, enter ${revisionCommand(task)} here.`, 'info');
                      return { action: 'handled' as const };
                    }
                    recoveredPublications.delete(manager);
                    const pending = edits ? pendingRevision(run.previous) : undefined;
                    const title = pending ? 'Continue the previous Engineer revision?' :
                      run.legacyInput ? 'Confirm legacy revision base' : 'Pending local edits';
                    const question = pending
                      ? (pending.legacy ? 'This older attempt did not record file fingerprints. Inspect the diff, staged and untracked files yourself before confirming.'
                        : 'These files match the last settled Engineer revision.') +
                        '\nConfirm only if all the listed edits belong to this revision. Continue from them without carrying forward acceptance?'
                      : (edits ? 'Set pending edits aside yourself without discarding them. Pi will recheck for a clean checkout.\n' : '') +
                        (run.legacyInput ? 'Start new work from this exact head? Prior acceptance will not carry forward.' : 'Recheck the checkout?');
                    const summary = pending ? publicationDetails(run, pending.files, true) : details;
                    if ((run.legacyInput || edits) && !await ctx.ui.confirm(title, summary + '\n' + question)) {
                      ctx.ui.notify('Revision paused. No worker started and Pi did not change your edits.', 'info');
                      return { action: 'handled' as const };
                    }
                    current = await locate();
                    if (!isDeepStrictEqual(current, run)) {
                      throw new Error('The original Build or exact publication changed. Reconcile it in this terminal before requesting a revision again.');
                    }
                    if (pending) {
                      if (pendingRevision(current.previous)?.digest !== pending.digest) {
                        throw Error('Pending local edits changed during confirmation. Inspect them and request the revision again.');
                      }
                      approvedEdits = pending.digest;
                    } else if (revisionEdits(run.previous.checkout)) {
                      throw new Error('Pending local edits remain. Pi left them in place. Set them aside before requesting a revision again.');
                    }
                    ctx.ui.notify(publicationDetails(current, approvedEdits ? edits : ''), 'info');
                  }
                  if (!await selectRecovered(ctx, current, requestedCheckout, { revision: !!revision, edits: approvedEdits })) {
                    if (!owned || current.merged) releaseBuilds(sessionId, run.taskDir);
                    return { action: 'handled' as const };
                  }
                  showRecovered(ctx, current);
                } catch (error) {
                  if (!owned) releaseBuilds(sessionId, run.taskDir);
                  if (failure === 'workflow-role-persistence-failed') hold(ctx, error);
                  throw error;
                }
                return { action: 'transform' as const, text: current.reserved ? `${selection}\n\n${continuation(current)}` : continuation(current, revision) +
                  (approvedEdits ? ' The operator confirmed the pending edits for this revision. Continue from them in place.' : '') };
              }
              claimBuild(run.taskDir, run.parent, run.run);
              const pending = { run, requestedCheckout };
              pendingBuild = pending;
              setImmediate(() => {
                if (pendingBuild === pending) pi.sendUserMessage('/fight-build-resume-session', { expandPromptTemplates: true });
              });
              return { action: 'handled' as const };
            }
            if (workflow.taskId !== null && (workflow.taskId !== task || skillEffects[workflow.skill] !== 'inspect')) {
              throw Error('This terminal already has a workflow assignment. Select fresh Build in an unassigned terminal.');
            }
            const base = agentOsBase(ctx.cwd);
            if (base) requireCanonicalRunRoot(base);
            const preparedRun = intakeRun(run.taskDir, sessionId);
            claimBuild(run.taskDir, sessionId, preparedRun);
            let target;
            try {
              if ((await locate()).file) throw new Error(`Build evidence appeared for ${task}. Enter /skill:build ${task} again to recover it.`);
              if (base) target = selectTaskCheckout(base, task, requested.checkout);
              workflow.input(event.text, event.source, hasSkill, persistRole, target ? { checkout: target.checkout,
                kind: requested.checkout ? 'explicit' : 'default' } : undefined);
              mkdirSync(preparedRun, { mode: 0o700 });
              pi.appendEntry(intakeType, { task, run: preparedRun });
              failure = undefined; publishWorkflow(manager, workflow);
            } catch (error) { releaseBuilds(sessionId, run.taskDir); throw error; }
            return { action: 'transform' as const, text: `${event.text}\n\n${target ? `${selectedCheckout(target)}\n` : ''}Native Pi reserved this Build's run at ${preparedRun}. Use that exact directory for the ledger, context and attempts.` };
          } catch (error) {
            ctx.ui.notify(error instanceof Error ? error.message : 'Build recovery unavailable.', 'warning');
            return { action: 'handled' as const };
          }
        }
      }
      if (workflow.input(event.text, event.source, hasSkill, persistRole)) {
        failure = undefined; publishWorkflow(ctx.sessionManager, workflow);
      }
    } catch (error) {
      if (/^\/skill:(ask|what)( |$)/.test(event.text)) {
        ctx.ui.notify('Question skill unavailable. Check the loaded skills. Your workflow is unchanged.', 'warning');
        return { action: 'handled' as const };
      }
      hold(ctx, error);
      if (ctx.mode === 'tui' && event.source === 'interactive' && /^\/skill:(work|build)( |$)/.test(event.text)) {
        return { action: 'handled' as const };
      }
    }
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
  // Observe the expanded question when Pi actually delivers it, including queued input.
  // Restrict dispatch for this turn without changing the saved assignment or lock.
  pi.on('message_start', ({ message }, ctx) => {
    if (message.role !== 'user' || failure || isSdkSession(ctx.sessionManager) || stageBinding(ctx.sessionManager)) return;
    const text = typeof message.content === 'string' ? message.content : message.content.find(part => part.type === 'text')?.text;
    const name = /^<skill name="(ask|what)" location="/.exec(text ?? '')?.[1] ?? /^\/skill:(ask|what)( |$)/.exec(text ?? '')?.[1];
    if (!name) return;
    question = name;
    publishWorkflow(ctx.sessionManager, new WorkflowAccess(name, { checkout: workflow.checkout, taskId: workflow.taskId }));
  });
  pi.on('agent_settled', (_event, ctx) => {
    if (question) {
      question = undefined;
      if (!failure) publishWorkflow(ctx.sessionManager, workflow);
      return;
    }
    const pin = recoveredPublications.get(ctx.sessionManager);
    if (pin) pin.revision = false;
  });
  pi.on('session_shutdown', (event, ctx) => {
    const manager = ctx.sessionManager;
    recoveredPublications.delete(manager);
    const last = manager.getEntries().findLast(attemptEntry);
    if (pendingBuild) { releaseBuilds(pendingBuild.run.parent, pendingBuild.run.taskDir); pendingBuild = undefined; }
    if (event.reason !== 'reload' && (!last || last.type === 'custom' &&
        (last.data as { executionSettled?: boolean })?.executionSettled === true)) releaseBuilds(manager.getSessionId());
    closeWorkflow(manager);
  });
}
