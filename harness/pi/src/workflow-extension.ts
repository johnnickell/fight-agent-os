import { createHash } from 'node:crypto';
import { closeSync, constants, fstatSync, mkdirSync, openSync, readSync, readFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { isDeepStrictEqual } from 'node:util';
import { Type } from 'typebox';
import { SessionManager, type ExtensionAPI, type ExtensionContext } from '@earendil-works/pi-coding-agent';
import { adoptScope, buildCheckpoint, buildResumeHandoffs, buildTaskDir, checkBuildOwner, claimBuild, intakeRun, intakeType, ownsBuild, pendingRevision, prepareReopening, prepareRestoration, recordedSimplifyLimits, recoveredPublications, releaseBuilds, resolveBuild, revisionEdits, workOwner } from './build/repair-owner.mjs';
import { admissionPrerequisite, approvalAfter, attemptEntry, historyCandidate, recordedRepairCount, outstandingAttempt } from './build/history.mjs';
import { activeSimplify, simplifyAttempt, simplifyType } from './build/simplify.mjs';
import { completedLand, originRepo, publicationDiff, simplifyPR } from './build/publication.mjs';
import { requireRegisteredCheckout, worktreeRoots } from './build/target.mjs';
import { WorkflowAccess, skillEffects } from './workflow/access.mjs';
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
  let workflow = new WorkflowAccess();
  let sessionId = '', failure: string | undefined, question: string | undefined;
  const status = (ctx: ExtensionContext, task?: string) => {
    const binding = stageBinding(ctx.sessionManager);
    const buildTask = task ?? workflow.taskId;
    const attempts = ctx.sessionManager.getEntries().filter(entry => entry.type === 'custom' && attemptEntry(entry) &&
      entry.data?.task === buildTask && entry.data?.workflow === 'build');
    const latest = attempts.at(-1), pending = outstandingAttempt(attempts);
    const approval = latest && approvalAfter(ctx.sessionManager.getEntries(), buildTask, latest);
    const repairs = !pending ? recordedRepairCount(latest?.data, approval) : null;
    return { state: 'active', reason: failure ?? null, phase: workflow.role,
      ...(buildTask ? { recordedBuild: { task: buildTask, repairs, unsettledAttempt: pending?.attempt ?? null } } : {}),
      workflow: { skill: workflow.skill, effect: question ? 'inspect' : skillEffects[workflow.skill], taskId: workflow.taskId,
        ...(question ? { question } : {}),
        checkout: workflow.checkout, launcherRole: workflow.launcher },
      ...(binding ? { stage: { role: binding.role, skill: binding.skill, task: binding.task, attempt: binding.attempt,
        parent: binding.parent, candidate: binding.head, evidenceBase: binding.base, evidenceDir: binding.evidenceDir, canonicalReport: binding.report,
        coordinator: binding.workflow, sync: binding.sync, effects: binding.effects, live: binding.live } } : {}) };
  };
  installAuditTeam(pi, ctx => !childFactory && !isSdkSession(ctx.sessionManager) &&
    pi.getFlag('fight-tool-policy') === undefined);
  const persistRole = (role: string, boundBuild?: string) => {
    try {
      pi.appendEntry('fight-workflow-role-v3', { ...workflow.checkpoint(sessionId, role), ...(boundBuild && { boundBuild }) });
      failure = undefined;
    } catch { failure = 'workflow-selection-not-saved'; }
  };
  pi.registerTool({ name: 'fight_workflow_status', label: 'Inspect Fight workflow',
    description: 'Inspect the displayed selection and trusted worker binding. Optionally look up recorded Build progress for a TASK in this session. Recorded counts are not live dispatch or publication checks.',
    parameters: Type.Object({ task: Type.Optional(Type.String({ pattern: '^TASK-\\d{5}$' })) }, { additionalProperties: false }), promptGuidelines: [rule],
    async execute(_id, { task }, _signal, _update, ctx) {
      const value = status(ctx, task);
      return { content: [{ type: 'text', text: JSON.stringify(value) }], details: value };
    } });
  const hasSkill = (name: string) => pi.getCommands().some(command =>
    command.source === 'skill' && command.name === `skill:${name}`);
  const selectedCheckout = (task: string, { checkout, branch, head }: { checkout: string; branch: string; head: string }) =>
    `Native Pi selected ${checkout} on ${branch} at ${head} for ${task}. Pi’s working directory has not changed.`;
  pi.on('session_start', async (event, ctx) => {
    sessionId = ctx.sessionManager.getSessionId(); failure = undefined; question = undefined;
    try {
      const handoff = buildResumeHandoffs.get(sessionId);
      const recovering = handoff && event.reason === 'resume' && event.previousSessionFile === handoff.from &&
        ctx.sessionManager.getSessionFile() === handoff.run.file;
      if (childFactory) rememberSdkSession(ctx.sessionManager);
      const binding = stageBinding(ctx.sessionManager), sdk = isSdkSession(ctx.sessionManager);
      workflow = binding?.live ? new WorkflowAccess(binding.skill, { taskId: binding.task, checkout: binding.checkout }) :
        WorkflowAccess.restore({ phase: sdk ? undefined : process.env.FIGHT_WORKFLOW_PHASE, sessionId,
          taskId: sdk ? undefined : process.env.FIGHT_WORKFLOW_TASK,
          checkout: sdk ? ctx.cwd : process.env.FIGHT_WORKFLOW_CHECKOUT ??
            (recovering ? handoff.run.originalCwd ?? ctx.cwd : ctx.cwd),
          entries: ctx.sessionManager.getEntries() });
      publishWorkflow(ctx.sessionManager, workflow);
      if (recovering) {
        buildResumeHandoffs.delete(sessionId);
        try { handoff.recovered = await resumeRecovered(ctx, handoff); }
        catch (error) {
          handoff.error = error;
        }
      }
    } catch {
      workflow = new WorkflowAccess('local', { checkout: ctx.cwd });
      failure = 'workflow-selection-unknown';
      publishWorkflow(ctx.sessionManager, workflow);
    }
  });
  type RecoveredBuild = Awaited<ReturnType<typeof resolveBuild>>;
  type SimplifyRequest = { text: string; noPush: boolean };
  type PendingBuild = { run: RecoveredBuild; requestedCheckout?: string; revision?: string; simplify?: SimplifyRequest; interpretedRequest?: string };
  type Recovery = false | { run: RecoveredBuild; approvedEdits?: string };
  let pendingBuild: PendingBuild | undefined;
  let interpretRequest: { manager: ExtensionContext['sessionManager']; continue: () => Promise<string> } | undefined;
  let inspectedPublication: { task: string; pr: string } | undefined;
  const counts = (run: RecoveredBuild) => `${run.repairsUsed} used, ${run.limit} approved, ${run.limit - run.repairsUsed} available`;
  const taskEvidenceDetails = (run: RecoveredBuild) => run.evidenceDir
    ? `Canonical TASK evidence: ${run.evidenceDir}. Follow the handoff links recorded in the ledger.`
    : run.evidenceIssue;
  const publicationDetails = (run: RecoveredBuild, edits: string, all = false) => {
    const { pr, baseBranch, branch, head } = run.publication;
    const rows = edits.split('\n'), limit = all ? rows.length : 12;
    const legacy = run.legacyInput ? `\nThe original Land receipt did not record a publication.\nChanges since Land input ${run.legacyInput}:\n${publicationDiff(run.previous.base, run.legacyInput, head)}\n` : '';
    return `${run.task}: verified open ${pr}\n${branch} into ${baseBranch} at ${head}\nCheckout: ${run.checkout ?? run.previous.checkout}\nLedger: ${run.ledger}\n${taskEvidenceDetails(run)}\n${counts(run)}.\n${legacy}` +
      (edits ? `Pending local edits:\n${rows.slice(0, limit).join('\n')}${rows.length > limit ? '\n… Use git status for the rest.' : ''}` : 'No pending local edits.');
  };
  const continuation = (run: RecoveredBuild, revision?: string, checkout?: string) => {
    if (run.reserved) {
      const target = checkout ? `Use the original registered checkout ${checkout}.` :
        'Follow the project’s isolated checkout rules. Check for existing TASK work before allocating a checkout.';
      return `Resume initial preparation of the original ${run.task} Build in ${run.run}. Read the Build skill and verify prerequisites. ${target} Preserve the original scope and starting allowance. Write the first ledger.md (including Prepared start), context.md and attempts there. No stage has started. Stop if prior preparation or conflicting evidence appears.`;
    }
    const start = `Continue the original ${run.task} Build in ${run.run}, without expanding the original operator scope. Read the current Build skill, ${run.ledger}, ${run.context}, and the current canonical reports. ${taskEvidenceDetails(run)}`;
    if (run.closeout) {
      const { localHead, head, attempt, issue, localIssue, state, remoteHead, pr, isDraft, readinessOnly } = run.closeout;
      if (readinessOnly) {
        const remaining = issue || localIssue ? `Hold Land: ${issue ?? localIssue}.` :
          isDraft ? `Use Land to make the same PR ${pr} ready at ${remoteHead}, if authorized, then finish only eligible unfinished cleanup.` :
            `The same PR ${pr} is now ready at ${remoteHead}. Finish only eligible unfinished cleanup.`;
        return `${start} The saved Land result is historical. Original attempt: ${attempt}. Checkout: ${run.checkout}. Repair accounting: ${counts(run)}. ${remaining} Preserve the existing commits, branch, PR and independent reports. Do not commit, push, create a PR or repeat verified cleanup.`;
      }
      const delivery = issue ? `Publication is unverified: ${issue}. Hold only delivery effects that need this fact.` :
        state === 'closed' || state === 'merged' ? `The exact PR ${pr} is ${state}. Do not push, reopen or replace it; use the applicable ended-delivery or cleanup guidance.` :
        `Origin branch: ${remoteHead ?? 'absent'}; PR: ${pr ? `${pr} (${isDraft ? 'draft' : 'ready'})` : 'absent'}. Reuse verified effects; use Land for only the outstanding authorized ones.`;
      return `${start} Original Land attempt: ${attempt}. Checkout: ${run.checkout}. ${localHead ? `Verified local closeout: ${localHead}; current HEAD: ${head}.` : 'Local closeout identity is unverified.'} Repair accounting: ${counts(run)}. ${delivery} ${localIssue ? `Checkout: ${localIssue}. Resolve it before changing that checkout. ` : ''}Continue independently authorized local work, including an operator-directed administrative collision resolution, without another approval or Engineer debit. Preserve prior independent reports and verify their applicability against the resulting candidate; route substantive changes through normal independent acceptance. Do not repeat completed commits, pushes, PR creation or cleanup.`;
    }
    const scope = !run.scope || run.publication || run.reopening ? '' : ` Pi adopted the TASK scope commit ${run.scope.head} after ${run.scope.from}. Recorded operator decision: ${JSON.stringify(run.scope.decision)}. Reconcile the changed TASK and prior findings. Carry the exclusion and remaining obligations into each fresh assignment. Do not rerun the excluded check or count it as passed. Old verdicts do not accept the changed requirements.`;
    const prerequisite = admissionPrerequisite(run.previous);
    if (prerequisite) {
      const row = run.previous;
      const reopened = run.reopening && !run.publication ? ` The old PR ${run.reopening.merged.pr} and its acceptance are historical. Use the replacement checkout within any separate operator limits on checkout or publication.` : '';
      const retry = prerequisite === 'scope' || scope && row.role === 'land' ? ' Preserve pending work and recheck the exact branch and HEAD, clean checkout and adopted scope at preflight and binding. Use a fresh attempt for the same role with the original reservation; do not debit another repair.' : '';
      return `${start} The ${row.role} attempt at ${row.attempt} settled without starting its assignment. Verify its failed prerequisite before retrying that stage in ${row.checkout} on ${row.branch} at ${row.head}. Keep repair: ${row.repair} and ${counts(run)} unchanged. Prior reports and acceptance are unchanged.${reopened}${retry}${scope}`;
    }
    if (run.reopening && !run.publication) return `${start} ${run.reopening.merged.pr} merged into develop. The old PR and retired checkout are historical, and prior acceptance does not cover the reopened TASK. Use ${run.reopening.checkout} on ${run.reopening.branch}, prepared from origin/develop at ${run.reopening.onto}. Repair accounting: ${counts(run)}; recovery debits nothing. The replacement branch is for one new PR to develop. Honor any separate operator limits on checkout or publication before dispatch. ${run.merged ? 'Start with fresh Engineer (not a repair), then obtain fresh independent Review, applicable QA and authorized Land.' : run.previous?.publicationAdmissionError ? `Request a fresh ${run.previous.role} attempt only, on the same candidate with no repair charge. Do not replay the earlier attempt.` : 'Read the last settled replacement attempt and continue from verified progress without replaying it.'} Keep the old reports and role pins.`;
    if (!run.previous) return `${start} The native intake has no SDK dispatch. Pi verified the prepared candidate and starting allowance: ${counts(run)}. Use the original target and accounting for the first stage. If the prepared evidence conflicts, stop and reconcile the original ledger; do not start a replacement Build.`;
    const settled = `Reconcile the original ledger and prior findings with the settled ${run.previous.role} outcome at ${run.previous.attempt} in ${run.previous.checkout}.`;
    const published = !run.publication ? '' : ` Pi verified the original open PR ${run.publication.pr} into ${run.publication.baseBranch}, branch ${run.publication.branch}, at ${run.publication.head}. ${run.restoration ? `Use ${checkout ?? run.restoration.checkout}, not the retired checkout named in the original ledger and context. ` : ''}Keep all local edits. ${revision ? 'Start with a fresh Engineer in a new attempt on that head, with repair: false. ' : ''}A substantive revision needs fresh independent Review, applicable QA and exact revised-head hosted proof on this same PR.`;
    const next = run.publicationRetry
      ? `Pi rechecked the original publication and verified that the last worker never bound. Use a fresh ${run.previous.role} attempt only, on ${run.previous.branch} at ${run.previous.head}, with repair: false and unchanged accounting.`
      : run.reviewHead ? `${run.previous.admitted === false ? 'The previous stage did not bind to the candidate.' : 'The legacy Engineer did not record an output commit.'} Only fresh independent Review of current HEAD ${run.reviewHead} on the recorded branch can proceed, with the last stage's total, unchanged usage, and repair: false. Keep the old approval in history without applying it to this Review. After Review binds and settles, the operator can use /fight-repair-limit again.`
      : run.reopening && run.previous.publicationAdmissionError && !run.publication
        ? 'Pi rechecked the replacement and the previous Engineer never bound. Start a fresh Engineer attempt on this same replacement checkout with repair: false.'
        : run.scope?.afterEntry && run.scope.afterEntry === run.latest ? 'Dispatch fresh independent Review on the adopted commit now if no implementation remains. If implementation is still needed, dispatch Engineer; debit only an actual repair.'
          : 'Choose the next unfinished step from current evidence. Reconcile the ledger with the saved approval; do not seek it again.';
    return `${start} ${settled} Repair accounting for continuation: ${counts(run)}. Recovery does not debit a repair.${scope}${published} ${next} Never replay a settled stage or infer acceptance.${revision ? `\n\nOperator's requested revision:\n${revision}` : ''}`;
  };
  const locateBuild = (ctx: ExtensionContext, task: string, initialCheckout?: string, simplify = false) => {
    const directory = ctx.sessionManager.getSessionDir();
    return resolveBuild({ cwd: ctx.cwd, task, current: sessionId, initialCheckout, simplify,
      find: (cwd: string, id: string) => SessionManager.findById(cwd, id, directory) ?? SessionManager.findById(cwd, id) });
  };
  const selectRecovered = async (ctx: ExtensionContext, run: RecoveredBuild, requestedCheckout?: string,
    { edits, restore }: { edits?: string; restore?: boolean } = {}): Promise<boolean> => {
    const manager = ctx.sessionManager, entries = manager.getEntries();
    if (manager.getSessionId() !== run.parent || entries.findLast(entry => entry.type === 'custom' && buildCheckpoint(entry) && entry.data?.task === run.task && (!attemptEntry(entry) || entry.data.workflow === 'build'))?.id !== run.checkpoint ||
        !ownsBuild(run.taskDir, run.parent, run.run)) {
      throw new Error(`${run.task}: the run or its owning checkpoint changed while resuming.`);
    }
    if (run.reserved || run.needsScopeCheckpoint) {
      const current = await locateBuild(ctx, run.task, run.initialCheckout);
      if (!isDeepStrictEqual(run, current) || manager.getSessionFile() !== run.file) {
        throw Error('The original Build evidence changed. Recheck its session and run before continuing.');
      }
    }
    const proceed = workflow.resumeBuild({ entries, sessionId, checkpoint: run.reopening?.afterEntry && run.merged ? run.reopening.afterEntry : run.checkpoint,
      task: run.task, target: run.checkout ?? run.previous?.checkout,
      reserved: run.reserved, checkReserved: (checkout: string) => requireRegisteredCheckout(ctx.cwd, { checkout, base: run.base }),
      initialCheckout: run.initialCheckout,
      ...(restore ? { prepare: () => {
        run.restoration = prepareRestoration(run, (type: string, data: unknown) => pi.appendEntry(type, data), entries);
        run.checkout = run.restoration.checkout;
        run.publication = { ...run.publication, removed: false };
        return run.checkout;
      } } : run.merged ? { requestedCheckout,
        prepare: (authorize: (checkout: string) => void) => {
          run.reopening = prepareReopening(run, (type: string, data: unknown) => pi.appendEntry(type, data), entries, authorize);
          return run.reopening?.checkout;
        } } : {}) }, hasSkill, (role: string) => persistRole(role, run.initialCheckout ? run.checkpoint : undefined));
    if (!proceed) {
      ctx.ui.notify(`${run.task}: ${run.merged.pr} is merged, and this TASK is still done on origin/develop. ${counts(run)}. No replacement checkout or stage.`, 'info');
      return false;
    }
    adoptScope(run, (type: string, data: unknown) => pi.appendEntry(type, data), manager.getEntries());
    if (run.publication) recoveredPublications.set(manager, { entry: run.latest, publication: run.publication,
      context: run.context, prepared: run.prepared, legacyInput: run.legacyInput, edits });
    publishWorkflow(manager, workflow);
    return true;
  };
  const restorationPath = (run: RecoveredBuild) => run.publication?.removed ||
    (run.restoration && run.restoration.afterEntry === run.latest);
  const resumeRecovered = async (ctx: ExtensionContext, { run, requestedCheckout, revision, simplify, interpretedRequest }: PendingBuild): Promise<Recovery> => {
    const checkCleanupLimits = (verified: RecoveredBuild, restoring = false) => {
      if (!simplify) return;
      const limits = recordedSimplifyLimits(verified.ledger, verified.task, ctx.sessionManager.getEntries(), interpretedRequest);
      if (limits.unresolved) throw Error('The recorded operator authority is unresolved. Resolve it read-only before continuing cleanup.');
      if (limits.reviewOnly) throw Error('The recorded review-only limit holds cleanup. No changes or dispatch.');
      if (restoring && limits.noCheckout) throw Error('The recorded checkout limit holds restoration. Resolve the specific limit before restoring source.');
    };
    const saveSimplify = (verified: RecoveredBuild) => {
      const entries = ctx.sessionManager.getEntries();
      const active = activeSimplify(entries, verified.task);
      if (!simplify) {
        if (revision && verified.cleanNoOp && active) pi.appendEntry(simplifyType, { ...active.scope, superseded: true });
        return;
      }
      const request = { ...simplify, noPush: simplify.noPush || !!active?.scope.noPush || recordedSimplifyLimits(verified.ledger, verified.task, entries, interpretedRequest).noPush };
      if (active && !verified.cleanNoOp) {
        if (request.noPush && !active.scope.noPush) pi.appendEntry(simplifyType, { ...active.scope, noPush: true });
        return;
      }
      const { head, branch } = verified.publication ?? historyCandidate(verified.previous);
      const afterEntry = entries.findLast(entry => simplifyAttempt(entry, verified.task))?.id;
      if (!afterEntry) throw Error('The original Build attempt is missing');
      pi.appendEntry(simplifyType, { task: verified.task, context: verified.context, head, branch, afterEntry,
        ...request, interpretedRequest: interpretedRequest ?? active?.scope.interpretedRequest, restoredForCleanup: !!restorationPath(run) });
    };
    const recheck = () => locateBuild(ctx, run.task, undefined, !!simplify);
    let current = run;
    let approvedEdits: string | undefined;
    if (revision && restorationPath(run)) {
      current = await recheck();
      if (!isDeepStrictEqual(current, run)) throw Error('The original Build or exact open publication changed while resuming.');
      checkCleanupLimits(current, true);
      if (!await selectRecovered(ctx, current, requestedCheckout, { restore: true })) return false;
      saveSimplify(current);
      ctx.ui.notify(publicationDetails(current, ''), 'info');
      return { run: current };
    }
    if (revision) {
      recoveredPublications.delete(ctx.sessionManager);
      const edits = revisionEdits(run.previous.checkout);
      const pending = edits ? pendingRevision(run.previous) : undefined;
      const title = pending ? 'Continue the previous Engineer revision?' :
        run.legacyInput ? 'Confirm legacy revision base' : 'Pending local edits';
      const question = pending
        ? (pending.legacy ? 'This older attempt did not record file fingerprints. Inspect the diff, staged and untracked files yourself before confirming.'
          : 'These files match the last settled Engineer revision.') +
          '\nConfirm only if all the listed edits belong to this revision. Continue from them without carrying forward acceptance?'
        : (edits ? 'Set pending edits aside yourself without discarding them. Pi will recheck for a clean checkout.\n' : '') +
          (run.legacyInput ? 'Start new work from this exact head? Prior acceptance will not carry forward.' : 'Recheck the checkout?');
      const summary = pending ? publicationDetails(run, pending.files, true) : publicationDetails(run, edits);
      if ((!simplify && run.legacyInput || edits) && !await ctx.ui.confirm(title, summary + '\n' + question)) {
        ctx.ui.notify('Revision paused. No worker started and Pi did not change your edits.', 'info');
        return false;
      }
      current = await recheck();
      if (!isDeepStrictEqual(current, run)) {
        throw new Error('The original Build or exact publication changed. Verify the current run and PR before retrying the revision.');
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
    if (simplify && !revision && (!run.simplification || run.cleanNoOp)) {
      current = await recheck();
      if (!isDeepStrictEqual(current, run) || revisionEdits(run.previous.checkout)) {
        throw Error('The original Build or checkout changed. Preserve pending work and verify the cleanup subject.');
      }
    }
    checkCleanupLimits(current);
    if (!await selectRecovered(ctx, current, requestedCheckout, { edits: approvedEdits })) return false;
    saveSimplify(current);
    return { run: current, approvedEdits };
  };
  const recoveryPrompt = (ctx: ExtensionContext, { run, approvedEdits }: Exclude<Recovery, false>, revision?: string) => {
    const active = activeSimplify(ctx.sessionManager.getEntries(), run.task);
    const start = continuation(run, revision, sessionWorkflow(ctx.sessionManager)?.checkout) +
      (approvedEdits ? ' The operator confirmed the pending edits for this revision. Continue from them in place.' : '');
    if (!active) return start;
    const { scope, stages, engineer } = active;
    const next = engineer ? 'Continue only unfinished effects from the verified cleanup attempt. An unchanged clean Engineer result stops without Review, QA or Land.' :
      stages.length ? 'Reconcile the last attempt; retry only a proven admission refusal after its prerequisite is verified.' :
        'Start fresh Engineer at this head with repair: false, even if the old candidate was already accepted.';
    return `${start}\n\nRead the loaded simplify skill for this operator request: ${JSON.stringify(scope.text)}. Cleanup input: ${scope.head}. ${next} Keep original evidence, pins and accounting. ${scope.noPush ? 'Publication is excluded. Do not dispatch Land or push.' : 'Carry all existing limits from the ledger. Publish only within the operator’s authority.'}`;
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
      const { run, revision } = pending;
      let adopted = false;
      const handoff: PendingBuild & { from: string | undefined; recovered?: Recovery; error?: unknown } =
        { ...pending, from: ctx.sessionManager.getSessionFile() };
      try {
        if (typeof ctx.switchSession !== 'function') throw new Error('This Pi client cannot switch sessions through an extension. Resume the recorded Build session file to continue that run.');
        buildResumeHandoffs.set(run.parent, handoff);
        await ctx.switchSession(run.file, { withSession: async next => {
          try {
            if (handoff.error) throw handoff.error;
            const { recovered } = handoff;
            if (recovered === false) return;
            if (!recovered) throw new Error(`${run.task}: Pi did not reopen the recorded run checkpoint.`);
            adopted = true;
            showRecovered(next, recovered.run);
            await next.sendUserMessage(recoveryPrompt(next, recovered, revision));
          } catch (error) { next.ui.notify(error instanceof Error ? error.message : 'Build continuation unavailable.', 'warning'); }
        } });
      } catch (error) { if (!adopted) ctx.ui.notify(error instanceof Error ? error.message : 'Pi session switch unavailable.', 'warning'); }
      finally {
        buildResumeHandoffs.delete(run.parent);
        if (!adopted) releaseBuilds(run.parent, run.taskDir);
      }
    },
  });
  const queueBuildSwitch = (pending: PendingBuild) => setImmediate(() => {
    if (pendingBuild === pending) pi.sendUserMessage('/fight-build-resume-session', { expandPromptTemplates: true });
  });
  pi.registerTool({ name: 'fight_continue_simplify', label: 'Continue the current Simplify request',
    defaultActive: !childFactory,
    description: 'Continue the current interactive Simplify request after verifying that the one flagged Request row merely restates the actual original operator Build decision and adds no limits. Never call for a conflicting, restrictive, or uncertain decision, another request, or a ledger citation.',
    parameters: Type.Object({}, { additionalProperties: false }),
    async execute(_id, _args, _signal, _update, ctx) {
      const pending = interpretRequest;
      if (!pending || pending.manager !== ctx.sessionManager || isSdkSession(ctx.sessionManager)) {
        throw Error('No matching interactive Simplify request is awaiting interpretation');
      }
      interpretRequest = undefined;
      return { content: [{ type: 'text', text: await pending.continue() }] };
    },
  });
  pi.on('input', async (event, ctx) => {
    const binding = stageBinding(ctx.sessionManager);
    if (binding) {
      if (!stageIdentity({ sessionManager: ctx.sessionManager, model: ctx.model, thinkingLevel: ctx.thinkingLevel }, binding.parent)) {
        binding.failure = 'stage-initialized-admission-mismatch';
        return { action: 'handled' as const };
      }
      binding.admitted = true;
      return;
    }
    // SDK input may report "interactive" but is not an operator selection.
    if (isSdkSession(ctx.sessionManager)) return;
    if (event.source === 'interactive') interpretRequest = undefined;
    try {
      if (ctx.mode === 'tui' && event.source === 'interactive' && event.text.startsWith('/skill:work ')) {
        const requested = new WorkflowAccess('local', { checkout: ctx.cwd });
        requested.input(event.text, event.source, hasSkill);
        const { taskId: task } = requested;
        if (/^TASK-\d{5}$/.test(task ?? '')) {
          try {
            const base = agentOsBase(ctx.cwd);
            if (base) {
              const saved = workflow.savedWork({ entries: ctx.sessionManager.getEntries(), sessionId, task,
                checkout: requested.checkout });
              requireCanonicalRunRoot(base);
              const taskDir = buildTaskDir(base, task!), owner = workOwner(taskDir), owned = ownsBuild(taskDir, sessionId);
              if (!owned) claimBuild(taskDir, sessionId, owner);
              try {
                const target = selectTaskCheckout(base, task!, saved?.checkout ?? requested.checkout, !!saved);
                workflow.input(event.text, event.source, hasSkill, persistRole, { checkout: target.checkout,
                  kind: saved?.kind ?? (requested.checkout ? 'explicit' : 'default') });
                publishWorkflow(ctx.sessionManager, workflow);
                return { action: 'transform' as const, text: `${event.text}\n\n${selectedCheckout(task!, target)}` };
              } catch (error) { if (!owned) releaseBuilds(sessionId, taskDir); throw error; }
            }
          } catch (error) {
            ctx.ui.notify(error instanceof Error ? error.message : 'Work checkout unavailable.', 'warning');
            return { action: 'handled' as const };
          }
        }
      }
      const text = event.text.trim();
      // Only a complete, unqualified request can enter automatic revision intake.
      const plainRevision = /^(?:please )?(?:revise|change|fix) the (?:(?:validation|error|warning|success|help|confirmation) )?(?:message|wording|copy|title|description|summary|text|label) on this (?:PR|pull request)(?: \((TASK-\d{5})\))?\.?$/i;
      const ordinaryRevision = plainRevision.exec(text);
      // Only these unambiguous forms enter native Build recovery. Pi expands other explicit
      // selectors and qualified requests for conversational intake without a native write.
      const simplifyInput = /^\/skill:simplify(?: (TASK-\d{5}|feature\/task-\d{5}-[\w.-]+|https:\/\/github\.com\/[\w.-]+\/[\w.-]+\/pull\/[1-9]\d*))?( --no-push)?$/.exec(text) ??
        /^(?:please )?simplify (?:what we just shipped|the PR we just opened|this merged PR)(?: \((TASK-\d{5})\))?(?:[.;,] ((?:no push|do not push|don't push)))?\.?$/i.exec(text);
      const simplify = simplifyInput && hasSkill('simplify') ? { text, noPush: !!simplifyInput[2] } : undefined;
      if (ctx.mode === 'tui' && event.source === 'interactive' && (/^\/skill:build( |$)/.test(event.text) || ordinaryRevision || simplify)) {
        const revise = /^\/skill:build (TASK-\d{5}) --revise(?:\s+([\s\S]*))?$/.exec(text);
        let revision = ordinaryRevision ? text : revise?.[2]?.trim();
        if (revise && revision && /\b(?:do not|don't|never|without)\s+(?:create|allocate|restore|add|recreate)\b[^.!?;\n]*\b(?:worktree|checkout)\b|\b(?:just|only)\s+(?:tell|explain|describe)\b/i.test(revision)) {
          ctx.ui.notify('Your request limits checkout changes or asks for an explanation only. No Build work started.', 'info');
          return { action: 'handled' as const };
        }
        const published = ordinaryRevision ? [...new Set(ctx.sessionManager.getEntries().filter(entry => attemptEntry(entry) &&
          completedLand(entry.data) && entry.data.publication?.pr).map(entry => entry.data.task))] : [];
        const selector = simplify ? simplifyInput?.[1] : undefined;
        const explicitPR = selector?.startsWith('https://') ? selector : undefined;
        const prTarget = explicitPR ? simplifyPR(worktreeRoots(ctx.cwd)[0], explicitPR) : undefined;
        const explicitBranch = selector?.startsWith('feature/') ? selector : undefined;
        const namedTask = prTarget?.task ?? (ordinaryRevision?.[1] ?? explicitBranch?.slice(8, 18) ?? selector)?.toUpperCase();
        const completed = simplify ? [...new Set(ctx.sessionManager.getEntries().filter(entry => attemptEntry(entry) &&
          entry.data.workflow === 'build' && entry.data.executionSettled && entry.data.admitted &&
          entry.data.state === 'completed').map(entry => entry.data.task))] : [];
        const subject = simplify ? namedTask ?? inspectedPublication?.task ?? (completed.length === 1 ? completed[0] : undefined) :
          revise?.[1] ?? (ordinaryRevision && (namedTask ?? inspectedPublication?.task ?? (published.length === 1 ? published[0] : undefined)));
        if (simplify && !subject) return;
        if (ordinaryRevision && !subject) {
          ctx.ui.notify('Name the TASK for this PR so Pi can verify the original Build.', 'warning');
          return { action: 'handled' as const };
        }
        const selection = subject ? `/skill:build ${subject}` : event.text;
        let requested: ReturnType<typeof WorkflowAccess.parseInput>;
        try {
          requested = WorkflowAccess.parseInput(selection, event.source, hasSkill);
          if (!requested?.taskId) {
            ctx.ui.notify('Select one TASK with /skill:build TASK-NNNNN. Your workflow is unchanged.', 'warning');
            return { action: 'handled' as const };
          }
        } catch (error) {
          if ((error as { code?: string }).code !== 'workflow-subject-required') throw error;
          ctx.ui.notify('Use /skill:build TASK-NNNNN with a hyphen and five digits. Your workflow is unchanged.', 'warning');
          return { action: 'handled' as const };
        }
        if (/^TASK-\d{5}$/.test(requested.taskId ?? '')) {
          try {
            if (!ctx.isIdle() || pendingBuild) throw new Error('Wait for the current Pi operation to settle before selecting Build.');
            if (!ctx.sessionManager.getSessionFile()) throw new Error('Build needs a saved Pi session. Restart Pi without --no-session.');
            const task = requested.taskId!, manager = ctx.sessionManager;
            const command = `/skill:build ${task}`, scope = requested.buildScope;
            const explicit = scope ?? undefined;
            const locate = () => locateBuild(ctx, task, explicit, !!simplify);
            const run = await locate();
            const merged = run.merged ?? (!run.revisionReady && run.reopening?.merged);
            if (simplify && !run.file) return;
            if (simplify && (/simplify this merged PR\b/i.test(text) && !merged ||
                /simplify the PR we just opened\b/i.test(text) && !run.publication)) {
              throw Error('The requested publication does not match the current Build. Resolve the exact PR before work.');
            }
            if (prTarget) {
              const verified = run.publication ?? merged;
              if (verified?.pr !== explicitPR || ['head', 'branch', 'baseBranch'].some(key => verified[key] !== prTarget[key])) {
                throw Error('The requested PR does not match the verified Build publication');
              }
            }
            if (explicitBranch && explicitBranch !== (run.publication ?? merged ?? run.previous)?.branch) {
              throw Error('The requested branch does not match the verified Build');
            }
            const authorityHeld = (simplify || run.simplification && !run.cleanNoOp) && run.limits?.unresolved;
            const original = authorityHeld ? run.limits.originalRequest : undefined;
            const interpretable = simplify && !run.reopening && !run.simplification && original && !run.limits.reviewOnly &&
              !((merged || restorationPath(run)) && run.limits.noCheckout);
            const hold = () => ({ action: 'transform' as const, text: `/skill:simplify ${task}\n\nOperator request: ${text}\nThe recorded operator authority needs read-only resolution by the Build coordinator. Read the original Build ledger at ${run.ledger} and check the disputed effect against the actual operator decision in the owning conversation (${run.file}). Do not claim the run, change source, dispatch or publish through this hold. A ledger label, citation or coordinator summary cannot clear it. Preserve the original decisions and ask only about an effect that remains uncertain. No native writes or dispatch occurred.${interpretable ? `\nPi verified the original interactive Build intake. If the sole flagged Request row ${JSON.stringify(original.text)} just restates that decision and adds no restriction, call fight_continue_simplify now to carry out this operator request; do not ask for repeat approval. If the row contains a restriction or is unclear, do not call it.` : ''}` });
            const afterInterpretation = (proceed: (digest: string) => string | Promise<string>) => {
              interpretRequest = { manager, continue: async () => {
                const current = await locate();
                if (!isDeepStrictEqual(current, run) || manager.getSessionId() !== sessionId) {
                  throw Error('The original Build, operator notes or exact publication changed during interpretation. No work started.');
                }
                return proceed(original.digest);
              } };
              return hold();
            };
            if (authorityHeld && !interpretable) return hold();
            if ((simplify || run.simplification && !run.cleanNoOp) && run.limits?.reviewOnly) {
              return { action: 'transform' as const, text: `/skill:audit-simplify ${task}\n\nThe recorded review-only limit permits findings, not checkout changes, cleanup stages or publication. Leave the current assignment and files alone.` };
            }
            if (simplify && merged && !run.reopening) {
              if (run.limits?.noCheckout) throw Error('The recorded checkout limit holds follow-up preparation. Resolve the specific limit before allocating source.');
              const followUp = () => {
                checkBuildOwner(run.taskDir, sessionId);
                const limit = simplify.noPush || run.limits?.noPush ? ' Publication is excluded. Do not dispatch Land or push.' : '';
                return `/skill:simplify ${task}\n\nOperator request: ${text}\nVerified original merge: ${JSON.stringify(merged)}. Read the simplify skill and use a linked follow-up, not a reopening of ${task}.${limit}`;
              };
              return interpretable ? afterInterpretation(followUp) : { action: 'transform' as const, text: followUp() };
            }
            if (run.cleanNoOp && run.retirementPending) {
              return { action: 'transform' as const, text: `No cleanup commit for ${task}. Verify and finish only eligible guarded retirement of ${run.previous.checkout}, restored solely for that cleanup. Do not start another stage or publish. ${simplify || revision ? `After retirement, reconsider this request without replaying the no-op: ${JSON.stringify(text)}.` : ''}` };
            }
            if (run.cleanNoOp && ((!simplify && !revision) || simplify?.text === run.simplification?.scope.text)) {
              ctx.ui.notify(`${task}: No cleanup commit. The checkout outcome was verified; no stage or publication to replay.`, 'info');
              return { action: 'handled' as const };
            }
            if (run.simplification && !run.cleanNoOp && (revise || ordinaryRevision)) {
              throw Error('Reconcile the current cleanup attempt before starting a different revision.');
            }
            if (run.simplification?.noOp && !run.cleanNoOp) {
              throw Error('The cleanup checkout changed since Engineer. Preserve pending edits and reconcile the outcome before further work.');
            }
            const cleanup = simplify ?? (!run.cleanNoOp ? run.simplification?.scope : undefined);
            if (simplify) {
              if (!namedTask && inspectedPublication && inspectedPublication.pr !== run.publication?.pr) {
                throw Error('The inspected PR is not the Build’s current open publication. Resolve the exact PR before work.');
              }
              const active = run.cleanNoOp ? undefined : run.simplification;
              if (active?.engineer && (!active.engineer.settledCandidate || active.engineer.settledCandidate.head === active.scope.head)) {
                throw Error('The cleanup checkout has pending edits or an uncertain outcome. Preserve it and reconcile before further work.');
              }
              if (!active && (run.reserved || !run.previous || run.closeout || run.reopening || run.reviewHead || run.needsScopeCheckpoint ||
                  !run.revisionReady && (run.previous.role === 'land' || !run.previous.admitted || run.previous.state !== 'completed' ||
                    run.previous.role === 'engineer' && !run.previous.settledCandidate || revisionEdits(run.previous.checkout)))) {
                throw Error('Resolve the unfinished Build, pending edits or publication before starting simplification.');
              }
            }
            if (!revision && cleanup && run.revisionReady && (run.cleanNoOp || !run.simplification?.engineer)) revision = cleanup.text;
            if ((revise || ordinaryRevision) && merged) {
              ctx.ui.notify(`${task}: ${merged.pr} is merged and cannot be updated. Enter /skill:build ${task} to check the current TASK and continue any approved revision. No work started.`, 'info');
              return { action: 'handled' as const };
            }
            if ((revise || ordinaryRevision) && (!revision || !run.revisionReady)) {
              const closeout = run.closeout;
              if (closeout?.readinessOnly) throw new Error(`${task}: ${closeout.issue ?? `the exact PR ${closeout.pr} needs verified ready delivery`}. Use ${command} to check the outstanding Land work. No revision started.`);
              throw new Error(`${task}: revision needs a description and a verified, settled open ready PR. No work started.`);
            }
            if (ordinaryRevision && !namedTask && inspectedPublication && inspectedPublication.pr !== run.publication.pr) {
              throw new Error('The inspected PR is no longer the Build’s current publication. No work started.');
            }
            if (run.file) {
              if (!simplify && !run.simplification && run.revisionReady && !revision && !run.publication.removed && scope !== undefined) {
                const checkout = run.checkout ?? run.previous.checkout;
                if (explicit && explicit !== checkout) {
                  throw new Error(`${task}: requested checkout ${explicit} does not match the verified Build checkout ${checkout}.`);
                }
                inspectedPublication = { task, pr: run.publication.pr };
                ctx.ui.notify(publicationDetails(run, revisionEdits(checkout)), 'info');
                return { action: 'handled' as const };
              }
              const requestedCheckout = run.merged || run.initialCheckout ? explicit : undefined;
              if (scope !== null && !requestedCheckout) throw new Error(`Use ${command} without scope or checkout options to recover the original Build.`);
              if (run.publication?.removed && !revision && !cleanup) {
                inspectedPublication = { task, pr: run.publication.pr };
                ctx.ui.notify(`${task}: verified ${run.publication.pr} at ${run.publication.head}; ${counts(run)}. Land removed ${run.previous.checkout}. No checkout was selected.\nLedger: ${run.ledger}\n${taskEvidenceDetails(run)}\nTell Pi what to revise on this PR if you want to start work.`, 'info');
                return { action: 'handled' as const };
              }
              const restoring = restorationPath(run);
              if (cleanup && restoring && run.limits?.noCheckout) throw Error('The recorded checkout limit holds restoration. Resolve the specific limit before restoring source.');
              if (revise && revision && (restoring || run.restorationTransition) && !plainRevision.test(revision)) return;
              if (!cleanup && revision && (ordinaryRevision || restoring) && !await ctx.ui.confirm(
                run.publication.removed ? 'Authorize local worktree restoration?' : 'Start this PR revision?',
                `Request: ${revision}\n\nPi will claim the original Build for ${run.publication.pr}. ` +
                (run.publication.removed ? 'This can restore a local worktree on the original branch. If you previously asked to keep it retired, confirm only if you now authorize restoring it for this revision. ' :
                  restoring ? `Pi will reuse the restored checkout at ${run.checkout}. Confirm only if you authorize working there for this revision. ` : '') +
                'Your other limits still apply; this does not authorize publication.')) {
                ctx.ui.notify('Revision paused. No Build work started.', 'info');
                return { action: 'handled' as const };
              }
              const recover = async (interpretedRequest?: string) => {
                if ((!interpretedRequest && !ctx.isIdle()) || pendingBuild) throw Error('Wait for the current Pi operation to settle before resuming Build.');
                checkBuildOwner(run.taskDir, sessionId);
                const pending = { run, requestedCheckout, revision, simplify: cleanup, interpretedRequest };
                if (run.parent === sessionId) {
                  const owned = ownsBuild(run.taskDir, sessionId, run.run);
                  claimBuild(run.taskDir, sessionId, run.run);
                  try {
                    const recovered = await resumeRecovered(ctx, pending);
                    if (!recovered) {
                      if (!owned || run.merged) releaseBuilds(sessionId, run.taskDir);
                      return { action: 'handled' as const };
                    }
                    showRecovered(ctx, recovered.run);
                    const prompt = recoveryPrompt(ctx, recovered, revision);
                    return { action: 'transform' as const, text: recovered.run.reserved ? `${selection}\n\n${prompt}` : prompt };
                  } catch (error) {
                    if (!owned) releaseBuilds(sessionId, run.taskDir);
                    throw error;
                  }
                }
                claimBuild(run.taskDir, run.parent, run.run);
                pendingBuild = pending;
                if (!interpretedRequest) queueBuildSwitch(pending);
                return { action: 'handled' as const };
              };
              if (!interpretable) return await recover();
              return afterInterpretation(async digest => {
                const result = await recover(digest);
                return result.text ?? (pendingBuild ? 'Pi will switch to the owning Build session after this turn. Do not dispatch here.' :
                  'Pi did not select a checkout or dispatch work. Check the native notice.');
              });
            }
            checkBuildOwner(run.taskDir, sessionId);
            const base = agentOsBase(ctx.cwd);
            if (base) requireCanonicalRunRoot(base);
            const preparedRun = intakeRun(run.taskDir, sessionId);
            if (ownsBuild(run.taskDir, sessionId, workOwner(run.taskDir))) releaseBuilds(sessionId, run.taskDir);
            claimBuild(run.taskDir, sessionId, preparedRun);
            let target;
            try {
              if ((await locate()).file) throw new Error(`Build evidence appeared for ${task}. Enter /skill:build ${task} again to recover it.`);
              if (base) target = selectTaskCheckout(base, task, requested.checkout);
              workflow.input(event.text, event.source, hasSkill, persistRole, target ? { checkout: target.checkout,
                kind: requested.checkout ? 'explicit' : 'default' } : undefined);
              mkdirSync(preparedRun, { mode: 0o700 });
              pi.appendEntry(intakeType, { task, run: preparedRun, publicationRepo: originRepo(worktreeRoots(ctx.cwd)[0]) ?? null });
              publishWorkflow(manager, workflow);
            } catch (error) { releaseBuilds(sessionId, run.taskDir); throw error; }
            return { action: 'transform' as const, text: `${event.text}\n\n${target ? `${selectedCheckout(task, target)}\n` : ''}Native Pi reserved this Build's run at ${preparedRun}. Use that exact directory for the ledger, context and attempts.` };
          } catch (error) {
            ctx.ui.notify(error instanceof Error ? error.message : 'Build recovery unavailable.', 'warning');
            return { action: 'handled' as const };
          }
        }
      }
      if (workflow.input(event.text, event.source, hasSkill, persistRole)) {
        publishWorkflow(ctx.sessionManager, workflow);
      }
    } catch (error) {
      if (ctx.mode === 'tui' && event.source === 'interactive' && /^\/skill:(work|build|simplify)( |$)/.test(event.text)) {
        ctx.ui.notify(error instanceof Error ? error.message : 'Could not resolve the requested target.', 'warning');
        return { action: 'handled' as const };
      }
      // Pi can expand the request even when Fight cannot record its routing information.
    }
  });
  pi.registerCommand('fight-workflow', { description: 'Inspect workflow or explicitly select role engineer|reviewer|qa|land in native TUI',
    handler: async (args, ctx) => {
      const action = args.trim();
      if (action.startsWith('role ')) {
        if (isSdkSession(ctx.sessionManager)) return;
        try { workflow.select(action.slice(5).trim(), persistRole); publishWorkflow(ctx.sessionManager, workflow); }
        catch (error) { ctx.ui.notify(error instanceof Error ? error.message : 'Unknown workflow role.', 'warning'); }
      }
      const value = JSON.stringify(status(ctx), null, 2);
      if (ctx.hasUI) ctx.ui.notify(value, 'info');
      else console.error(`Fight workflow: ${value}`);
    } });
  installResumeRepair(pi, ctx => workflow.checkout ?? ctx.cwd, ctx => !isSdkSession(ctx.sessionManager));
  const currentAuthority = (ctx: ExtensionContext) => {
    const value = status(ctx);
    if ((value.stage && !value.stage.live) || sessionId !== ctx.sessionManager.getSessionId()) return;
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
  // Display the expanded question without changing the saved selection.
  pi.on('message_start', ({ message }, ctx) => {
    if (message.role !== 'user') return;
    const text = typeof message.content === 'string' ? message.content : message.content.find(part => part.type === 'text')?.text;
    const name = /^<skill name="(ask|what|audit-simplify)" location="/.exec(text ?? '')?.[1] ?? /^\/skill:(ask|what|audit-simplify)( |$)/.exec(text ?? '')?.[1];
    if (!name) return;
    question = name;
  });
  pi.on('agent_settled', ({ aborted }) => {
    question = undefined;
    interpretRequest = undefined;
    if (!pendingBuild?.interpretedRequest) return;
    if (!aborted) queueBuildSwitch(pendingBuild);
    else {
      const { run } = pendingBuild;
      pendingBuild = undefined;
      releaseBuilds(run.parent, run.taskDir);
    }
  });
  pi.on('session_shutdown', (event, ctx) => {
    const manager = ctx.sessionManager;
    recoveredPublications.delete(manager);
    interpretRequest = undefined;
    if (pendingBuild) { releaseBuilds(pendingBuild.run.parent, pendingBuild.run.taskDir); pendingBuild = undefined; }
    if (event.reason !== 'reload') releaseBuilds(manager.getSessionId(), undefined,
      dir => !outstandingAttempt(manager.getEntries().filter(entry => entry.type === 'custom' && attemptEntry(entry) &&
        typeof entry.data?.context === 'string' && resolve(entry.data.context, '../..') === dir)));
    closeWorkflow(manager);
  });
}
