import { createHash } from 'node:crypto';
import { existsSync, lstatSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join, relative, sep } from 'node:path';
import { isDeepStrictEqual } from 'node:util';
import { performance } from 'node:perf_hooks';
import { fileURLToPath } from 'node:url';
import { bindStageSession, checkStageExtensions, isSdkSession, stageDefinition, stageIdentity } from './authority.mjs';
import { activeScope, admissionPrerequisite, admissionRefusal, attemptEntry, buildAdmissions, candidateAdoption, dirtyPrerequisiteCheckout, engineerRepairEvidence, outstandingAttempt, priorReportChangedError, priorReportReadError, reconcileStage, sdkTerminalStatus, stageHistory } from './history.mjs';
import { checkBuildOwner, checkPreparedStage, checkPublicationStage, checkScopeStage, checkSyncRepairAccounting, claimBuild, initialLandPublication, intakeType, ownsBuild, recordedSimplifyLimits, reopeningEntry, releaseBuilds, revisionEdits } from './repair-owner.mjs';
import { checkSimplifyStage } from './simplify.mjs';
import { revisionSnapshot } from './revision-edits.mjs';
import { capturePublication, landOutputHead, readinessObservation, recordLocalLand, verifyPublication, verifyReadyCleanup } from './publication.mjs';
import { projectRunbook, projectLifecycle } from '../workflow/project-command.mjs';
import { assessment, passInstructions, publishReview, reviewPasses, reviewPassPath, reviewSubject } from './review-pair.mjs';
import { canonical, git, readCandidate, requireCanonicalDirectories, requireRegisteredCheckout, taskEvidenceDir } from './target.mjs';
import { stageRole } from '../stage-roles.mjs';

import { syncInstructions, syncScope } from './sync.mjs';

const harness = fileURLToPath(new URL('../..', import.meta.url));
const requiredExtensions = ['workflow-extension.ts', 'build-stages-extension.ts'].map(path => join(harness, 'src', path));
const reportPath = ({ base, task, role }) => role === 'reviewer' ? join(base, '.runs/reviews', task, 'review.md') :
  role === 'qa' ? join(base, '.runs/qa', task, 'qa.md') : null;
const priorReportEvidence = (entries, subject, parent, report) => entries.findLast(entry => attemptEntry(entry) &&
  entry.data.task === subject.task && entry.data.parent === parent && entry.data.context === subject.context &&
  entry.data.admitted === true && entry.data.executionSettled === true && entry.data.role === subject.role &&
  entry.data.reportObservation?.changed === true && entry.data.reportObservation.path === report)?.data;
const fail = code => { throw new Error(code); };
const retainedReportPath = attempt => join(attempt, 'prior-report.md');
function requireVacantRetention(attempt) {
  if (lstatSync(retainedReportPath(attempt), { throwIfNoEntry: false })) {
    throw Object.assign(new Error('The retained report destination is already occupied'), { code: 'EEXIST' });
  }
}
const inside = (path, root) => path.startsWith(root + sep);
const documentBytes = path => {
  const stat = lstatSync(path);
  if (!canonical(path)) fail('stage-context-path-invalid');
  if (!stat.isFile() || stat.isSymbolicLink() || stat.size < 1 || stat.size > 128 * 1024) fail('stage-context-file-invalid');
  return readFileSync(path);
};
const document = path => documentBytes(path).toString('utf8');
const digest = value => createHash('sha256').update(value).digest('hex');
const localPasses = ['planning', 'php', 'frontend', 'browser_smoke', 'pi_harness'];

// Read the existing coordinator ledger, not examples in the TASK or worker requests.
function verificationDecision({ workflow, context, task, branch, head }) {
  if (!['build', 'sync'].includes(workflow)) return;
  let ledger;
  try { ledger = document(join(dirname(context), 'ledger.md')); }
  catch (error) { if (error.code === 'ENOENT') return; throw error; }
  let current;
  for (const [, text] of ledger.matchAll(/^- Local verification decision:[ \t]*(.*)$/gm)) {
    let row;
    try { row = JSON.parse(text); } catch { fail('stage-local-verification-decision-invalid'); }
    if (typeof row?.task !== 'string' || !/^TASK-\d{5}$/.test(row.task) || typeof row.branch !== 'string' || !row.branch ||
        typeof row.head !== 'string' || !/^[a-f0-9]{40}$/.test(row.head) || typeof row.decision !== 'string' || !row.decision.trim() ||
        !Array.isArray(row.passes) || row.passes.some(pass => !localPasses.includes(pass)) ||
        new Set(row.passes).size !== row.passes.length || typeof row.untested !== 'string' ||
        row.passes.length && !row.untested.trim()) fail('stage-local-verification-decision-invalid');
    if (row.task === task && row.branch === branch) current = row;
  }
  if (current?.head === head) return current;
}
const requestedWorkflow = request => request.standaloneReview ? 'review' : request.sync === undefined ? 'build' : 'sync';
const candidateHead = request => {
  const { head, branch } = readCandidate(request.checkout);
  if (branch !== request.branch) fail('stage-candidate-changed');
  return head;
};
const candidate = request => {
  if (candidateHead(request) !== request.head) fail('stage-candidate-changed');
};

