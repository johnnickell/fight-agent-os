import { createHash } from 'node:crypto';
import { closeSync, constants, fstatSync, mkdirSync, openSync, readSync, readFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { isDeepStrictEqual } from 'node:util';
import { Type } from 'typebox';
import { SessionManager, type ExtensionAPI, type ExtensionContext } from '@earendil-works/pi-coding-agent';
import { adoptCandidate, adoptScope, buildCheckpoint, buildProjectSelection, buildResumeHandoffs, buildTaskDir, checkBuildOwner, claimBuild, confirmedScopeEdits, intakeRun, intakeType, ownsBuild, pendingRevision, prepareReopening, prepareRestoration, projectSwitchSubject, projectSwitchType, recordedSimplifyLimits, recoveredPublications, releaseBuilds, resolveBuild, revisionEdits, workOwner } from './build/repair-owner.mjs';
import { allowanceType, attemptEntry, buildRepairCount, historyCandidate, outstandingAttempt } from './build/history.mjs';
import { directRepairIncrease, repairApprovalError, saveRepairAllowance } from './build/repair-approval.ts';
import { activeSimplify, simplifyAttempt, simplifyType } from './build/simplify.mjs';
import { originRepo, simplifyPR } from './build/publication.mjs';
import { readCandidate, requireRegisteredCheckout, worktreeRoots } from './build/target.mjs';
import { WorkflowAccess, skillEffects } from './workflow/access.mjs';
import { requireCanonicalRunRoot, selectTaskCheckout } from './workflow/task-checkout.mjs';
import { projectRunbook, projectLifecycle, proposedProjectSelection, requireProjectLifecycle, retireDelivery, runProject, validateProjectSelection } from './workflow/project-command.mjs';
import { inChildSessionContext } from '../vendor/pi-subagents/src/child-context.ts';
import { closeWorkflow, stageIdentity, isSdkSession, publishWorkflow, rememberSdkSession, sessionWorkflow, stageBinding } from './build/authority.mjs';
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
  const childFactory = inChildSessionContext();
  let workflow = new WorkflowAccess();
  let sessionId = '', failure: string | undefined, question: string | undefined;
  let cleanupResume: { task: string; attempt: string } | undefined;
  const status = (ctx: ExtensionContext, task?: string) => {
    const binding = stageBinding(ctx.sessionManager);
    const buildTask = task ?? workflow.taskId;
    const attempts = ctx.sessionManager.getEntries().filter(entry => entry.type === 'custom' && attemptEntry(entry) &&
      entry.data?.task === buildTask && entry.data?.workflow === 'build');
    const pending = outstandingAttempt(attempts);
    const repairs = !pending ? buildRepairCount(ctx.sessionManager.getEntries(), buildTask) ?? null : null;
    return { state: 'active', reason: failure ?? null, phase: workflow.role,
      ...(buildTask ? { recordedBuild: { task: buildTask, repairs, unsettledAttempt: pending?.attempt ?? null } } : {}),
      workflow: { skill: workflow.skill, effect: question ? 'inspect' : skillEffects[workflow.skill], taskId: workflow.taskId,
        ...(question ? { question } : {}),
        checkout: workflow.checkout, ...(workflow.project && { project: workflow.project.slug }), launcherRole: workflow.launcher },
      ...(binding ? { stage: { role: binding.role, skill: binding.skill, task: binding.task, attempt: binding.attempt,
        parent: binding.parent, candidate: binding.head, evidenceBase: binding.base, evidenceDir: binding.evidenceDir, canonicalReport: binding.report,
        coordinator: binding.workflow, project: binding.project?.slug, sync: binding.sync, reviewPass: binding.reviewPass, effects: binding.effects, live: binding.live } } : {}) };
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
  pi.registerTool({ name: 'fight_project', label: 'Run the installed project command',
    description: 'Run fight-project for the original project, TASK and checkout. Use the installed project runbook. Retirement is limited to bound Land or the exact disposable QA checkout.',
    parameters: Type.Object({ action: Type.Union([Type.Literal('up'), Type.Literal('status'), Type.Literal('logs'), Type.Literal('stop'), Type.Literal('down')]),
      qaCheckout: Type.Optional(Type.String()) }, { additionalProperties: false }),
    async execute(_id, { action, qaCheckout }, _signal, _update, ctx) {
      const binding = stageBinding(ctx.sessionManager);
      if (!binding && cleanupResume && action === 'down' && qaCheckout === undefined && workflow.taskId === cleanupResume.task) {
        const approved = cleanupResume;
        cleanupResume = undefined;
        const run = await locateBuild(ctx, approved.task);
        const previous = run.previous;
        if (run.parent !== ctx.sessionManager.getSessionId() || previous?.attempt !== approved.attempt ||
            !previous.project || !run.evidenceDir || run.retirement?.state !== 'pending' || !ownsBuild(run.taskDir, run.parent, run.run)) {
          throw Error('The verified cleanup continuation changed; resume the original Build');
        }
        const publication = run.retirement.publication;
        const { result, hold } = await retireDelivery(previous, run.evidenceDir, () => publication);
        const { diagnostic: _diagnostic, ...record } = result;
        return { content: [{ type: 'text', text: JSON.stringify({ ...result, ...(hold && { hold }) }) }],
          details: { continuation: { attempt: previous.attempt, checkout: previous.checkout, publication }, result: record } };
      }
      if (!binding && workflow.skill === 'work' && workflow.project && workflow.checkout && workflow.taskId &&
          qaCheckout === undefined && ['up', 'status', 'logs'].includes(action)) {
        const base = worktreeRoots(ctx.cwd)[0], checkout = workflow.checkout, task = workflow.taskId;
        if (!ownsBuild(buildTaskDir(base, task), ctx.sessionManager.getSessionId())) throw Error('No active Work assignment');
        requireRegisteredCheckout(base, { base, checkout });
        const result = await runProject(workflow.project, { base, checkout, task, branch: readCandidate(checkout).branch }, action);
        return { content: [{ type: 'text', text: JSON.stringify(result) }], details: {} };
      }
      if (!binding?.live || !binding.admitted || !binding.project) throw Error('No active adopted project assignment');
      const qa = binding.role === 'qa' && action === 'down';
      if (qa !== (qaCheckout !== undefined)) throw Error('Disposable QA retirement needs its exact existing checkout');
      if (['stop', 'down'].includes(action) && !qa && !binding.effects.includes('owned-cleanup')) throw Error('Retirement is not in this assignment');
      if (action === 'up' && binding.checkout === binding.base && !binding.effects.includes('source')) throw Error('This assignment does not authorize main startup');
      const subject = qa ? { ...binding, checkout: qaCheckout, branch: `qa/${binding.task.toLowerCase()}/${binding.head}` } : binding;
      if (qa && (qaCheckout === binding.base || !qaCheckout?.startsWith('/') || resolve(qaCheckout) !== qaCheckout)) throw Error('Select the exact disposable QA checkout');
      const delivery = action === 'down' && !qa;
      if (delivery) {
        if (binding.retirementStarted) throw Error('This assignment already ran or is running retirement');
        binding.retirementStarted = true;
      }
      const { result, hold } = delivery && subject.checkout !== subject.base
        ? await retireDelivery(binding, binding.evidenceDir, binding.retirementPublication)
        : { result: await runProject(binding.project, subject, action, qa ? { oid: binding.head } : undefined) };
      if (delivery) {
        const { diagnostic: _diagnostic, ...record } = result;
        binding.projectRetirement = record;
      }
      return { content: [{ type: 'text', text: JSON.stringify({ ...result, ...(hold && { hold }) }) }], details: result };
    } });
  const hasSkill = (name: string) => pi.getCommands().some(command =>
    command.source === 'skill' && command.name === `skill:${name}`);
  const selectedCheckout = (task: string, { checkout, branch, head }: { checkout: string; branch: string; head: string }) =>
    `Native Pi selected ${checkout} on ${branch} at ${head} for ${task}. Pi’s working directory has not changed.`;
  pi.on('session_start', async (event, ctx) => {
    candidateInput = undefined;
    cleanupResume = undefined;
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
      if (!sdk && workflow.skill === 'build') {
        const entries = ctx.sessionManager.getEntries();
        const saved = entries.findLast(entry => entry.type === 'custom' && entry.customType === projectSwitchType &&
          entry.data?.task === workflow.taskId && entry.data?.parent === sessionId)?.data;
        if (saved) workflow.project = buildProjectSelection(entries, { ...saved, base: worktreeRoots(ctx.cwd)[0] }).project;
      }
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
  type Revision = { text: string; limits?: string };
  type SimplifyRequest = { text: string; noPush: boolean };
  type RepairIncrease = NonNullable<ReturnType<typeof directRepairIncrease>>;
  type PendingBuild = { run: RecoveredBuild; requestedCheckout?: string; revision?: Revision; afterTurn?: boolean;
    simplify?: SimplifyRequest; interpretedRequest?: string; increase?: RepairIncrease };
  type Recovery = false | { run: RecoveredBuild; approvedEdits?: string };
  let pendingBuild: PendingBuild | undefined;
  let candidateInput: { manager: ExtensionContext['sessionManager']; text: string } | undefined;
  let interpretRequest: { manager: ExtensionContext['sessionManager']; continue: () => Promise<string> } | undefined;
  let inspectedPublication: { task: string; pr: string } | undefined;
  const counts = (run: RecoveredBuild) => `${run.repairsUsed} used, ${run.limit} approved, ${run.limit - run.repairsUsed} available`;
  const repairLimitSteps = (run: RecoveredBuild) => {
    const total = run.limit + 1;
    if (run.reviewHead || run.refusals?.length || !Number.isSafeInteger(run.limit) || run.limit < 1 || run.repairsUsed !== run.limit) return '';
    if (!Number.isSafeInteger(total)) return '\nPi cannot store a higher repair total.';
    return `\nTo approve one more repair, enter this in the owning Pi session (it sets the total and starts no work):\n/fight-repair-limit ${run.task} ${total}\nAfter Pi confirms ${run.repairsUsed} used, ${total} approved and 1 available, resume separately:\n/skill:build ${run.task}`;
  };
  const taskEvidenceDetails = (run: RecoveredBuild) => run.evidenceDir
    ? `Canonical TASK evidence: ${run.evidenceDir}. Follow the handoff links recorded in the ledger.`
    : run.evidenceIssue;
  const publicationDetails = (run: RecoveredBuild, edits: string, all = false) => {
    const { pr, baseBranch, branch, head } = run.publication;
    const rows = edits.split('\n'), limit = all ? rows.length : 12;
    return `${run.task}: verified open ${pr}\n${branch} into ${baseBranch} at ${head}\nCheckout: ${run.checkout ?? run.previous.checkout}\nLedger: ${run.ledger}\n${taskEvidenceDetails(run)}\n${counts(run)}.\n` +
      (edits ? `Pending local edits:\n${rows.slice(0, limit).join('\n')}${rows.length > limit ? '\n… Use git status for the rest.' : ''}` : 'No pending local edits.');
  };
  const revisionLimits = (revision: Revision) => revision.limits ? `\n\nExisting operator limits:\n${revision.limits}` : '';
  const continuation = (run: RecoveredBuild, revision?: Revision, checkout?: string) => {
    if (run.reserved) {
      const target = checkout ? `Use the original registered checkout ${checkout}.` :
        'Follow the project’s isolated checkout rules. Check for existing TASK work before allocating a checkout.';
      return `Resume initial preparation of the original ${run.task} Build in ${run.run}. Read the Build skill and verify prerequisites. ${target} Preserve the original scope and starting allowance. Write the first ledger.md (including Prepared start), context.md and attempts there. No stage has started. Stop if prior preparation or conflicting evidence appears.`;
    }
    const recoveryAction = (row: NonNullable<RecoveredBuild['landRefusal']>) => row.admissionRecovery ?
      'The one continuation already ran. Resolve the new hold with its owner; do not retry it automatically.' :
      row.resumeInputs && ['stage-fight-extensions-unavailable', 'stage-prior-report-unverified', 'stage-report-retention-unverified'].includes(row.reason) ?
        `If this assignment is still authorized, use fight_build_continue_stage with task ${run.task} and attempt ${row.attempt}. Pi rechecks the original prerequisite and continues once if corrected. No second operator command.` :
        'Verify its original prerequisite before dispatching a fresh attempt.';
    const landHold = run.landRefusal ? ` Land did not start at ${run.landRefusal.attempt}. ${recoveryAction(run.landRefusal)} A fresh authorized Review or QA can work on the same clean retained head under its own report and admission rules. Do not revise source or change the PR while this admission is held.` : '';
    const holds = run.refusals?.filter(row => row !== run.landRefusal).map(row =>
      ` ${row.role} did not start at ${row.attempt}. Keep ${row.branch} at ${row.head}, repair: ${row.repair}, with unchanged usage. ${recoveryAction(row)}`).join('') ?? '';
    const start = `Continue the original ${run.task} Build in ${run.run}, without expanding the original operator scope. Read the current Build skill, ${run.ledger}, ${run.context}, and the current canonical reports. Reconcile any Local verification decision with the current TASK, branch, candidate and actual diff. If a decision changed only the scope of an evidence-only Review hold, retain the prior attempt and send fresh independent Review with unchanged repair accounting. ${taskEvidenceDetails(run)}${landHold}${holds}${holds ? ' Continue separately authorized work on the same head under its own admission rules; keep prior reports and acceptance unchanged by the refusal.' : ''}`;
    if (run.publicationIssue) {
      const head = run.deliveryHead ?? run.closeoutHead ?? historyCandidate(run.previous).head;
      return `${start} Hosted evidence is pending: ${run.publicationIssue}. Do not infer current PR state from an unavailable lookup. Choose authorized independent evidence work on ${head} in ${run.previous.checkout}. Hosted action and delivery cleanup wait for verification of the exact subject. Keep ${counts(run)} unchanged.`;
    }
    if (run.readinessHold) return `${start} ${run.readinessHold} The exact retained candidate is ${run.deliveryHead} in ${run.previous.checkout}. Continue authorized independent evidence work on it under the normal report rules. No source changes, PR writes, closeout or cleanup; do not infer delivery. Keep ${counts(run)} unchanged.`;
    if (!revision && run.retirement?.state === 'pending') {
      const { publication } = run.retirement;
      cleanupResume = { task: run.task, attempt: run.previous.attempt };
      return `${start} Pi verified Land readiness at ${publication.head} on ${publication.pr}. Read the installed runbook and call fight_project with action down once for the original assignment. Report its result; do not replay publication, setup or any stage. Keep ${counts(run)} unchanged.`;
    }
    if (run.closeout) {
      const { localHead, head, attempt, issue, localIssue, state, remoteHead, pr, isDraft, readinessOnly, removed } = run.closeout;
      if (readinessOnly) {
        const remaining = issue || localIssue ? `Hold Land: ${issue ?? localIssue}.` :
          isDraft ? `Use Land to make the same PR ${pr} ready at ${remoteHead}, if authorized, then finish only eligible unfinished cleanup.` :
            `Hold Land and cleanup until Build verifies the current readiness action for ${pr}.`;
        const local = removed ? 'Source and registration are already absent. Do not recreate or reattach the checkout.' :
          'Authorized local assessment can continue under its own checks.';
        return `${start} The saved Land result is historical. Original attempt: ${attempt}. Checkout: ${run.checkout}. Repair accounting: ${counts(run)}. ${remaining} ${local} Preserve the existing commits, branch, PR and independent reports. Do not commit, push, create a PR or repeat verified cleanup.`;
      }
      const delivery = issue ? `Publication is unverified: ${issue}. Hold only delivery effects that need this fact.` :
        state === 'closed' || state === 'merged' ? `The exact PR ${pr} is ${state}. Do not push, reopen or replace it; use the applicable ended-delivery or cleanup guidance.` :
        `Origin branch: ${remoteHead ?? 'absent'}; PR: ${pr ? `${pr} (${isDraft ? 'draft' : 'ready'})` : 'absent'}. Reuse verified effects; use Land for only the outstanding authorized ones.`;
      return `${start} Original Land attempt: ${attempt}. Checkout: ${run.checkout}. ${localHead ? `Verified local closeout: ${localHead}; current HEAD: ${head}.` : 'Local closeout identity is unverified.'} Repair accounting: ${counts(run)}. ${delivery} ${localIssue ? `Checkout: ${localIssue}. Resolve it before changing that checkout. ` : ''}Continue independently authorized local work, including an operator-directed administrative collision resolution, without another approval or Engineer debit. Preserve prior independent reports and verify their applicability against the resulting candidate; route substantive changes through normal independent acceptance. Do not repeat completed commits, pushes, PR creation or cleanup.`;
    }
    if (run.pendingAdoption) return `${start} The operator approved ${run.adoption.head} after ${run.adoption.from}. ${counts(run)}. Use fresh Standards and Spec Review on the adopted commit; the earlier verdict does not apply. Keep prior reports, findings and limits. Adoption did not start a worker or authorize a push or other delivery.`;
    const scope = !run.scope || run.publication || run.reopening ? '' : ` Pi adopted the TASK scope commit ${run.scope.head} after ${run.scope.from}. Recorded operator decision: ${JSON.stringify(run.scope.decision)}. Reconcile the changed TASK and prior findings. Carry the exclusion and remaining obligations into each fresh assignment. Do not rerun the excluded check or count it as passed. Old verdicts do not accept the changed requirements.`;
    if (run.delivery) return `${start} Delivery is unfinished on ${run.delivery.pr} into ${run.delivery.baseBranch}. Pi verified PR head ${run.publication.head} ${run.publication.draft ? 'in draft' : 'ready'}. The settled local candidate is ${run.deliveryHead}. ${run.closeoutHead ? `Land already recorded closeout ${run.closeoutHead}. Do not repeat it for unchanged work.` : 'No verified closeout. Resolve remaining prerequisites and send the missing closeout to authorized Land on this same draft.'} Recheck the exact PR and hold readiness while required hosted proof is pending or failed. Route missing evidence to its owner without a repair debit. ${run.landRefusal ? 'Keep the same candidate and repair count.' : `Repair only confirmed in-scope defects within the original authority and allowance (${counts(run)}); changed behavior needs fresh independent Review and applicable QA before Land, plus required hosted proof at the final head.`}`;
    if (run.reopening && !run.publication) return `${start} ${run.reopening.merged.pr} merged into develop. The old PR and retired checkout are historical, and prior acceptance does not cover the reopened TASK. Use ${run.reopening.checkout} on ${run.reopening.branch}, prepared from origin/develop at ${run.reopening.onto}. Repair accounting: ${counts(run)}; recovery debits nothing. The replacement branch is for one new PR to develop. Honor any separate operator limits on checkout or publication before dispatch. ${run.merged ? 'The replacement has no verified implementation yet. Assign fresh Engineer without a repair debit.' : 'Choose the next authorized action from the replacement candidate, current reports and outstanding prerequisites.'} Keep the old reports and role pins.`;
    if (!run.previous) return `${start} The native intake has no SDK dispatch. Pi verified the prepared candidate and starting allowance: ${counts(run)}. Use the original target and accounting for the first stage. If the prepared evidence conflicts, stop and reconcile the original ledger; do not start a replacement Build.`;
    const settled = `Reconcile the original ledger and prior findings with the settled ${run.previous.role} outcome at ${run.previous.attempt} in ${run.previous.checkout}.`;
    const published = !run.publication ? '' : ` Pi verified the original open PR ${run.publication.pr} into ${run.publication.baseBranch}, branch ${run.publication.branch}, at ${run.publication.head}. ${run.restoration ? `Use ${checkout ?? run.restoration.checkout}, not the retired checkout named in the original ledger and context. ` : ''}Keep all local edits. ${revision ? 'Start with a fresh Engineer in a new attempt on that head, with repair: false. ' : ''}A substantive revision needs fresh independent Review, applicable QA and exact revised-head hosted proof on this same PR.`;
    const next = run.reviewHead ? `The previous stage did not bind to the candidate. Only fresh independent Review of current HEAD ${run.reviewHead} on the recorded branch can proceed, with the last stage's total, unchanged usage, and repair: false. Keep the old approval in history without applying it to this Review. After Review binds and settles, the operator can request the increase again.`
      : run.scopeEdits ? 'Preserve the settled pending files and their staging. Assign only unfinished Work to a fresh Engineer on this checkout. Do not send pending edits to Review, QA or Land.'
        : run.scope?.afterEntry && run.scope.afterEntry === run.latest ? 'Dispatch fresh independent Review on the adopted commit now if no implementation remains. If implementation is still needed, dispatch Engineer; debit only an actual repair.'
          : 'Choose the next unfinished step from current evidence. Apply the Build skill and its linked finding standard before repair, carrying forward prior withdrawals. Focused reviewRetry, evidence recovery and ordinary implementation can proceed without a repair debit, even at the approved total. Charge only an Engineer assignment for named, confirmed Review or QA defects on this candidate. When those defects exist, a free request contains only one Independent work scope line; never put a confirmed fix there. Reconcile the ledger with saved approvals and corrections; do not seek them again.';
    const repairSteps = repairLimitSteps(run);
    return `${start} ${settled} Repair accounting for continuation: ${counts(run)}. Recovery does not debit a repair.${scope}${published} ${next} Do not repeat settled effects or infer acceptance from an outcome.${revision ? ` Carry every operator limit into the assignment and later stages. Confirmation of local work does not authorize publication.${revisionLimits(revision)}\n\nOperator's requested revision:\n${revision.text}` : ''}${repairSteps ? `\nOnly if a defect still needs a repair after the finding check and none are available, show the operator these steps. Use a different total if the operator explicitly requests a valid one. Do not enter the commands on their behalf.${repairSteps}` : ''}`;
  };
  const locateBuild = (ctx: ExtensionContext, task: string, initialCheckout?: string, simplify = false, repairIncrease = false,
    candidateApproval?: { head: string; paths: string[]; reason: string; decision: string }) => {
    const manager = ctx.sessionManager, directory = manager.getSessionDir();
    return resolveBuild({ cwd: ctx.cwd, task, current: sessionId, initialCheckout, simplify, repairIncrease, candidateApproval,
      find: (cwd: string, id: string) => (cwd === ctx.cwd && id === manager.getSessionId() ? manager.getSessionFile() : undefined) ??
        SessionManager.findById(cwd, id, directory) ?? SessionManager.findById(cwd, id) });
  };
  pi.registerCommand('fight-project-switch', {
    description: 'Confirm a corrected fight-project for the original Build before first runtime allocation',
    async handler(args, ctx) {
      const manager = ctx.sessionManager;
      const match = /^(TASK-\d{5}) +(?:"([^"\r\n]+)"|([^\s"]+))(?: +(?:"([^"\r\n]+)"|([^\s"]+)))?$/.exec(args.trim());
      if (!match || /[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]/u.test(args)) {
        ctx.ui.notify('Use /fight-project-switch TASK-NNNNN "/absolute/command-source" ["/absolute/registration-directory"]', 'warning');
        return;
      }
      const [, task, quotedSource, source, quotedRegistry, registry] = match;
      const next = `/skill:build ${task}`;
      let release: (() => void) | undefined;
      try {
        const checkSession = () => {
          if (ctx.mode !== 'tui' || !ctx.isIdle() || ctx.hasPendingMessages() || pendingBuild || childFactory ||
              isSdkSession(manager) || stageBinding(manager) || manager.getSessionId() !== sessionId || !manager.getSessionFile()) {
            throw Error('Use the original idle, saved Pi terminal session after its workers settle');
          }
        };
        checkSession();
        const run = await locateBuild(ctx, task);
        if (run.parent !== sessionId || run.file !== manager.getSessionFile() || !run.run || !run.project) {
          throw Error('Open the exact owning Build session with /resume; a worker or a different session cannot switch it');
        }
        const from = run.project;
        const to = proposedProjectSelection(from, quotedSource ?? source, quotedRegistry ?? registry ?? from.installation);
        if (to.source === from.source && to.installation === from.installation) {
          ctx.ui.notify(`${task}: ${from.command} is already selected. Nothing changed. Next: ${next}`, 'info');
          return;
        }
        if (run.projectSwitch) throw Error('This Build already has a confirmed switch; retain its selected installation');
        const owned = ownsBuild(run.taskDir, sessionId, run.run);
        if (!owned && ownsBuild(run.taskDir, sessionId)) throw Error('Another assignment still owns this TASK checkout');
        claimBuild(run.taskDir, sessionId, run.run);
        if (!owned) release = () => releaseBuilds(run.parent, run.taskDir);
        const checkOwner = () => {
          checkSession();
          const entries = manager.getEntries();
          const checkpoint = entries.findLast(entry => entry.type === 'custom' && buildCheckpoint(entry) &&
            entry.data?.task === task && (!attemptEntry(entry) || entry.data.workflow === 'build'))?.id;
          if (manager.getSessionFile() !== run.file || checkpoint !== run.checkpoint || !ownsBuild(run.taskDir, run.parent, run.run)) {
            throw Error('The owning Build checkpoint changed; inspect it before retrying');
          }
          return entries;
        };
        const inspect = async () => {
          if (!isDeepStrictEqual(await locateBuild(ctx, task), run)) throw Error('The original Build changed; inspect it before retrying');
          const subject = await projectSwitchSubject(run, checkOwner(), ctx.cwd);
          const installations = [validateProjectSelection(from, subject.base), validateProjectSelection(to, subject.base)];
          // Older executors have no allocation query. The successor reads the same native assignment and supplier.
          const verifyAllocation = async (selection: typeof to) => {
            const result = await runProject(selection, subject, 'allocation');
            if (!result.ok || result.checkout !== subject.checkout || !result.completed.includes('unallocated')) {
              throw Error(result.diagnostic ?? 'The lifecycle owner could not verify first allocation for this checkout');
            }
          };
          if (to.installation !== from.installation) await verifyAllocation({ ...from, source: to.source, command: to.command });
          await verifyAllocation(to);
          if (!isDeepStrictEqual(subject, await projectSwitchSubject(run, checkOwner(), ctx.cwd)) ||
              !isDeepStrictEqual(installations, [validateProjectSelection(from, subject.base), validateProjectSelection(to, subject.base)])) {
            throw Error('The checkout, pending edits, or installation changed during inspection');
          }
          return { subject, installations };
        };
        const before = await inspect();
        const { files, ...subject } = before.subject;
        const [current, proposed] = before.installations;
        const launcher = from.command === current.command ? '' : ` (launcher: ${from.command})`;
        const description = `${task}\nCheckout: ${subject.checkout}\nBranch and HEAD: ${subject.branch} at ${subject.head}\n` +
          `Current: ${current.command}${launcher} (registration: ${from.installation})\n` +
          `Proposed: ${proposed.command} (registration: ${to.installation})\n` +
          `Ingress supplier stays at ${from.supplier ?? from.installation}.\n` +
          `This saves the choice only. Afterward enter ${next} to continue.\n` +
          (files ? `Pending files (confirm they belong to this handoff):\n${files}` : 'No pending source edits.');
        if (!await ctx.ui.confirm('Switch this Build’s fight-project?', description)) {
          ctx.ui.notify(`${task}: switch declined; the saved installation is unchanged. Next: ${next}`, 'info');
          return;
        }
        if (!isDeepStrictEqual(before, await inspect())) throw Error('The confirmed checkout, edits, or installation changed; review the switch again');
        checkOwner();
        try {
          pi.appendEntry(projectSwitchType, { ...subject, parent: run.parent, run: run.run, afterEntry: run.checkpoint, from, to, confirmed: true });
        } catch {
          ctx.ui.notify(`${task}: Pi could not confirm the decision was saved. No work started. Reopen this exact session before retrying or continuing.`, 'warning');
          return;
        }
        if (workflow.skill === 'build' && workflow.taskId === task) {
          workflow.project = to;
          publishWorkflow(manager, workflow);
        }
        ctx.ui.notify(`${task}: saved ${to.command}. No work started. Next: ${next}`, 'info');
      } catch (error) {
        const reason = error instanceof Error ? error.message.replace(/\.$/, '') : 'Switch could not be verified';
        ctx.ui.notify(`${task}: ${reason}. No work started. To continue on the saved selection when safe: ${next}`, 'warning');
      } finally { release?.(); }
    },
  });
  const selectRecovered = async (ctx: ExtensionContext, run: RecoveredBuild, requestedCheckout?: string,
    { edits, restore }: { edits?: string; restore?: boolean } = {}): Promise<boolean> => {
    const manager = ctx.sessionManager, entries = manager.getEntries();
    if (manager.getSessionId() !== run.parent || entries.findLast(entry => entry.type === 'custom' && buildCheckpoint(entry) && entry.data?.task === run.task && (!attemptEntry(entry) || entry.data.workflow === 'build'))?.id !== run.checkpoint ||
        !ownsBuild(run.taskDir, run.parent, run.run)) {
      throw new Error(`${run.task}: the run or its owning checkpoint changed while resuming.`);
    }
    if (run.reserved || run.needsScopeCheckpoint || run.scopeEdits) {
      const current = await locateBuild(ctx, run.task, run.initialCheckout);
      if (!isDeepStrictEqual(run, current) || manager.getSessionFile() !== run.file) {
        throw Error('The original Build evidence changed. Recheck its session and run before continuing.');
      }
    }
    const project = run.project;
    let target = run.checkout ?? run.previous?.checkout;
    if (run.reserved && project) {
      if (run.initialCheckout && run.initialCheckout !== run.requestedCheckout) throw Error('Resume the original project assignment without a different checkout');
      target = entries.findLast(entry => entry.type === 'custom' && entry.customType === 'fight-workflow-role-v3' &&
        entry.data?.boundBuild === run.checkpoint && entry.data?.taskId === run.task)?.data.checkout;
      if (!target) target = selectTaskCheckout(run.base, run.task, run.requestedCheckout, false, project).checkout;
    }
    const proceed = workflow.resumeBuild({ entries, sessionId, checkpoint: run.reopening?.afterEntry && run.merged ? run.reopening.afterEntry : run.checkpoint,
      task: run.task, project, target,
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
        } } : {}) }, hasSkill, (role: string) => persistRole(role, run.initialCheckout || run.reserved && project ? run.checkpoint : undefined));
    if (!proceed) {
      ctx.ui.notify(`${run.task}: ${run.merged.pr} is merged, and this TASK is still done on origin/develop. ${counts(run)}. No replacement checkout or stage.`, 'info');
      return false;
    }
    adoptScope(run, (type: string, data: unknown) => pi.appendEntry(type, data), manager.getEntries());
    if (run.publication && !run.publicationIssue) recoveredPublications.set(manager, { entry: run.latest, publication: run.publication,
      context: run.context, prepared: run.prepared, edits });
    publishWorkflow(manager, workflow);
    return true;
  };
  const restorationPath = (run: RecoveredBuild) => run.publication?.removed ||
    (run.restoration && run.restoration.afterEntry === run.latest);
  const resumeRecovered = async (ctx: ExtensionContext, { run, requestedCheckout, revision, simplify, interpretedRequest, increase }: PendingBuild): Promise<Recovery> => {
    if (increase) {
      const manager = ctx.sessionManager, current = await locateBuild(ctx, run.task, undefined, false, true);
      const entries = manager.getEntries();
      const checkpoint = () => manager.getEntries().findLast(entry => entry.type === 'custom' && buildCheckpoint(entry) &&
        entry.data?.task === run.task && (!attemptEntry(entry) || entry.data.workflow === 'build'))?.id;
      if (!isDeepStrictEqual(run, current) || manager.getSessionId() !== run.parent || manager.getSessionFile() !== run.file ||
          checkpoint() !== run.checkpoint || !ownsBuild(run.taskDir, run.parent, run.run)) {
        throw Error('The original Build or its saved approval changed. Recheck the owning session before retrying.');
      }
      const replay = entries.findLast(entry => entry.type === 'custom' && entry.customType === allowanceType &&
        entry.data?.task === run.task && entry.data?.inputKey === increase.key);
      if (replay) {
        ctx.ui.notify(`${run.task}: this increase was already recorded; nothing changed. ${counts(run)}.${repairLimitSteps(run)}`, 'info');
        // Only continue a replay if nothing superseded the approval, including any stage dispatch.
        if (!increase.resume || replay.id !== run.checkpoint) return false;
      } else {
        if (!Number.isSafeInteger(increase.amount) || increase.amount < 1) throw Error('build-repair-limit-invalid');
        const total = increase.additive ? run.limit + increase.amount : increase.amount;
        saveRepairAllowance(pi, ctx, run.task, total, increase.key);
        run = { ...run, limit: total, checkpoint: checkpoint() };
        if (!increase.resume) return false;
      }
      if (!hasSkill('build')) throw Error('The increase is saved. Load the Build skill before continuing.');
    }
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
        'Pending local edits';
      const question = pending
        ? 'These files match the last settled Engineer revision.\nConfirm only if all the listed edits belong to this revision. Continue from them without carrying forward acceptance?'
        : (edits ? 'Set pending edits aside yourself without discarding them. Pi will recheck for a clean checkout.\n' : '') +
          'Recheck the checkout?';
      const summary = pending ? publicationDetails(run, pending.files, true) : publicationDetails(run, edits);
      if (edits && !await ctx.ui.confirm(title, summary + '\n' + question)) {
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
    const manager = ctx.sessionManager, pendingScope = current.scopeEdits;
    const confirmScope = pendingScope?.legacy && !isDeepStrictEqual(confirmedScopeEdits.get(manager), pendingScope);
    if (confirmScope && !await ctx.ui.confirm('Continue the settled Engineer work?',
      `The older handoff did not record an edit digest. Confirm only if these pending files belong to the settled Engineer work in ${current.previous.checkout}:\n${pendingScope.files}\nThis does not change the approved scope or accept the work.`)) {
      ctx.ui.notify('Build paused. No worker started and Pi did not change your edits.', 'info');
      return false;
    }
    if (!await selectRecovered(ctx, current, requestedCheckout, { edits: approvedEdits })) return false;
    if (pendingScope?.legacy) confirmedScopeEdits.set(manager, pendingScope);
    saveSimplify(current);
    return { run: current, approvedEdits };
  };
  const recoveryPrompt = (ctx: ExtensionContext, { run, approvedEdits }: Exclude<Recovery, false>, revision?: Revision) => {
    const active = activeSimplify(ctx.sessionManager.getEntries(), run.task);
    const start = continuation(run, revision, sessionWorkflow(ctx.sessionManager)?.checkout) +
      (run.projectSwitch ? `\n\nThe operator selected ${run.project.command} for this Build. Use the matching runbook ${projectRunbook(run.project)} and the bound lifecycle tools; the intake context is historical for this selection.` : '') +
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
  const queueBuildSwitch = (pending: PendingBuild) => {
    claimBuild(pending.run.taskDir, pending.run.parent, pending.run.run);
    pendingBuild = pending;
    if (!pending.afterTurn) setImmediate(() => { if (pendingBuild === pending) sendBuildSwitch(); });
  };
  const sendBuildSwitch = () => {
    if (pendingBuild) pi.sendUserMessage('/fight-build-resume-session', { expandPromptTemplates: true });
  };
  const resumeHere = async (ctx: ExtensionContext, pending: PendingBuild) => {
    const { run } = pending;
    const owned = ownsBuild(run.taskDir, sessionId, run.run);
    claimBuild(run.taskDir, sessionId, run.run);
    try {
      const recovered = await resumeRecovered(ctx, pending);
      if (recovered) { showRecovered(ctx, recovered.run); return recovered; }
      if (!owned || run.merged) releaseBuilds(sessionId, run.taskDir);
    } catch (error) {
      if (!owned) releaseBuilds(sessionId, run.taskDir);
      throw error;
    }
  };
  const reviseBuild = async (ctx: ExtensionContext, task: string, revision: Revision,
    options?: { pr: string; retainedOnly?: boolean; signal?: AbortSignal }) => {
    if (pendingBuild) throw Error('Wait for the current Build recovery to settle.');
    if (!hasSkill('build') || !ctx.sessionManager.getSessionFile()) throw Error('PR revision needs the Build skill and a saved Pi session.');
    if (!revision.text.trim()) throw Error('Describe the revision. No work started.');
    const run = await locateBuild(ctx, task);
    if (run.simplification && (!run.cleanNoOp || run.retirementPending)) {
      throw Error('Reconcile the current cleanup attempt before starting a different revision. No work started.');
    }
    const merged = run.merged ?? (!run.publication && run.reopening?.merged);
    if (merged) throw Error(`${task}: ${merged.pr} is merged and cannot be updated. Enter /skill:build ${task} to check the current TASK and continue any approved revision. No work started.`);
    if (!run.revisionReady) {
      const closeout = run.closeout;
      if (closeout?.readinessOnly) throw Error(`${task}: ${closeout.issue ?? `the exact PR ${closeout.pr} needs verified ready delivery`}. Use /skill:build ${task} to check the outstanding Land work. No revision started.`);
      throw Error(`${task}: revision needs a verified, settled open ready PR. No work started.`);
    }
    const { pr, removed, branch } = run.publication;
    if (options && pr !== options.pr) throw Error(`${task}: the original Build did not publish the requested PR. No work started.`);
    if (options?.signal?.aborted) return;
    if (restorationPath(run)) {
      if (options?.retainedOnly) throw Error('This revision is limited to a retained checkout. No work started.');
      const title = removed ? 'Restore the local checkout and start work?' : 'Reuse the restored checkout and start work?';
      const effect = removed ? `Restore the published head in an isolated checkout on ${branch}.` : `Reuse the restored checkout at ${run.checkout}.`;
      if (!await ctx.ui.confirm(title,
        `Claim the original Build for ${pr} and start local revision work. ${effect}` +
        `\n\nRequest: ${revision.text}${revisionLimits(revision)}\n\nDecline if this conflicts with an existing limit. ` +
        'Your limits still apply; this does not authorize publication.')) return;
    }
    if (options?.signal?.aborted) return;
    if (pendingBuild || (!options && !ctx.isIdle())) throw Error('Wait for the current Pi operation to settle before resuming Build.');
    checkBuildOwner(run.taskDir, sessionId);
    if (run.parent !== sessionId) {
      queueBuildSwitch({ run, revision, afterTurn: !!options });
      return { switching: true } as const;
    }
    const recovered = await resumeHere(ctx, { run, revision });
    if (recovered) return { prompt: recoveryPrompt(ctx, recovered, revision) } as const;
  };
  pi.registerTool({ name: 'fight_build_revise', label: 'Revise the original open PR', defaultActive: !childFactory,
    description: 'For a clear operator request to edit an already published PR, select the original Build by TASK and exact PR. Pass the complete revision verbatim and any existing limits separately. For explanations, status, proposals, unclear intent, or a checkout prohibition that rules out the operation, do not call this tool. Use retainedOnly if the operator allows work only in a retained checkout. Pi confirms restoration or reuse before claiming the Build. This tool grants no publication authority.',
    parameters: Type.Object({ task: Type.String({ pattern: '^TASK-\\d{5}$' }), pr: Type.String(), revision: Type.String(),
      limits: Type.Optional(Type.String()), retainedOnly: Type.Optional(Type.Boolean()) }, { additionalProperties: false }),
    executionMode: 'sequential',
    async execute(_id, { task, pr, revision, limits, retainedOnly }, signal, _update, ctx) {
      if (ctx.mode !== 'tui' || childFactory || isSdkSession(ctx.sessionManager) || stageBinding(ctx.sessionManager)) {
        throw Error('A PR revision must start in the coordinating terminal, not an SDK worker.');
      }
      const result = await reviseBuild(ctx, task, { text: revision, limits }, { pr, retainedOnly, signal });
      const text = result?.switching ? 'Pi will continue the original Build after this turn.' :
        result?.prompt ?? 'Revision paused. No Build work started.';
      return { content: [{ type: 'text', text }], details: {}, ...(result?.switching && { terminate: true }) };
    },
  });
  // Session switches require a native command. This one consumes only a pending, checked operation.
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
          } catch (error) { next.ui.notify(pending.increase ? repairApprovalError(error, run.task) :
            error instanceof Error ? error.message : 'Build continuation unavailable.', 'warning'); }
        } });
      } catch (error) { if (!adopted) ctx.ui.notify(error instanceof Error ? error.message : 'Pi session switch unavailable.', 'warning'); }
      finally {
        buildResumeHandoffs.delete(run.parent);
        if (!adopted) releaseBuilds(run.parent, run.taskDir);
      }
    },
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
  pi.registerTool({ name: 'fight_build_adopt_candidate', label: 'Adopt an approved Build candidate', defaultActive: !childFactory,
    description: 'In the original saved Build, adopt a committed direct child for fresh independent Review. Use only for a clear approval in the current interactive operator turn, after reading the complete diff and verifying every change is covered by the actual request and existing TASK scope. Pass only the paths whose complete changes are approved, the exact approved head and the reason. Never call for a question, unapproved change, scope amendment, interrupted Work or unfinished delivery. No worker starts or publication is authorized by this tool.',
    parameters: Type.Object({ task: Type.String({ pattern: '^TASK-\\d{5}$' }), head: Type.String({ pattern: '^[a-f0-9]{40}$' }),
      paths: Type.Array(Type.String(), { minItems: 1, uniqueItems: true }), reason: Type.String({ minLength: 1, maxLength: 4096 }) }, { additionalProperties: false }),
    executionMode: 'sequential',
    async execute(_id, { task, head, paths, reason }, signal, _update, ctx) {
      const input = candidateInput, manager = ctx.sessionManager;
      if (!input || input.manager !== manager || ctx.mode !== 'tui' || childFactory || isSdkSession(manager) || stageBinding(manager)) {
        throw Error('No current interactive operator request for candidate adoption in this terminal');
      }
      if (!hasSkill('build') || pendingBuild) throw Error('Load the Build skill in the original idle Build before adoption');
      const run = await locateBuild(ctx, task, undefined, false, false, { head, paths, reason, decision: input.text });
      if (signal?.aborted || input !== candidateInput || run.parent !== manager.getSessionId() || run.file !== manager.getSessionFile()) {
        throw Error('Candidate adoption needs the original saved Build. Open that session and continue there without changing Git.');
      }
      if (!run.proposedAdoption) {
        if (run.adoption?.head !== head) throw Error('No eligible pre-Land candidate to adopt; reconcile the original Build');
        return { content: [{ type: 'text', text: `${head} is already recorded in this Build. Check current Review before dispatch; do not repeat a settled stage. ${counts(run)}.` }] };
      }
      const owned = ownsBuild(run.taskDir, run.parent, run.run);
      claimBuild(run.taskDir, run.parent, run.run);
      try { adoptCandidate(run, manager.getEntries(), (type: string, data: unknown) => pi.appendEntry(type, data)); }
      catch (error) { if (!owned) releaseBuilds(run.parent, run.taskDir); throw error; }
      candidateInput = undefined;
      return { content: [{ type: 'text', text: continuation({ ...run, adoption: run.proposedAdoption, pendingAdoption: true }) }] };
    },
  });
  pi.on('input', async (event, ctx) => {
    candidateInput = undefined;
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
    if (ctx.mode === 'tui' && event.source === 'interactive' && !childFactory && !event.images?.length &&
        !event.streamingBehavior && ctx.isIdle() && event.text.trim() && !event.text.startsWith('/')) {
      candidateInput = { manager: ctx.sessionManager, text: event.text };
    }
    const increase = ctx.mode === 'tui' && event.source === 'interactive' && !childFactory && !event.images?.length
      ? directRepairIncrease(event.text) : undefined;
    if (increase) {
      const tasks = [...new Set(ctx.sessionManager.getEntries().flatMap(entry => attemptEntry(entry) && entry.type === 'custom' &&
        entry.data?.workflow === 'build' && entry.data.parent === sessionId ? [entry.data.task as string] : []))];
      const task = increase.task ?? (tasks.length === 1 && (!workflow.taskId || workflow.taskId === tasks[0]) ? tasks[0] : undefined);
      try {
        if (!task) throw Error('Which Build should receive the increase? Include its TASK ID (for example, “add three repairs for TASK-00001”).');
        if (pendingBuild || !ctx.isIdle() || event.streamingBehavior) throw Error('Wait for the active Pi operation before increasing the repair allowance.');
        if (!ctx.sessionManager.getSessionFile()) throw Error('A repair increase needs a saved Pi session.');
        const run = await locateBuild(ctx, task, undefined, false, true);
        if (!run.previous) throw Error('build-repair-history-required');
        if (pendingBuild || !ctx.isIdle()) throw Error('Wait for the active Pi operation before increasing the repair allowance.');
        checkBuildOwner(run.taskDir, sessionId);
        if (run.parent !== sessionId) queueBuildSwitch({ run, increase });
        else {
          const recovered = await resumeHere(ctx, { run, increase });
          if (recovered) return { action: 'transform' as const, text: recoveryPrompt(ctx, recovered) };
        }
      } catch (error) { ctx.ui.notify(repairApprovalError(error, task), 'warning'); }
      return { action: 'handled' as const };
    }
    try {
      if (ctx.mode === 'tui' && event.source === 'interactive' && event.text.startsWith('/skill:work ')) {
        const requested = new WorkflowAccess('local', { checkout: ctx.cwd });
        requested.input(event.text, event.source, hasSkill);
        const { taskId: task } = requested;
        if (/^TASK-\d{5}$/.test(task ?? '')) {
          try {
            const base = worktreeRoots(ctx.cwd)[0];
            const saved = workflow.savedWork({ entries: ctx.sessionManager.getEntries(), sessionId, task,
              checkout: requested.checkout });
            const project = requireProjectLifecycle(saved ? saved.project : projectLifecycle(base));
            requireCanonicalRunRoot(base);
            const taskDir = buildTaskDir(base, task!), owner = workOwner(taskDir), owned = ownsBuild(taskDir, sessionId);
            if (!owned) claimBuild(taskDir, sessionId, owner);
            try {
              const kind = saved?.kind ?? (requested.checkout ? 'explicit' : 'default');
              if (!saved) workflow.input(event.text, event.source, hasSkill, persistRole, { project, kind, pending: true });
              const target = selectTaskCheckout(base, task!, saved?.checkout ?? requested.checkout, saved?.admitted ?? false, project);
              workflow.input(event.text, event.source, hasSkill, persistRole, { checkout: target.checkout, project: target.project, kind });
              publishWorkflow(ctx.sessionManager, workflow);
              return { action: 'transform' as const, text: `${event.text}\n\n${selectedCheckout(task!, target)} Read the installed runbook at ${projectRunbook(target.project)} for ${target.project.slug}.` };
            } catch (error) { if (!owned) releaseBuilds(sessionId, taskDir); throw error; }
          } catch (error) {
            ctx.ui.notify(error instanceof Error ? error.message : 'Work checkout unavailable.', 'warning');
            return { action: 'handled' as const };
          }
        }
      }
      if (ctx.mode === 'tui' && event.source === 'interactive' && /^\/skill:build( |$)/.test(event.text)) {
        const revise = /^\/skill:build +(TASK-\d{5})\s+--revise(?:\s([\s\S]*))?$/.exec(event.text);
        if (revise) {
          if (!ctx.isIdle()) throw Error('Wait for the current Pi operation to settle before resuming Build.');
          const result = await reviseBuild(ctx, revise[1], { text: revise[2] ?? '' });
          if (result?.prompt) return { action: 'transform' as const, text: result.prompt };
          if (!result?.switching) ctx.ui.notify('Revision paused. No Build work started.', 'info');
          return { action: 'handled' as const };
        }
        if (/(?:^|\s)--revise(?=[=\s]|$)/.test(event.text)) {
          throw Error('Use /skill:build TASK-NNNNN --revise <request> to revise the original PR. No work started.');
        }
      }
      const text = event.text.trim();
      // Only these unambiguous forms enter native Build recovery. Pi expands other explicit
      // selectors and qualified requests for conversational intake without a native write.
      const simplifyInput = /^\/skill:simplify(?: (TASK-\d{5}|feature\/task-\d{5}(?:-[\w.-]+)?|https:\/\/github\.com\/[\w.-]+\/[\w.-]+\/pull\/[1-9]\d*))?( --no-push)?$/.exec(text) ??
        /^(?:please )?simplify (?:what we just shipped|the PR we just opened|this merged PR)(?: \((TASK-\d{5})\))?(?:[.;,] ((?:no push|do not push|don't push)))?\.?$/i.exec(text);
      const simplify = simplifyInput && hasSkill('simplify') ? { text, noPush: !!simplifyInput[2] } : undefined;
      if (ctx.mode === 'tui' && event.source === 'interactive' && (/^\/skill:build( |$)/.test(event.text) || simplify)) {
        const selector = simplify ? simplifyInput?.[1] : undefined;
        const explicitPR = selector?.startsWith('https://') ? selector : undefined;
        const prTarget = explicitPR ? simplifyPR(worktreeRoots(ctx.cwd)[0], explicitPR) : undefined;
        const explicitBranch = selector?.startsWith('feature/') ? selector : undefined;
        const namedTask = prTarget?.task ?? (explicitBranch?.slice(8, 18) ?? selector)?.toUpperCase();
        const completed = simplify ? [...new Set(ctx.sessionManager.getEntries().filter(entry => attemptEntry(entry) &&
          entry.data.workflow === 'build' && entry.data.executionSettled && entry.data.admitted &&
          entry.data.state === 'completed').map(entry => entry.data.task))] : [];
        const subject = simplify && (namedTask ?? inspectedPublication?.task ?? (completed.length === 1 ? completed[0] : undefined));
        if (simplify && !subject) return;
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
            const retirementHold = run.limits?.unresolved || run.limits?.reviewOnly || run.limits?.noCheckout
              ? 'The recorded operator authority does not allow checkout changes' : undefined;
            const retirement = run.cleanNoOp && run.retirementPending
              ? `No cleanup commit for ${task}. ${retirementHold
                ? `Retirement held for ${run.previous.checkout}: ${retirementHold}. Leave that checkout and its branch untouched.`
                : `Verify and finish only eligible guarded retirement of ${run.previous.checkout}, restored solely for that cleanup.`} Do not replay a stage or publish for the original cleanup.` : '';
            if (simplify && merged && !run.reopening) {
              if (run.limits?.noCheckout) throw Error('The recorded checkout limit holds follow-up preparation. Resolve the specific limit before allocating source.');
              const followUp = () => {
                checkBuildOwner(run.taskDir, sessionId);
                const limit = simplify.noPush || run.limits?.noPush ? ' Publication is excluded. Do not dispatch Land or push.' : '';
                return `/skill:simplify ${task}\n\nOperator request: ${text}\nVerified original merge: ${JSON.stringify(merged)}. Read the simplify skill and use a linked follow-up, not a reopening of ${task}.${limit}${retirement ? `\n\nSeparate unfinished local effect: ${retirement} Preserve any checkout protections and report a hold without blocking the independent linked follow-up.` : ''}`;
              };
              return interpretable ? afterInterpretation(followUp) : { action: 'transform' as const, text: followUp() };
            }
            if (retirement) {
              return { action: 'transform' as const, text: `${retirement}${simplify && !retirementHold ? ` After retirement, reconsider this request without replaying the no-op: ${JSON.stringify(text)}.` : ''}` };
            }
            if (run.cleanNoOp && (!simplify || simplify.text === run.simplification?.scope.text)) {
              ctx.ui.notify(`${task}: No cleanup commit. The checkout outcome was verified; no stage or publication to replay.`, 'info');
              return { action: 'handled' as const };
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
              if (!active && (run.reserved || !run.previous || run.closeout || run.delivery || run.readinessHold || run.refusals?.length ||
                  run.reopening || run.reviewHead || run.needsScopeCheckpoint ||
                  !run.revisionReady && (run.previous.role === 'land' || !run.previous.admitted || run.previous.state !== 'completed' ||
                    run.previous.role === 'engineer' && !run.previous.settledCandidate || revisionEdits(run.previous.checkout)))) {
                throw Error('Resolve the unfinished Build, pending edits or publication before starting simplification.');
              }
            }
            const revision = cleanup && run.revisionReady && (run.cleanNoOp || !run.simplification?.engineer) ? { text: cleanup.text } : undefined;
            if (run.file) {
              if (!simplify && !run.simplification && run.revisionReady && !revision && !run.publication.removed &&
                  scope !== undefined && (explicit || !run.retirement)) {
                const checkout = run.checkout ?? run.previous.checkout;
                if (explicit && explicit !== checkout) {
                  throw new Error(`${task}: requested checkout ${explicit} does not match the verified Build checkout ${checkout}.`);
                }
                ctx.ui.notify(publicationDetails(run, revisionEdits(checkout)), 'info');
                return { action: 'handled' as const };
              }
              const requestedCheckout = run.merged || run.initialCheckout ? explicit : undefined;
              if (scope !== null && !requestedCheckout) throw new Error(`Use ${command} without scope or checkout options to recover the original Build.`);
              if (!revision && !cleanup && run.retirement?.state === 'held') {
                ctx.ui.notify(`${task}: ${run.retirement.issue}. The original checkout is absent; no checkout was selected.\nLedger: ${run.ledger}\n${taskEvidenceDetails(run)}`, 'warning');
                return { action: 'handled' as const };
              }
              if (!revision && !cleanup && run.retirement?.state === 'complete') {
                const { publication } = run.retirement;
                inspectedPublication = { task, pr: publication.pr };
                ctx.ui.notify(`${task}: verified ${publication.pr} at ${publication.head}; ${counts(run)}. Retirement verified for ${run.previous.checkout}. No checkout was selected.\nLedger: ${run.ledger}\n${taskEvidenceDetails(run)}`, 'info');
                return { action: 'handled' as const };
              }
              const restoring = restorationPath(run);
              if (cleanup && restoring && run.limits?.noCheckout) throw Error('The recorded checkout limit holds restoration. Resolve the specific limit before restoring source.');
              const recover = async (interpretedRequest?: string) => {
                if ((!interpretedRequest && !ctx.isIdle()) || pendingBuild) throw Error('Wait for the current Pi operation to settle before resuming Build.');
                checkBuildOwner(run.taskDir, sessionId);
                const pending = { run, requestedCheckout, revision, simplify: cleanup, interpretedRequest, afterTurn: !!interpretedRequest };
                if (run.parent === sessionId) {
                  const recovered = await resumeHere(ctx, pending);
                  if (recovered) {
                    const prompt = recoveryPrompt(ctx, recovered, revision);
                    return { action: 'transform' as const, text: recovered.run.reserved ? `${selection}\n\n${prompt}` : prompt };
                  }
                } else queueBuildSwitch(pending);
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
            const base = worktreeRoots(ctx.cwd)[0];
            const project = { ...requireProjectLifecycle(projectLifecycle(base)), main: requested.checkout === base };
            requireCanonicalRunRoot(base);
            const preparedRun = intakeRun(run.taskDir, sessionId);
            if (ownsBuild(run.taskDir, sessionId, workOwner(run.taskDir))) releaseBuilds(sessionId, run.taskDir);
            claimBuild(run.taskDir, sessionId, preparedRun);
            let target;
            try {
              if ((await locate()).file) throw new Error(`Build evidence appeared for ${task}. Enter /skill:build ${task} again to recover it.`);
              mkdirSync(preparedRun, { mode: 0o700 });
              pi.appendEntry(intakeType, { task, run: preparedRun, publicationRepo: originRepo(base) ?? null,
                project, requestedCheckout: requested.checkout ?? null });
              const checkpoint = manager.getEntries().at(-1)?.id;
              target = selectTaskCheckout(base, task, requested.checkout, false, project);
              workflow.input(event.text, event.source, hasSkill, role => persistRole(role, checkpoint), { checkout: target.checkout,
                project: target.project, kind: requested.checkout ? 'explicit' : 'default' });
              publishWorkflow(manager, workflow);
            } catch (error) { releaseBuilds(sessionId, run.taskDir); throw error; }
            return { action: 'transform' as const, text: `${event.text}\n\n${selectedCheckout(task, target)} Read the installed runbook at ${projectRunbook(target.project)} for ${target.project.slug}.\nNative Pi reserved this Build's run at ${preparedRun}. Use that exact directory for the ledger, context and attempts.` };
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
  // Native retries precede this boundary; an extension continuation must not inherit approval.
  pi.on('agent_before_settle', () => { candidateInput = undefined; });
  pi.on('agent_settled', event => {
    candidateInput = undefined; // Aborts skip agent_before_settle.
    question = undefined;
    interpretRequest = undefined;
    if (!pendingBuild?.afterTurn) return;
    if (event.aborted) {
      releaseBuilds(pendingBuild.run.parent, pendingBuild.run.taskDir);
      pendingBuild = undefined;
    } else sendBuildSwitch();
  });
  pi.on('session_shutdown', (event, ctx) => {
    candidateInput = undefined;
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