/** Preflight a fresh stage, never choose the next stage or accept its evidence */
export function prepareStage(ctx, request, { registry }, recovery) {
  if (isSdkSession(ctx.sessionManager)) fail('stage-sdk-worker-cannot-dispatch');
  const workflow = requestedWorkflow(request), role = stageRole(request.role);
  if (!/^TASK-\d{5}$/.test(request.task) || !role) fail('stage-assignment-invalid');
  if (workflow === 'sync' && (!['engineer', 'land'].includes(role) || request.repair) ||
      workflow === 'review' && (role !== 'reviewer' || request.sync || request.repair || request.repairsUsed !== 0) ||
      role !== 'reviewer' && (request.reviewBase || request.reviewRetry)) fail('stage-workflow-scope-invalid');
  request = { ...request, role, workflow };
  const entries = ctx.sessionManager.getEntries();
  const reopened = workflow === 'build' && entries.findLast(entry => reopeningEntry(entry) && entry.data.task === request.task)?.data;
  const admissions = workflow === 'build' ? buildAdmissions(entries, request.task, reopened || undefined) : undefined;
  const refusals = [...(admissions?.holds.values() ?? [])];
  let publication;
  const checkPublication = () => publication ??= checkPublicationStage(ctx, request, entries, admissions);
  const refusal = stageHistory(entries, request, ctx.sessionManager.getSessionId(), () => {
    const binding = checkPublication();
    return binding?.publication ?? (binding?.closeout?.localHead ? binding.closeout : undefined);
  }, reopened, admissions);
  if (recovery && !isDeepStrictEqual(refusal, recovery)) throw reconcileStage(recovery);
  if (registry?.capabilities?.beforeSessionStart !== true || registry.capabilities.boundRootSession !== true ||
      typeof registry.spawn !== 'function' || typeof registry.getRecord !== 'function' || typeof registry.hasRunning !== 'function') fail('sdk-stage-capability-unavailable');
  if (registry.hasRunning()) fail('sdk-stage-work-already-running');
  requireRegisteredCheckout(ctx.cwd, request);
  const base = request.base;
  if (!canonical(recovery ? dirname(request.attempt) : request.attempt) ||
      !inside(request.attempt, join(base, '.runs/build', request.task))) fail('stage-attempt-outside-build');
  if (recovery && lstatSync(request.attempt, { throwIfNoEntry: false })) throw reconcileStage({ ...recovery, attempt: request.attempt });
  if (typeof request.branch !== 'string' || !request.branch || !/^[a-f0-9]{40}$/.test(request.head)) fail('stage-candidate-changed');
  candidate(request);
  if (typeof request.context !== 'string' || !inside(request.context, join(base, '.runs/build', request.task)) ||
      typeof request.record !== 'string' || !inside(request.record, request.checkout)) fail('stage-target-context-mismatch');
  const run = dirname(request.context);
  if (dirname(request.attempt) !== run || dirname(run) !== join(base, '.runs/build', request.task)) fail('stage-build-run-changed');
  const evidenceDir = taskEvidenceDir(base, request.task, run);
  requireCanonicalDirectories(evidenceDir, 'Task evidence directory');
  const sync = workflow === 'sync' ? syncScope(request, evidenceDir) : undefined;
  const scope = workflow === 'build' && activeScope(entries, request.task);
  const adoption = workflow === 'build' && candidateAdoption(entries, request.task);
  const publicationStage = checkPublication();
  const checkSimplify = () => {
    const current = ctx.sessionManager.getEntries();
    return checkSimplifyStage(current, request, () => {
      if (revisionEdits(request.checkout)) fail('Simplify requires a clean checkout; preserve pending edits');
    }, publicationStage?.closeout, () => recordedSimplifyLimits(join(run, 'ledger.md'), request.task, current));
  };
  const simplification = checkSimplify();
  const separatePublication = publicationStage?.publication || publicationStage?.reopening || publicationStage?.closeout;
  const checkScope = separatePublication ? undefined : checkScopeStage(request, entries);
  if (!checkScope) {
    if (admissionPrerequisite(refusal) === 'scope') throw reconcileStage(refusal);
    if (scope && role === 'land' && !separatePublication) fail('stage-task-scope-unverified');
  }
  checkPreparedStage(entries, request, ctx.sessionManager.getSessionId());
  const context = document(request.context), contextDigest = digest(context), task = document(request.record);
  if (git(dirname(request.context), 'rev-parse', '--show-toplevel') !== base ||
      git(dirname(request.record), 'rev-parse', '--show-toplevel') !== request.checkout) fail('stage-target-context-mismatch');
  if (!new RegExp(`\\b${request.task}\\b`).test(task)) fail('stage-task-identity-mismatch');
  const model = ctx.modelRegistry.find(request.provider, request.model);
  if (!model || model.provider !== request.provider || model.id !== request.model ||
      !['off', 'minimal', 'low', 'medium', 'high', 'xhigh', 'max'].includes(request.thinking) ||
      request.thinking !== 'off' && !model.reasoning) fail('stage-model-unavailable');
  if (!Number.isSafeInteger(request.timeout) || request.timeout < 1 || request.timeout > 21600) fail('stage-timeout-invalid');
  const requestFile = join(recovery?.attempt ?? request.attempt, 'request.md'), assignmentBytes = documentBytes(requestFile);
  const assignment = assignmentBytes.toString('utf8'), requestDigest = digest(assignment);
  if (recovery && recovery.requestDigest !== requestDigest) throw reconcileStage(recovery);
  if (refusal?.repair && refusal.requestDigest !== requestDigest) fail('Use the original reserved repair assignment on the exact candidate');
  const repairEvidence = engineerRepairEvidence(entries, request, ctx.sessionManager.getSessionId(), assignment, refusal, admissions);
  if (['sdk-outcome.json', 'events.jsonl', 'sessions', 'pi-exit-code', 'exit-code', 'process.json', 'progress.log']
    .some(path => existsSync(join(request.attempt, path)))) fail('stage-attempt-not-fresh');
  const governing = ctx.getSystemPrompt?.()?.trim();
  if (!governing) fail('stage-governing-context-missing');
  const instructions = [...governing.matchAll(/<project_context>\n([\s\S]*?)\n<\/project_context>/g)]
    .map(match => match[1].trim()).filter(Boolean);
  const report = reportPath(request);
  const reportBefore = reportSnapshot(report);
  const { publication: original, reopening, delivery, closeoutHead, replacementPublication, cleanupOnly, readinessHold, publicationIssue } = publication ?? {};
  const definition = stageDefinition(workflow, role, cleanupOnly ? 'cleanup-only' : sync?.action);
  if (!definition) fail('stage-assignment-invalid');
  const verification = verificationDecision(request);
  const checkRecoverySubject = (initial = false) => {
    if (recovery && (recovery.resumeInputs.snapshot !== revisionSnapshot(request.checkout).digest ||
        recovery.resumeInputs.contextDigest !== (initial ? contextDigest : digest(document(request.context))) ||
        !isDeepStrictEqual(recovery.verification, initial ? verification : verificationDecision(request)) ||
        (initial ? requestDigest : digest(document(requestFile))) !== recovery.requestDigest)) throw reconcileStage(recovery);
  };
  checkRecoverySubject(true);
  const pair = role === 'reviewer' ? prepareReviewPair(entries, request, ctx.sessionManager.getSessionId(),
    reviewInputs(context, task, instructions, verification)) : undefined;
  if (pair && Object.keys(pair.retained).length === 0 && !(registry.backgroundCapacity?.() >= 2)) fail('stage-review-concurrency-unavailable');
  const checkReview = workflow === 'build' && ['qa', 'land'].includes(role) ?
    (current, facts) => checkCurrentReview(current, request, verification, !!publication?.closeout, simplification, facts.noStarts,
      !!adoption && !separatePublication) : undefined;
  checkReview?.(entries, admissions);
  if (reopening && role === 'land' && !original && request.publicationBase !== reopening.merged.baseBranch) fail('stage-reopened-publication-base-changed');
  const closeout = publication?.closeout;
  const initial = workflow === 'build' && role === 'land' && !original && !closeout && !reopening ?
    () => initialLandPublication(request, ctx.sessionManager.getEntries(), relative(request.checkout, request.record)) : null;
  const expectedPublication = original ?? (role === 'land' && closeout ? closeout : undefined) ?? publication?.initial ?? initial?.();
  const retainReport = !!(original || reopening || scope || adoption || closeout || refusal || pair || simplification || verification ||
    entries.some(entry => attemptEntry(entry) && entry.data.context === request.context && entry.data.verification));
  const reportEvidence = retainReport && report ? priorReportEvidence(entries, request, ctx.sessionManager.getSessionId(), report)?.reportObservation : undefined;
  const publicationScope = publicationIssue ?
    `\nLocal evidence only at ${request.head}: ${publicationIssue}. Do not treat saved publication details as current. Report required hosted evidence as pending; do not change source, publish or perform delivery cleanup.` : readinessHold ?
    `\nEvidence only on the verified candidate at ${request.head}: ${readinessHold}. Follow the normal independent assessment and report rules. Do not infer or certify delivery, change source, push, change the PR, close out the TASK or perform delivery cleanup.` : cleanupOnly ?
    `\nCleanup only: ${original.pr} into ${original.baseBranch} is ready at ${original.head}. Recheck that exact publication. Finish only eligible cleanup already authorized by the operator. Do not edit or close out the TASK, commit, push, change the PR, mark it ready again, or change independent reports. If cleanup is held, report the exact obstacle and remaining effects.` : delivery ?
    `\nUnfinished delivery: ${delivery.pr} into ${delivery.baseBranch}; observed PR head ${original.head}. Keep the same PR. ${closeoutHead ? `Verified closeout ${closeoutHead}; do not repeat closeout. If already ready, do not mark it ready again.` : 'No verified closeout. Once acceptance and applicable prerequisites are verified, authorized Land may complete the missing closeout on this draft.'} ${request.head !== delivery.head ? 'The candidate differs from the original draft checkpoint. Do not carry over acceptance. If explicitly assigned and authorized, Work may supply the reviewed candidate on this same draft for hosted QA without changing source or marking ready.' : closeoutHead ? 'Verify the exact administrative delta before using the original implementation’s acceptance for delivery.' : 'Keep the independent reports for the unchanged implementation.'} A pending check or evidence gap does not authorize a repair. Land requires current independent acceptance, applicable QA and required hosted proof at the final head before readiness. Perform only the assigned, authorized effects.` : original ? `\nOriginal publication: ${original.pr} into ${original.baseBranch} at ${original.head}. Keep this PR, checkout, prior reports and uncommitted edits. ${publication.restoration ? 'Use the restored target above, not the retired path in the saved project context. ' : ''}${publication.continueEdits ? 'Continue from the pending changes confirmed by the operator. ' : ''}${role === 'land' ? 'Update only this PR after verifying new independent acceptance and the current PR head; never republish the original commit.' : 'The original acceptance does not cover a substantive revision.'}` : reopening ?
    `\nReopened Build: ${reopening.merged.pr} is merged and historical. Use this replacement target, not the old worktree or PR described in the original project context. The original acceptance does not apply. ${replacementPublication ? `Verified replacement ref: ${replacementPublication.head}${replacementPublication.pr ? `; draft: ${replacementPublication.pr}` : ''}. Recheck before any effect. ` : ''}${role === 'land' ? `Publish only the revised candidate on the replacement branch to ${reopening.merged.baseBranch} after verifying fresh independent acceptance.` : ''}` : '';
  const sameHeadPrerequisite = workflow === 'build' && role === 'engineer' && !request.repair &&
    (refusals.some(row => row !== refusal) || delivery && (original.draft || request.head !== delivery.head) ||
      reopening && !publication.revisionReady && !publication.restoration && request.head !== reopening.onto);
  const checkPrerequisiteCheckout = () => {
    if ((sameHeadPrerequisite || admissions?.checkoutRefusal && !request.repair) && revisionSnapshot(request.checkout).digest) fail(dirtyPrerequisiteCheckout);
  };
  checkPrerequisiteCheckout();
  const prerequisiteScope = sameHeadPrerequisite ? '\nSame-head prerequisite only. Keep source, reports and repair usage unchanged. Only verify the hosted subject or supply the exact missing non-force push or matching draft already authorized in the original request. Honor Review-only and no-push limits. Do not close out, mark ready, or clean up.' : '';
  const closeoutScope = closeout ? `\nRetained Land closeout ${closeout.localHead}; candidate ${closeout.head}; original attempt ${closeout.attempt}. ${role === 'land' ? `Publication observation: ${JSON.stringify(closeout)}. Verify the acceptance bridge and finish only missing authorized effects. ${closeout.readinessOnly ? 'Keep the exact PR and head. Do not commit, push or create a PR.' : 'Reuse any existing ref and PR.'}` : 'Preserve the accepted subject and do only the assigned work.'}` : '';
  const revisedScope = scope ? `\nRecorded TASK scope change (${scope.from} to ${scope.head}): ${JSON.stringify(scope.decision)}. Carry remaining requirements and findings into this assignment. Excluded checks are untested.` : '';
  const verificationScope = verification ? `\nRecorded local verification decision: ${JSON.stringify(verification)}. ${verification.passes.length ? `With Agent OS's local runner, use ${verification.passes.map(pass => `--exclude=${pass}`).join(' ')}. Do not prepare, rerun or claim receipts for excluded passes. Report exclusions and what stayed untested. If an independent obligation conflicts, name its source, keep it open and continue unrelated work.` : 'Normal local selection is restored; do not carry earlier exclusions forward.'} This does not waive confirmed defects, remaining checks, independent Review/QA, hosted requirements or publication limits.` : '';
  const qaEvidence = role === 'qa' ? '\nVerify the current independent Review before reporting readiness. Keep withdrawn or advisory Review findings out of the blockers; require fresh reproducible evidence for any new claim. Report each separate required failed or missing check and its owner. Never combine partial or failed checks into a pass. For prior report history, verify the supported producer and replay the rejection rather than treating hand-built history as a defect.' : '';
  const project = workflow === 'build' ? entries.find(entry => entry.customType === intakeType && entry.data.run === dirname(request.context))?.data.project :
    workflow === 'sync' ? undefined : projectLifecycle(base);
  const projectScope = project ? `\nProject: ${project.slug}. Read ${projectRunbook(project)}. Use the bound fight_project tool for applicable lifecycle actions, not raw shell retirement.` : '';
  const prompt = `Apply the resolved target context and owning ${definition.skill} skill. These facts do not grant authority.\nTarget: ${request.checkout}\nBranch: ${request.branch}\nCandidate: ${request.head}\nEvidence base: ${base}\nCanonical report: ${pair ? 'Only the bound pair publication may replace the canonical report' : report ?? 'Use the canonical handoff named in the request'}\nCanonical task run: ${evidenceDir}\nShared repairs: ${request.repairsUsed}/${request.repairLimit} consumed${projectScope}${publicationScope}${closeoutScope}${revisedScope}${prerequisiteScope}${verificationScope}${qaEvidence}\n\nProject context (${request.context}):\n${context}\n\nSelected record (${request.record}):\n${task}\n\nFresh independent assignment:\n${assignment}`;
  const checkRefusals = () => {
    if (workflow !== 'build') return;
    const current = ctx.sessionManager.getEntries();
    const next = current.findLast(entry => reopeningEntry(entry) && entry.data.task === request.task)?.data;
    const pending = outstandingAttempt(current.filter(entry => attemptEntry(entry) && entry.data.attempt !== request.attempt &&
      (entry.data.task === request.task || entry.data.checkout === request.checkout)));
    if (pending) throw reconcileStage(pending);
    const facts = buildAdmissions(current, request.task, next);
    if (!isDeepStrictEqual(next, reopened || undefined) || !isDeepStrictEqual([...facts.holds.values()], refusals) ||
        !isDeepStrictEqual(facts.checkoutRefusal, admissions.checkoutRefusal) ||
        !isDeepStrictEqual(facts.publicationRefusal, admissions.publicationRefusal)) fail('stage-admission-evidence-changed');
    if (refusal) checkReportRecovery(current, refusal);
    checkReview?.(current, facts);
  };
  const prepared = { workflow, sync, project, evidenceDir, publication, checkScope, checkSimplify, simplification, verification, retainReport, initial, expectedPublication, model, prompt, instructions, requiredExtensions, base, role,
    definition, report, reportBefore, reportEvidence, pair, refusal, checkRefusals, checkPrerequisiteCheckout, sameHeadPrerequisite,
    requestDigest, repairEvidence, checkRecoverySubject, assignmentBytes, contextDigest };
  if (lstatSync(join(request.attempt, 'dispatch.lock'), { throwIfNoEntry: false })) {
    throw reconcileStage({ ...request, parent: ctx.sessionManager.getSessionId() });
  }
  try {
    if (report && ['report', 'retention'].includes(admissionPrerequisite(refusal)) &&
        reportBefore.digest !== (refusal.priorReportExpected ?? reportEvidence)?.digest) fail('stage-prior-report-changed');
    priorReportBytes(prepared.report, prepared.reportBefore, prepared.reportEvidence, retainReport);
  } catch (error) {
    if (refusal) throw new Error(refusalHold(refusal, 'report'));
    return { ...prepared, priorReportError: error.message };
  }
  try { requireVacantRetention(request.attempt); }
  catch (error) { return { ...prepared, retentionError: error }; }
  return prepared;
}

// This observes refreshed canonical bytes and their bound owner, NOT a verdict.
// Build must read the actual report, candidate, independence, findings and limits.
function reportSnapshot(path) {
  if (!path) return null;
  try { return { path, digest: digest(documentBytes(path)) }; }
  catch { return { path, digest: null }; }
}

function priorReportBytes(report, before, expected, retain = true) {
  if (!report || !retain) return;
  let bytes;
  try { bytes = documentBytes(report); }
  catch (error) {
    if (error.code === 'ENOENT' && !expected && !before.digest) return;
    fail(priorReportReadError);
  }
  const hash = digest(bytes);
  if (hash !== before.digest || expected && hash !== expected.digest) {
    fail(priorReportChangedError);
  }
  return bytes;
}

function preserveReport(prepared, attempt, bytes) {
  if (!bytes) return;
  const path = retainedReportPath(attempt), hash = digest(bytes), expected = prepared.reportEvidence;
  writeFileSync(path, bytes, { flag: 'wx', mode: 0o600 });
  if (digest(documentBytes(path)) !== hash) throw new Error('Could not verify the retained prior report bytes');
  return { path, digest: hash, canonical: prepared.report, ...(expected && { ownerSession: expected.ownerSession, candidate: expected.candidate }) };
}

function refusalHold(row, prerequisite) {
  const subject = `Hold ${row.role} on ${row.head} (${row.attempt})`;
  if (prerequisite === 'scope') {
    return `${subject}: ${row.scopeAdmissionError}. Preserve pending work. Retry only after Pi verifies the adopted revision on the original clean checkout.`;
  }
  if (prerequisite === 'extensions') {
    return `${subject}: the current Pi process has not verified the Fight workflow and Build stage extensions for this role. The Pi operator must check extension loading and use safe-boundary adoption if the required extensions are missing.`;
  }
  if (prerequisite === 'retention') {
    const path = retainedReportPath(row.attempt);
    const collision = retentionCollision(row);
    const failure = collision ? 'the prior report backup path is occupied' : 'could not save or verify the prior report backup';
    const proof = row.state === 'not-started' || collision ? 'verify that the recorded destination is unoccupied without discarding existing evidence' :
      'verify that the retained copy at the recorded destination matches the saved report digest';
    return `${subject}: ${failure} at ${path}. The Build coordinator must check the attempt storage and ${proof} before retrying.`;
  }
  return `${subject}: cannot verify the prior canonical report at ${row.report ?? reportPath(row)}. Its original ${row.role} report owner must reconcile the original bytes and their candidate and session identity against the saved evidence. Do not dispatch again while this is unverified.`;
}

const continuable = prerequisite => ['extensions', 'report', 'retention'].includes(prerequisite);
function admissionNext(row, prerequisite) {
  const hold = refusalHold(row, prerequisite);
  return row.admissionRecovery ? `${hold} The one continuation already ran.` :
    row.resumeInputs && continuable(prerequisite) ?
      `${hold} The coordinator can use fight_build_continue_stage on this refusal to check the correction and continue in the original Build.` : hold;
}

const retentionCollision = row => row.reportRetentionCode === 'EEXIST' ||
  !row.reportRetentionCode && /^EEXIST:/.test(row.reportRetentionError);

function checkReportRecovery(entries, row) {
  let prerequisite = admissionPrerequisite(row);
  if (!prerequisite || prerequisite === 'extensions' || prerequisite === 'scope') return;
  try {
    const report = reportPath(row);
    const owner = priorReportEvidence(entries, row, row.parent, report);
    const expected = owner?.reportObservation, before = row.priorReportExpected ?? expected;
    if (prerequisite === 'retention') {
      if (row.state === 'not-started' || retentionCollision(row)) requireVacantRetention(row.attempt);
      else {
        let backupDigest = row.priorReportExpected?.digest;
        // Only older write failures omitted the expected snapshot. Use the original bound owner's evidence, not the refusal's observation.
        if (row.reason === 'stage-prior-report-unverified' && !Object.hasOwn(row, 'priorReportExpected')) {
          prerequisite = 'report';
          if (!report || !owner || owner.workflow !== row.workflow || owner.base !== row.base || owner.route !== row.route ||
              typeof owner.session !== 'string' || !owner.session || expected.ownerSession !== owner.session ||
              !/^[a-f0-9]{40}$/.test(owner.head) || expected.candidate !== owner.head || !/^[a-f0-9]{64}$/.test(expected.digest)) {
            fail('stage-prior-report-identity-unverified');
          }
          backupDigest = expected.digest;
          prerequisite = 'retention';
        }
        if (digest(documentBytes(retainedReportPath(row.attempt))) !== backupDigest) fail('stage-report-retention-unverified');
      }
      prerequisite = 'report';
    }
    if (report) {
      if (before?.path !== report || (before.digest !== null && !/^[a-f0-9]{64}$/.test(before.digest)) ||
          expected && (!owner.session || expected.ownerSession !== owner.session || expected.candidate !== owner.head) ||
          before.ownerSession && (!expected || before.ownerSession !== expected.ownerSession || before.candidate !== expected.candidate)) {
        fail('stage-prior-report-identity-unverified');
      }
      priorReportBytes(report, before, expected);
    } else if (admissionPrerequisite(row) === 'report') fail('stage-prior-report-identity-unverified');
  } catch { throw new Error(refusalHold(row, prerequisite)); }
}

/** Verify recovery without opening a worker session, reserving an attempt or changing a report */
async function checkAdmissionRecovery(ctx, task, registry, row) {
  const history = () => ctx.sessionManager.getEntries().filter(entry => attemptEntry(entry) &&
    (entry.data.task === task || entry.data.checkout === row.checkout));
  const entries = history(), parent = ctx.sessionManager.getSessionId();
  if (row.parent !== parent) throw reconcileStage(row);
  requireRegisteredCheckout(ctx.cwd, row);
  candidate(row);
  const prerequisite = admissionPrerequisite(row);
  if (prerequisite === 'extensions') {
    try {
      await registry.checkExtensions(ctx, stageDefinition('build', row.role).agent, row.checkout,
        loaded => checkStageExtensions(loaded, requiredExtensions));
    } catch { throw new Error(refusalHold(row, 'extensions')); }
  } else checkReportRecovery(entries, row);
  if (ctx.sessionManager.getSessionId() !== parent || !isDeepStrictEqual(entries, history())) throw reconcileStage(row);
  candidate(row);
  return { from: row.attempt, prerequisite,
    ...(prerequisite === 'extensions' ? { loaded: requiredExtensions } :
      row.priorReportExpected ? { report: row.priorReportExpected } : {}),
    ...(prerequisite === 'retention' && { backup: retainedReportPath(row.attempt),
      state: row.state === 'not-started' || retentionCollision(row) ? 'vacant' : 'verified' }) };
}

const reviewIO = { documentBytes, digest, snapshot: reportSnapshot };
const reviewScope = (row, request, parent) => row?.parent === parent &&
  ['workflow', 'task', 'context', 'checkout', 'base', 'branch', 'head'].every(key => row[key] === request[key]);

function reviewInputs(context, task, instructions, verification) {
  return digest(JSON.stringify([context, task, instructions, ...(verification ? [verification] : [])]));
}

function prepareReviewPair(entries, request, parent, inputs) {
  const subject = { ...reviewSubject(request), inputs };
  const latest = entries.findLast(entry => attemptEntry(entry) && reviewScope(entry.data, request, parent) &&
    entry.data.executionSettled && entry.data.role === 'reviewer' && entry.data.reviewPair)?.data;
  const same = latest && isDeepStrictEqual(latest.reviewSubject, subject);
  let retry = request.reviewRetry;
  const retained = {};
  if (retry) {
    const challenged = same && latest.reviewPair.passes[retry.pass];
    if (!reviewPasses.includes(retry.pass) || !retry.findings?.trim() || !challenged) fail('stage-review-challenge-unverified');
    retry = { ...retry, previous: challenged.path, digest: challenged.digest };
  } else if (same && latest.state !== 'completed' && latest.reviewPair.challenge &&
      !latest.reviewPair.passes[latest.reviewPair.challenge.pass]) retry = latest.reviewPair.challenge;
  if (same && (retry || latest.state !== 'completed')) {
    if (!isDeepStrictEqual(JSON.parse(document(join(latest.attempt, 'sdk-outcome.json'))), latest)) fail('stage-review-outcome-unverified');
    for (const pass of reviewPasses) {
      if (pass === retry?.pass) continue;
      const result = latest.reviewPair.passes[pass];
      if (!result) continue;
      try {
        if (assessment(result.path, pass, subject.head, reviewIO).digest === result.digest) retained[pass] = result;
      } catch { /* Only an intact pass may be reused. */ }
    }
  }
  if (retry && assessment(retry.previous, retry.pass, subject.head, reviewIO).digest !== retry.digest) fail('stage-review-assessment-changed');
  // If only publication failed, give a fresh Spec owner publication custody, not both passes.
  if (reviewPasses.every(pass => retained[pass])) delete retained.spec;
  return { subject, retained, retry };
}

function checkCurrentReview(entries, request, verification, closeout, simplification, noStarts, adopted) {
  const latestRole = role => entries.findLast(entry => attemptEntry(entry) && entry.data.workflow === 'build' &&
    entry.data.task === request.task && entry.data.context === request.context && entry.data.role === role &&
    entry.data.head === request.head && entry.data.executionSettled === true && !noStarts.has(entry.data) &&
    (!adopted || ['branch', 'base', 'checkout'].every(key => entry.data[key] === request[key])))?.data;
  const latest = latestRole('reviewer');
  const qa = request.role === 'land' && latestRole('qa');
  if (qa && !isDeepStrictEqual(qa.verification, verification)) fail('stage-current-qa-verification-scope-required');
  if (!closeout && !isDeepStrictEqual(latest?.verification, verification)) fail('stage-current-review-verification-scope-required');
  // Historical single-owner reports retain their existing readers and rules.
  if (adopted && !latest?.reviewSubject) fail('The adopted Build needs fresh independent Review of the current candidate');
  if ((adopted || request.role === 'land' || simplification || verification || latest?.verification) && latest?.reviewSubject &&
      (latest.reviewPair?.verdict !== 'accept' || latest.state !== 'completed' ||
      latest.reviewSubject.snapshot !== revisionSnapshot(request.checkout).digest ||
      !latest.reportObservation?.digest || latest.reportObservation.digest !== reportSnapshot(reportPath({ ...request, role: 'reviewer' })).digest)) {
    fail('stage-current-review-pair-required');
  }
}

async function runReviewPair(pi, ctx, request, options, prepared, assignment, identity, save) {
  const { subject, retained, retry } = prepared.pair;
  const { inputs, ...snapshot } = subject;
  const selected = reviewPasses.filter(pass => !retained[pass]), publisher = selected.at(-1);
  const passes = { ...retained }, workers = {};
  const { report, reportBefore } = prepared;
  const check = () => {
    candidate(request);
    if (!isDeepStrictEqual(reviewSubject(request), snapshot) ||
        reviewInputs(document(request.context), document(request.record), prepared.instructions, verificationDecision(request)) !== inputs) {
      fail('stage-review-subject-changed');
    }
    if (reportSnapshot(report).digest !== reportBefore.digest) fail('stage-review-canonical-changed');
  };
  let priorReport, retentionChecked = false;
  const retain = () => {
    check();
    if (retentionChecked) return;
    priorReport = preserveReport(prepared, request.attempt, priorReportBytes(report, reportBefore, prepared.reportEvidence));
    retentionChecked = true;
  };
  const seal = fields => {
    const outcome = { ...identity, acceptance: false, reviewPair: { passes, publisher, workers,
      ...(retry && { challenge: retry }) }, ...(priorReport && { priorReport }), ...fields };
    save(outcome);
    return outcome;
  };
  let executionSettled = true;
  try {
    requireCanonicalDirectories(dirname(report), 'Review report directory');
    mkdirSync(dirname(report), { recursive: true, mode: 0o700 });
    for (const pass of selected) mkdirSync(join(request.attempt, pass), { mode: 0o700 });
    options.dispatched?.(identity);
    save({ ...identity, state: 'dispatched', acceptance: false });
    executionSettled = false;
    const settled = await Promise.allSettled(selected.map(async pass => {
      const attempt = join(request.attempt, pass), path = reviewPassPath(request.attempt, pass);
      const worker = { ...assignment, attempt, sessionDir: join(attempt, 'sessions'), report: null, reviewPass: pass,
        evidenceDir: attempt, effects: ['inspect', 'checks', 'review-pass-report'] };
      const prompt = passInstructions(pass, subject, path, retry?.pass === pass ? retry : null, pass === publisher);
      const outcome = await runWorker(pi, ctx, request, { ...options, dispatched: undefined }, {
        ...prepared, report: null, prompt: `${prepared.prompt}\n\n${prompt}`,
      }, worker, { ...identity, pass, attempt }, value => writeFileSync(join(attempt, 'sdk-outcome.json'),
        JSON.stringify(value, null, 2) + '\n', { mode: 0o600 }), { pass, check, retain });
      workers[pass] = outcome;
      if (!outcome.admitted || !outcome.executionSettled || outcome.state !== 'completed' || outcome.reason || !outcome.session) return;
      try {
        check();
        const { digest, verdict } = assessment(path, pass, subject.head, reviewIO);
        passes[pass] = { pass, session: outcome.session, path, digest, verdict };
      } catch (error) { outcome.assessmentError = error.message; }
    }));
    executionSettled = settled.every(row => row.status === 'fulfilled') && Object.values(workers).every(worker => worker.executionSettled);
    const owner = workers[publisher];
    const observed = { id: owner?.id ?? null, session: owner?.session ?? null, effective: owner?.effective ?? null,
      admitted: Object.values(workers).some(worker => worker.admitted), executionSettled, upstreamStatus: owner?.upstreamStatus ?? null };
    if (!executionSettled || reviewPasses.some(pass => !passes[pass])) {
      const refusal = ['stage-fight-extensions-unavailable', 'stage-publication-changed', 'stage-task-scope-changed',
        'stage-report-retention-unverified'].includes(owner?.reason) &&
        Object.values(workers).every(row => !row.admitted && row.reason === owner.reason);
      return seal({ ...observed, state: executionSettled ? 'error' : 'uncertain',
        ...(refusal && owner.publicationAdmissionError && { publicationAdmissionError: owner.publicationAdmissionError }),
        ...(refusal && owner.scopeAdmissionError && { scopeAdmissionError: owner.scopeAdmissionError }),
        ...(refusal && owner.reportRetentionError && { reportRetentionError: owner.reportRetentionError,
          reportRetentionCode: owner.reportRetentionCode ?? null, priorReportExpected: prepared.reportEvidence ?? reportBefore }),
        reason: refusal ? owner.reason : 'stage-review-assessments-incomplete' });
    }
    check();
    const publication = publishReview({ request, subject: snapshot, passes, publisher, report, before: reportBefore, io: reviewIO });
    return seal({ ...observed, state: 'completed', reason: null, reportObservation: publication.reportObservation,
      reviewPair: { passes, publisher, workers, verdict: publication.verdict, ...(retry && { challenge: retry }) } });
  } catch (error) {
    return seal({ executionSettled, admitted: Object.values(workers).some(worker => worker.admitted),
      state: executionSettled ? 'error' : 'uncertain', reason: /^[a-z-]+$/.test(error.message) ? error.message : 'stage-review-publication-unverified' });
  }
}

/** Use the saved assignment; the coordinator may name a refusal, not a replacement subject */
export function continueStage(pi, ctx, { task, attempt }, options) {
  if (isSdkSession(ctx.sessionManager)) fail('stage-sdk-worker-cannot-dispatch');
  const entries = ctx.sessionManager.getEntries();
  const attempts = entries.filter(entry => attemptEntry(entry) && entry.data.task === task && entry.data.workflow === 'build');
  const index = attempts.findLastIndex(entry => entry.data.attempt === attempt);
  if (index < 0) fail('No matching refusal in this Build session. Open the original Build.');
  const row = attempts[index].data;
  if (row.parent !== ctx.sessionManager.getSessionId()) throw reconcileStage(row);
  const pending = outstandingAttempt(entries.filter(entry => attemptEntry(entry) &&
    (entry.data.task === task || entry.data.checkout === row.checkout)));
  if (pending) throw reconcileStage(pending);
  if (attempts.some(entry => entry.data.admissionRecovery?.from === attempt)) {
    fail('This refusal was already continued. Read the linked attempt before taking another action.');
  }
  if (row.admissionRecovery) fail('This refusal is already from a continuation. Reconcile the new hold before any further dispatch.');
  if (!admissionRefusal(attempts, index) || !continuable(admissionPrerequisite(row)) ||
      !row.resumeInputs || !Object.hasOwn(row.resumeInputs, 'snapshot')) throw reconcileStage(row);
  const { record, timeout, publicationBase, reviewBase, reviewRetry } = row.resumeInputs;
  const { role, checkout, head, base, branch, context, provider, model, thinking, repair, repairsUsed, repairLimit } = row;
  return runStage(pi, ctx, { record, timeout, publicationBase, reviewBase, reviewRetry, task, role, checkout, head, base, branch,
    context, provider, model, thinking, repair, repairsUsed, repairLimit,
    attempt: join(dirname(attempt), `continue-${digest(attempt).slice(0, 20)}`) }, options, row);
}

/** Execute one independently bound stage through the bundled upstream manager */
export async function runStage(pi, ctx, request, options, recovery) {
  const registry = options.registry;
  if (isSdkSession(ctx.sessionManager)) fail('stage-sdk-worker-cannot-dispatch');
  const prepared = prepareStage(ctx, request, options, recovery);
  request = { ...request, role: prepared.role, workflow: prepared.workflow };
  let admissionRecovery;
  if (prepared.refusal) {
    if (recovery) checkBuildOwner(dirname(dirname(request.context)), ctx.sessionManager.getSessionId());
    const proof = await checkAdmissionRecovery(ctx, request.task, registry, prepared.refusal);
    if (recovery) admissionRecovery = proof;
    options.signal?.throwIfAborted();
    if (registry.hasRunning()) fail('sdk-stage-work-already-running');
    prepared.checkRecoverySubject();
    prepared.publication?.check();
    if (prepared.repairEvidence) {
      const assignment = document(join(recovery?.attempt ?? request.attempt, 'request.md'));
      const current = engineerRepairEvidence(ctx.sessionManager.getEntries(), request, ctx.sessionManager.getSessionId(), assignment, prepared.refusal);
      if (digest(assignment) !== prepared.requestDigest || !isDeepStrictEqual(current, prepared.repairEvidence)) {
        fail('stage-repair-evidence: the confirmed assignment changed during recovery; verify it before retrying');
      }
    }
  }
  const parent = ctx.sessionManager.getSessionId();
  const runDir = dirname(request.context), taskDir = dirname(runDir);
  if (prepared.sync) {
    prepared.project = await checkSyncRepairAccounting(ctx, request, options.findSession);
    if (prepared.project) {
      if (!ownsBuild(taskDir, parent, runDir)) fail('Prepare this Sync run with fight_sync_checkout before dispatch');
      prepared.prompt += `\n\nProject: ${prepared.project.slug}. Read ${projectRunbook(prepared.project)} and use the bound fight_project tool.`;
    }
  }
  const build = prepared.workflow === 'build', holdsTask = build || prepared.workflow === 'review';
  const owned = holdsTask && ownsBuild(taskDir, parent);
  if (prepared.workflow === 'review' && owned) fail('stage-review-task-already-owned');
  if (holdsTask) claimBuild(taskDir, parent, runDir);
  if (recovery) {
    try {
      mkdirSync(request.attempt, { mode: 0o700 });
      writeFileSync(join(request.attempt, 'request.md'), prepared.assignmentBytes, { flag: 'wx', mode: 0o600 });
    } catch { throw reconcileStage({ ...recovery, attempt: request.attempt }); }
  }
  if (!prepared.priorReportError && !prepared.retentionError) {
    // Reserve the validated run and attempt before calling the engine. An existing
    // dispatch lock can mean execution started; keep custody until reconciled.
    try { mkdirSync(join(request.attempt, 'dispatch.lock'), { mode: 0o700 }); }
    catch (error) {
      if (error.code === 'EEXIST') throw reconcileStage({ ...request, parent });
      if (holdsTask && !owned) releaseBuilds(parent, taskDir);
      throw error;
    }
  }
  const outcome = await runPreparedStage(pi, ctx, request, options, prepared, parent, admissionRecovery);
  if (prepared.workflow === 'review' && outcome.executionSettled) releaseBuilds(parent, taskDir);
  return outcome;
}

async function runPreparedStage(pi, ctx, request, options, prepared, parent, admissionRecovery) {
  const build = prepared.workflow === 'build';
  const { record, timeout, publicationBase, reviewBase, reviewRetry } = request;
  let resumeInputs;
  if (build && !admissionRecovery) {
    try {
      resumeInputs = { record, timeout, contextDigest: prepared.contextDigest, snapshot: revisionSnapshot(request.checkout).digest,
        ...(publicationBase && { publicationBase }), ...(reviewBase && { reviewBase }), ...(reviewRetry && { reviewRetry }) };
    } catch { /* Pending edits that cannot be verified are not safe to replay. */ }
  }
  const assignment = { parent, workflow: prepared.workflow, sync: prepared.sync, cleanupOnly: prepared.publication?.cleanupOnly,
    project: prepared.project, task: request.task, checkout: request.checkout, branch: request.branch, attempt: request.attempt,
    head: request.head, base: prepared.base, evidenceDir: prepared.evidenceDir, report: prepared.report, role: prepared.role,
    skill: prepared.definition.skill, effects: prepared.definition.effects, provider: request.provider, model: request.model,
    thinking: request.thinking, instructions: prepared.instructions, requiredExtensions: prepared.requiredExtensions,
    sessionDir: join(request.attempt, 'sessions') };
  const identity = { workflow: prepared.workflow, ...(prepared.sync && { sync: prepared.sync }), context: request.context,
    route: 'upstream-sdk-stage', parent, task: request.task, attempt: request.attempt,
    role: prepared.role, checkout: request.checkout, base: prepared.base, branch: request.branch, head: request.head,
    ...(prepared.project && { project: prepared.project }),
    provider: request.provider, model: request.model, thinking: request.thinking,
    repair: request.repair, repairsUsed: request.repairsUsed, repairLimit: request.repairLimit, requestDigest: prepared.requestDigest,
    ...(admissionRecovery && { admissionRecovery }),
    ...(prepared.repairEvidence && { repairEvidence: prepared.repairEvidence }),
    ...(prepared.publication?.delivery ? { deliveryPublication: { ...prepared.expectedPublication, draft: true } } :
      !prepared.publication?.cleanupOnly && prepared.publication?.publication && { revisionPublication: prepared.publication.publication }),
    ...(prepared.publication?.replacementPublication && { replacementPublication: prepared.publication.replacementPublication }),
    ...(build && prepared.role === 'land' && { landRecord: relative(request.checkout, request.record) }),
    ...(prepared.publication?.cleanupOnly && { cleanupOnly: true }),
    ...((prepared.initial || prepared.publication?.initial || prepared.publication?.cleanupOnly) && prepared.expectedPublication && { landAdmission: prepared.expectedPublication }),

    ...(prepared.publication?.closeout && { closeoutFrom: prepared.publication.closeout.attempt,
      closeoutLocal: { repo: prepared.publication.closeout.repo, head: prepared.publication.closeout.localHead },
      ...(prepared.role === 'land' && prepared.publication.closeout.remoteHead && { closeoutRemoteHead: prepared.publication.closeout.remoteHead }) }),
    ...(prepared.expectedPublication && { publicationBase: prepared.expectedPublication.baseBranch }),
    ...(prepared.expectedPublication?.pr && { publicationPR: prepared.expectedPublication.pr }),
    ...(prepared.verification && { verification: prepared.verification }),
    ...(prepared.pair && { reviewSubject: prepared.pair.subject }) };
  const file = join(request.attempt, 'sdk-outcome.json');
  const save = (value, flag = 'w') => {
    const prerequisite = admissionPrerequisite(value);
    if (value.executionSettled && !value.admitted && prerequisite) {
      if (resumeInputs && continuable(prerequisite)) value.resumeInputs = resumeInputs;
      value.next = admissionNext(value, prerequisite);
    }
    writeFileSync(file, JSON.stringify(value, null, 2) + '\n', { mode: 0o600, flag });
  };
  const retentionEvidence = error => ({ reportRetentionError: error.message, ...(error.code && { reportRetentionCode: error.code }),
    priorReportExpected: prepared.reportEvidence ?? prepared.reportBefore });
  if (prepared.priorReportError || prepared.retentionError) {
    const outcome = { ...identity, id: null, session: null, effective: null, upstreamStatus: null,
      state: 'not-started', reason: prepared.retentionError ? 'stage-report-retention-unverified' : 'stage-prior-report-unverified',
      executionSettled: true, admitted: false, acceptance: false,
      ...(prepared.retentionError ? retentionEvidence(prepared.retentionError) :
        { priorReportError: prepared.priorReportError, priorReportExpected: prepared.reportEvidence ?? null }) };
    save(outcome, 'wx');
    return outcome;
  }
  if (prepared.pair) return runReviewPair(pi, ctx, request, options, prepared, assignment, identity, save);
  return runWorker(pi, ctx, request, options, prepared, assignment, identity, save);
}

async function runWorker(pi, ctx, request, options, prepared, assignment, identity, save, review) {
  const registry = options.registry, { parent } = assignment, controller = new AbortController();
  const build = prepared.workflow === 'build';
  const retentionEvidence = error => ({ reportRetentionError: error.message, ...(error.code && { reportRetentionCode: error.code }),
    priorReportExpected: prepared.reportEvidence ?? prepared.reportBefore });
  let id, session, binding, observedRecord, run, watchedPromise, qaSnapshot, terminalSeen = false;
  let executionSettled = false, publicationAdmissionError, scopeAdmissionError, priorReport, priorReportError, retentionError, extensionRefusal = false;
  let reason = null, settled = false, unknown = false, spawnCalled = false, dirtyAtBinding = false;
  const cancel = code => { reason ??= code; controller.abort(); };
  const currentRun = record => record === observedRecord && !!run && record?.startedAt === run.startedAt &&
    record?.abortController === run.abortController && record?.promise === run.promise;
  const watchRun = record => {
    // Queued startup may install its first promise later. A resume is never a fresh stage.
    run ??= { startedAt: record.startedAt, abortController: record.abortController, promise: record.promise };
    if (record.startedAt !== run.startedAt || record.abortController !== run.abortController ||
        run.promise && record.promise !== run.promise || terminalSeen && !sdkTerminalStatus(record.status)) return false;
    run.promise ??= record.promise;
    if (run.promise && !watchedPromise) {
      watchedPromise = run.promise;
      const settle = () => { if (currentRun(registry.getRecord(id))) settled = true; };
      watchedPromise.then(settle, settle);
    }
    terminalSeen ||= sdkTerminalStatus(record.status);
    return true;
  };
  const aborted = () => cancel('abort');
  options.signal?.addEventListener('abort', aborted, { once: true });
  const remove = options.onShutdown?.(() => cancel('parent-shutdown-or-reload'));
  const timer = setTimeout(() => cancel('timeout'), request.timeout * 1000);
  try {
    if (options.signal?.aborted) cancel('abort');
    controller.signal.throwIfAborted();
    mkdirSync(assignment.sessionDir, { mode: 0o700 });
    options.dispatched?.(identity);
    spawnCalled = true;
    id = registry.spawn(pi, ctx, prepared.definition.agent,
      `You are assigned the actual ${prepared.workflow} ${prepared.role}/${prepared.definition.skill} stage. Only the trusted binding grants this stage. Never inherit another worker's conversation or self-accept.\n\n${prepared.prompt}${prepared.sync ? `\n\nBound Sync scope: ${JSON.stringify(prepared.sync)}\n${syncInstructions[prepared.sync.action]}` : ''}`, {
        description: `${request.task} ${review?.pass ?? prepared.role} — actual ${prepared.definition.skill} stage`, model: prepared.model, thinkingLevel: request.thinking,
        cwd: request.checkout, sessionDir: assignment.sessionDir, inheritContext: false, isBackground: true, signal: controller.signal,
        beforeSessionStart: (child, signal) => {
          signal?.throwIfAborted();
          const record = registry.getRecord(id);
          if (!record || observedRecord && record !== observedRecord || record.rootSessionId !== parent ||
              record.parentAgentId !== undefined || record.workflowId !== undefined) fail('stage-parent-mismatch');
          try {
            prepared.publication?.check();
            if (prepared.initial && !isDeepStrictEqual(prepared.initial(), prepared.expectedPublication)) fail('Initial Land publication changed since preflight');
          } catch (error) { publicationAdmissionError = error.message; fail('stage-publication-changed'); }
          try { candidate(request); }
          catch (error) {
            if (!prepared.checkScope || error.message !== 'stage-candidate-changed') throw error;
            scopeAdmissionError = 'The branch or HEAD changed after preflight';
            fail('stage-task-scope-changed');
          }
          try { prepared.checkScope?.(); }
          catch (error) { scopeAdmissionError = error.message; fail('stage-task-scope-changed'); }
          if (prepared.checkSimplify() !== prepared.simplification) fail('stage-simplify-scope-changed');
          prepared.checkRefusals();
          prepared.checkRecoverySubject();
          try { prepared.checkPrerequisiteCheckout(); }
          catch (error) { dirtyAtBinding = error.message === dirtyPrerequisiteCheckout; throw error; }
          if (!isDeepStrictEqual(verificationDecision(request), prepared.verification)) {
            fail('stage-local-verification-decision-changed');
          }
          requireCanonicalDirectories(prepared.evidenceDir, 'Task evidence directory');
          if (review) review.check();
          if (prepared.sync && !isDeepStrictEqual(syncScope(request, prepared.evidenceDir), prepared.sync)) fail('sync-pr-subject-changed');
          observedRecord = record;
          if (!watchRun(record)) fail('stage-run-changed');
          if (build && prepared.role === 'qa') {
            try { qaSnapshot = revisionSnapshot(request.checkout).digest; }
            catch { /* An unverifiable checkout can be reported, but cannot prove a repair. */ }
          }
          try {
            if (prepared.project && prepared.role === 'land') assignment.retirementPublication = () => {
              if (prepared.sync) return verifyPublication(identity, { ...prepared.sync, branch: identity.branch, head: identity.head });
              if (identity.cleanupOnly) return verifyPublication(identity, prepared.expectedPublication);
              const closeout = prepared.publication?.closeout;
              const exactHead = closeout?.readinessOnly || identity.head === prepared.publication?.closeoutHead ? identity.head : undefined;
              const publication = capturePublication({ ...identity, landReadiness: readinessObservation(prepared.evidenceDir) },
                prepared.expectedPublication, exactHead, closeout, closeout?.historicalPR ?? prepared.publication?.reopening?.merged.pr);
              if (!publication || publication.draft) fail('No verified ready publication for retirement');
              return publication;
            };
            binding = bindStageSession(child, assignment, () => {
              if (review) {
                try { review.retain(); }
                catch (error) { retentionError = error; fail('stage-report-retention-unverified'); }
                return;
              }
              let bytes;
              try { bytes = priorReportBytes(prepared.report, prepared.reportBefore, prepared.reportEvidence, prepared.retainReport); }
              catch (error) { priorReportError = error.message; fail('stage-prior-report-unverified'); }
              try { priorReport = preserveReport(prepared, request.attempt, bytes); }
              catch (error) { retentionError = error; fail('stage-report-retention-unverified'); }
            });
            session = child;
          } catch (error) { extensionRefusal = error.message === 'stage-fight-extensions-unavailable'; throw error; }
        },
      });
    save({ ...identity, id, state: 'dispatched', acceptance: false });
    // Consume this result synchronously; no worker dialogue enters the parent.
    const consume = event => {
      if (event?.id === id) pi.events.emit('subagents:rpc:consume', { requestId: `fight-stage-${id}`, agentId: id });
    };
    const uncomplete = pi.events.on('subagents:completed', consume), unfail = pi.events.on('subagents:failed', consume);
    let abortAt, nextProgress = 0;
    try {
      while (true) {
        const record = registry.getRecord(id);
        if (!record || record.rootSessionId !== parent || observedRecord && observedRecord !== record || session && record.session && record.session !== session) {
          unknown = true; cancel('record-unavailable-or-replaced'); break;
        }
        observedRecord = record;
        if (reason) abortAt ??= performance.now();
        if ((record.promise || session) && !watchRun(record)) {
          unknown = true; cancel('stage-run-changed'); break;
        }
        if (sdkTerminalStatus(record.status) && settled && !session?.isStreaming) break;
        if (abortAt !== undefined && performance.now() - abortAt > 10000) { unknown = true; break; }
        if (performance.now() >= nextProgress) {
          options.progress?.({ id, task: request.task, role: prepared.role, ...(review && { pass: review.pass }),
            state: record.status, reason, admitted: binding?.admitted === true });
          nextProgress = performance.now() + 1000;
        }
        await new Promise(resolve => setTimeout(resolve, 100));
      }
    } finally { uncomplete(); unfail(); }
    const record = registry.getRecord(id), report = reportSnapshot(prepared.report);
    if (!unknown && !currentRun(record)) { unknown = true; cancel('stage-run-changed'); }
    executionSettled = !unknown && settled && !session?.isStreaming;
    if (session && (!reason || executionSettled && prepared.role === 'land') &&
        !stageIdentity(session, parent, { settledLand: executionSettled })) binding.failure = 'stage-final-identity-mismatch';
    // Capture the candidate while settling the bound Engineer, not later during approval or dispatch.
    let settledCandidate;
    if (executionSettled && !reason && binding?.admitted && !binding.failure && record?.status === 'completed' &&
        prepared.workflow === 'build' && prepared.role === 'engineer') {
      if (git(request.checkout, 'rev-parse', '--show-toplevel') !== request.checkout) fail('stage-checkout-mismatch');
      if (prepared.sameHeadPrerequisite) candidate(request);
      prepared.checkPrerequisiteCheckout();
      settledCandidate = { head: candidateHead(request), branch: request.branch };
      if (identity.revisionPublication?.head === settledCandidate.head ||
          (prepared.simplification && request.head === settledCandidate.head)) {
        // Null records a clean checkout. Only older outcomes omit this field.
        try { settledCandidate.edits = revisionSnapshot(request.checkout).digest; }
        catch { settledCandidate.edits = 'unavailable'; }
      }
    }
    let publication, publicationError, landHead, landReadiness, localLand, observedPR;
    if (executionSettled && binding?.admitted && !binding.failure && build && prepared.role === 'land') {
      const closeout = prepared.publication?.closeout;
      const settledCloseout = prepared.publication?.closeoutHead;
      const exactHead = closeout?.readinessOnly ? request.head : request.head === settledCloseout ? settledCloseout : undefined;
      const draft = identity.landAdmission ?? identity.deliveryPublication;
      if (!identity.cleanupOnly) {
        const proof = readinessObservation(prepared.evidenceDir);
        if (proof?.attempt === identity.attempt) landReadiness = proof;
      }
      if (!reason && record?.status === 'completed') {
        try {
          const captured = identity.cleanupOnly ? verifyReadyCleanup(identity, prepared.expectedPublication).publication :
            capturePublication({ ...identity, landReadiness }, prepared.expectedPublication, exactHead, closeout,
              closeout?.historicalPR ?? prepared.publication?.reopening?.merged.pr, pr => { observedPR = pr; });
          if (prepared.publication?.reopening && !captured) fail('The replacement Land did not verify a new open PR');
          if (closeout?.readinessOnly && captured.draft) fail('Land has an exact draft PR that is not ready');
          publication = captured;
        } catch (error) {
          publicationError = error.message;
          if (!identity.cleanupOnly && !exactHead && draft?.draft && draft.head === identity.head) {
            try { landHead = landOutputHead(identity); } catch { /* No verified local output. */ }
          }
        }
      }
      if (!publication && !identity.revisionPublication && !identity.cleanupOnly && !identity.deliveryPublication &&
          (!draft?.draft || reason === 'abort' || reason === 'timeout')) {
        try { localLand = recordLocalLand(identity, prepared.expectedPublication?.repo); }
        catch (error) { publicationError ??= error.message; }
      }
    }
    let reportSubject;
    if (qaSnapshot !== undefined && binding?.admitted && report?.digest) {
      try {
        candidate(request);
        if (qaSnapshot === revisionSnapshot(request.checkout).digest) reportSubject = { snapshot: qaSnapshot };
      } catch { /* No repair evidence when QA's candidate cannot be verified at settlement. */ }
    }
    const outcome = { ...identity, ...(binding?.projectRetirement && { projectRetirement: binding.projectRetirement }),
      ...(!publication && observedPR && { publicationPR: observedPR }),
      ...(settledCandidate && { settledCandidate }), ...(localLand && { localLand }),
      ...(publication !== undefined && { publication }), ...(publicationError && { publicationError }), ...(landHead && { landHead }),
      ...(landReadiness != null && { landReadiness }), ...(scopeAdmissionError && { scopeAdmissionError }),
      ...(publicationAdmissionError && { publicationAdmissionError }), ...(priorReport && { priorReport }),
      ...(priorReportError && { priorReportError, priorReportExpected: prepared.reportEvidence ?? prepared.reportBefore }),
      ...(retentionError && retentionEvidence(retentionError)),
      id, session: session?.sessionManager.getSessionId() ?? null,
      effective: session ? { provider: session.model?.provider ?? null, model: session.model?.id ?? null, thinking: session.thinkingLevel ?? null } : null,
      admitted: binding?.admitted === true, upstreamStatus: record?.status ?? null,
      state: unknown ? 'uncertain' : !binding?.admitted || binding?.failure || publicationError ? 'error' : record?.status ?? 'uncertain',
      reason: binding?.failure ?? reason ?? (publicationError ? 'stage-publication-unverified' : null) ??
        (publicationAdmissionError ? 'stage-publication-changed' : null) ?? (scopeAdmissionError ? 'stage-task-scope-changed' : null) ??
        (priorReportError ? 'stage-prior-report-unverified' : null) ??
        (retentionError ? 'stage-report-retention-unverified' : null) ??
        (extensionRefusal ? 'stage-fight-extensions-unavailable' : null) ?? (dirtyAtBinding ? dirtyPrerequisiteCheckout : null) ??
        (record?.error ? /^[a-z-]{1,100}$/.test(record.error) && record.error !== dirtyPrerequisiteCheckout ? record.error : 'upstream-execution-error' : null),
      executionSettled, acceptance: false,
      ...(review && { startedAt: record?.startedAt ?? null, completedAt: record?.completedAt ?? null }),
      reportObservation: report ? { ...report, ...reportSubject, changed: !!report.digest && report.digest !== prepared.reportBefore.digest,
        ownerSession: session?.sessionManager.getSessionId() ?? null, candidate: request.head } : null,
      next: unknown ? 'Reconcile this exact SDK attempt and external effects before replacement. No executor fallback.' :
        publicationError ? `${publicationError}. Read the original Land handoff and route missing evidence to its authorized owner; do not repeat publication.` :
        localLand ? 'Keep the local Land output. Verify the exact refs and PR history before continuing only missing effects, without a repair debit.' :
        publication?.draft ? `Delivery remains unfinished: ${publication.pr} at ${publication.head} is still a draft. Read the handoff and exact hosted result. Resolve evidence gaps with their owner and route any confirmed in-scope defect through repair and fresh acceptance. Keep the same PR and hold readiness until required proof passes.` :
        'Read the actual handoff and live evidence. Verify candidate, report owner, verdict and limits, then continue the remaining authorized work. SDK completion is never acceptance.' };
    if (outcome.reason === dirtyPrerequisiteCheckout && executionSettled && !binding && record?.status === 'error') {
      outcome.next = 'The worker did not bind. Preserve the edits and restore the exact clean checkout before continuing. Existing role prerequisites still apply.';
    }
    save(outcome); return outcome;
  } catch (error) {
    const outcome = { ...identity, id: id ?? null, state: executionSettled ? 'error' : spawnCalled ? 'uncertain' : 'not-started',
      admitted: binding?.admitted === true, executionSettled: executionSettled || !spawnCalled,
      reason: reason ?? (error instanceof Error && /^[a-z-]{1,100}$/.test(error.message) ? error.message :
        executionSettled ? 'stage-finalization-failed' : 'launch-failed'), acceptance: false };
    if (!executionSettled) cancel('launch-failed');
    save(outcome); return outcome;
  } finally {
    clearTimeout(timer); remove?.(); options.signal?.removeEventListener('abort', aborted);
  }
}
