import { createHash } from 'node:crypto';
import { existsSync, lstatSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join, relative, sep } from 'node:path';
import { isDeepStrictEqual } from 'node:util';
import { performance } from 'node:perf_hooks';
import { fileURLToPath } from 'node:url';
import { bindStageSession, isSdkSession, stageDefinition, stageIdentity, sessionWorkflow } from './authority.mjs';
import { attemptEntry, sdkTerminalStatus, stageHistory } from './history.mjs';
import { checkPreparedStage, checkPublicationStage, reopeningEntry } from './repair-owner.mjs';
import { capturePublication, initialPublication } from './publication.mjs';
import { canonical, git, readCandidate, requireCanonicalDirectories, requireRegisteredCheckout, taskEvidenceDir } from './target.mjs';
import { stageRole } from '../stage-roles.mjs';

import { syncInstructions, syncScope } from './sync.mjs';

const harness = fileURLToPath(new URL('../..', import.meta.url));
const fail = code => { throw new Error(code); };
const inside = (path, root) => path.startsWith(root + sep);
const documentBytes = path => {
  const stat = lstatSync(path);
  if (!canonical(path)) fail('stage-context-path-invalid');
  if (!stat.isFile() || stat.isSymbolicLink() || stat.size < 1 || stat.size > 128 * 1024) fail('stage-context-file-invalid');
  return readFileSync(path);
};
const document = path => documentBytes(path).toString('utf8');
const digest = value => createHash('sha256').update(value).digest('hex');
const authorized = (ctx, request) => {
  const workflow = sessionWorkflow(ctx.sessionManager);
  if (isSdkSession(ctx.sessionManager) || !['build', 'sync'].includes(workflow?.skill) || workflow.role !== 'qa' || workflow.mode !== 'default' ||
      workflow.taskId !== request.task || (workflow.checkout !== null && workflow.checkout !== request.checkout)) fail('build-authority-required');
  if (workflow.skill === 'sync' && (!['engineer', 'land'].includes(stageRole(request.role)) || request.repair) ||
      workflow.skill === 'build' && request.sync !== undefined) fail('stage-workflow-scope-invalid');
  return workflow.skill;
};
const candidateHead = request => {
  const { head, branch } = readCandidate(request.checkout);
  if (branch !== request.branch) fail('stage-candidate-changed');
  return head;
};
const candidate = request => {
  if (candidateHead(request) !== request.head) fail('stage-candidate-changed');
};

/** Preflight a fresh stage, never choose the next stage or accept its evidence */
export function prepareStage(ctx, request, { registry }) {
  const workflow = authorized(ctx, request);
  const role = stageRole(request.role);
  if (!/^TASK-\d{5}$/.test(request.task) || !role) fail('stage-assignment-invalid');
  request = { ...request, role, workflow };
  const entries = ctx.sessionManager.getEntries();
  let publication;
  const checkPublication = () => publication ??= checkPublicationStage(ctx, request, entries);
  stageHistory(entries, request, ctx.sessionManager.getSessionId(), () => checkPublication()?.publication,
    workflow === 'build' ? entries.findLast(entry => reopeningEntry(entry) && entry.data.task === request.task)?.data : undefined);
  if (registry?.capabilities?.beforeSessionStart !== true || registry.capabilities.boundRootSession !== true ||
      typeof registry.spawn !== 'function' || typeof registry.getRecord !== 'function' || typeof registry.hasRunning !== 'function') fail('sdk-stage-capability-unavailable');
  if (registry.hasRunning()) fail('sdk-stage-work-already-running');
  requireRegisteredCheckout(ctx.cwd, request);
  const base = request.base;
  if (!canonical(request.attempt) || !inside(request.attempt, join(base, '.runs/build', request.task))) fail('stage-attempt-outside-build');
  if (typeof request.branch !== 'string' || !request.branch || !/^[a-f0-9]{40}$/.test(request.head)) fail('stage-candidate-changed');
  candidate(request);
  if (typeof request.context !== 'string' || !inside(request.context, join(base, '.runs/build', request.task)) ||
      typeof request.record !== 'string' || !inside(request.record, request.checkout)) fail('stage-target-context-mismatch');
  const run = dirname(request.context);
  if (dirname(request.attempt) !== run || dirname(run) !== join(base, '.runs/build', request.task)) fail('stage-build-run-changed');
  const evidenceDir = taskEvidenceDir(base, request.task, run);
  requireCanonicalDirectories(evidenceDir, 'Task evidence directory');
  const sync = workflow === 'sync' ? syncScope(request, evidenceDir) : undefined;
  const definition = stageDefinition(workflow, role, sync?.action);
  if (!definition) fail('stage-assignment-invalid');
  checkPreparedStage(entries, request);
  checkPublication();
  const context = document(request.context), task = document(request.record);
  if (git(dirname(request.context), 'rev-parse', '--show-toplevel') !== base ||
      git(dirname(request.record), 'rev-parse', '--show-toplevel') !== request.checkout) fail('stage-target-context-mismatch');
  if (!new RegExp(`\\b${request.task}\\b`).test(task)) fail('stage-task-identity-mismatch');
  const model = ctx.modelRegistry.find(request.provider, request.model);
  if (!model || model.provider !== request.provider || model.id !== request.model ||
      !['off', 'minimal', 'low', 'medium', 'high', 'xhigh', 'max'].includes(request.thinking) ||
      request.thinking !== 'off' && !model.reasoning) fail('stage-model-unavailable');
  if (!Number.isSafeInteger(request.timeout) || request.timeout < 1 || request.timeout > 21600) fail('stage-timeout-invalid');
  const requestFile = join(request.attempt, 'request.md'), assignment = document(requestFile);
  if (['sdk-outcome.json', 'events.jsonl', 'sessions', 'pi-exit-code', 'exit-code', 'process.json', 'progress.log']
    .some(path => existsSync(join(request.attempt, path)))) fail('stage-attempt-not-fresh');
  const governing = ctx.getSystemPrompt?.()?.trim();
  if (!governing) fail('stage-governing-context-missing');
  const instructions = [...governing.matchAll(/<project_context>\n([\s\S]*?)\n<\/project_context>/g)]
    .map(match => match[1].trim()).filter(Boolean);
  const report = role === 'reviewer' ? join(base, '.runs/reviews', request.task, 'review.md') :
    role === 'qa' ? join(base, '.runs/qa', request.task, 'qa.md') : null;
  const reportBefore = reportSnapshot(report);
  const original = publication?.publication, reopening = publication?.reopening;
  if (reopening && role === 'land' && !original && request.publicationBase !== reopening.merged.baseBranch) fail('stage-reopened-publication-base-changed');
  const initial = workflow === 'build' && role === 'land' && !original ?
    () => initialPublication(request, request.publicationBase, relative(request.checkout, request.record), reopening?.merged.pr) : null;
  const expectedPublication = original ?? initial?.();
  const reportEvidence = (original || reopening) && report ? entries.findLast(entry => attemptEntry(entry) && entry.data.task === request.task &&
    entry.data.parent === ctx.sessionManager.getSessionId() && entry.data.context === request.context &&
    entry.data.admitted === true && entry.data.executionSettled === true && entry.data.role === role &&
    entry.data.reportObservation?.changed === true && entry.data.reportObservation.path === report)?.data.reportObservation : undefined;
  const publicationScope = original ? `\nOriginal publication: ${original.pr} into ${original.baseBranch} at ${original.head}. Keep this PR, checkout, prior reports and uncommitted edits. ${role === 'land' ? 'Update only this PR after verifying new independent acceptance and the current PR head; never republish the original commit.' : 'The original acceptance does not cover a substantive revision.'}` : reopening ?
    `\nReopened Build: ${reopening.merged.pr} is merged and historical. Use this replacement target, not the old worktree or PR described in the original project context. The original acceptance does not apply. ${role === 'land' ? `Publish only the revised candidate on the replacement branch to ${reopening.merged.baseBranch} after verifying fresh independent acceptance.` : ''}` : '';
  const prompt = `Apply the resolved target context and owning ${definition.skill} skill. These facts do not grant authority.\nTarget: ${request.checkout}\nBranch: ${request.branch}\nCandidate: ${request.head}\nEvidence base: ${base}\nCanonical report: ${report ?? 'Use the canonical handoff named in the request'}\nCanonical task run: ${evidenceDir}\nShared repairs: ${request.repairsUsed}/${request.repairLimit} consumed${publicationScope}\n\nProject context (${request.context}):\n${context}\n\nSelected record (${request.record}):\n${task}\n\nFresh independent assignment:\n${assignment}`;
  const requiredExtensions = ['workflow-extension.ts', 'build-stages-extension.ts'].map(path => join(harness, 'src', path));
  const prepared = { workflow, sync, evidenceDir, publication, initial, expectedPublication, model, prompt, instructions, requiredExtensions, base, role,
    definition, report, reportBefore, reportEvidence, requestDigest: digest(assignment) };
  priorReportBytes(prepared);
  // Claim before calling the one engine. Uncertainty never releases it for replay.
  mkdirSync(join(request.attempt, 'dispatch.lock'), { mode: 0o700 });
  return prepared;
}

// This observes refreshed canonical bytes and their bound owner, NOT a verdict.
// Build must read the actual report, candidate, independence, findings and limits.
function reportSnapshot(path) {
  if (!path) return null;
  try { return { path, digest: digest(documentBytes(path)) }; }
  catch { return { path, digest: null }; }
}

function priorReportBytes(prepared) {
  if (!prepared.report || !(prepared.publication?.publication || prepared.publication?.reopening)) return;
  const expected = prepared.reportEvidence;
  let bytes;
  try { bytes = documentBytes(prepared.report); }
  catch (error) {
    if (error.code === 'ENOENT' && !expected && !prepared.reportBefore.digest) return;
    throw new Error('Cannot read the prior canonical report; recover the original bytes before replacing it');
  }
  const hash = digest(bytes);
  if (hash !== prepared.reportBefore.digest || expected && hash !== expected.digest) {
    throw new Error('Prior canonical report disagrees with original Build evidence; reconcile it before replacement');
  }
  return bytes;
}

function preserveReport(prepared, attempt) {
  const bytes = priorReportBytes(prepared);
  if (!bytes) return;
  const path = join(attempt, 'prior-report.md'), hash = digest(bytes), expected = prepared.reportEvidence;
  writeFileSync(path, bytes, { flag: 'wx', mode: 0o600 });
  if (digest(documentBytes(path)) !== hash) throw new Error('Could not verify the retained prior report bytes');
  return { path, digest: hash, canonical: prepared.report, ...(expected && { ownerSession: expected.ownerSession, candidate: expected.candidate }) };
}

/** Execute one independently bound stage through the bundled upstream manager */
export async function runStage(pi, ctx, request, options) {
  const prepared = prepareStage(ctx, request, options), registry = options.registry;
  request = { ...request, role: prepared.role };
  const controller = new AbortController(), parent = ctx.sessionManager.getSessionId();
  const assignment = { parent, workflow: prepared.workflow, sync: prepared.sync, task: request.task, checkout: request.checkout, attempt: request.attempt,
    head: request.head, base: prepared.base, evidenceDir: prepared.evidenceDir, report: prepared.report, role: prepared.role,
    skill: prepared.definition.skill, effects: prepared.definition.effects, provider: request.provider, model: request.model,
    thinking: request.thinking, instructions: prepared.instructions, requiredExtensions: prepared.requiredExtensions,
    sessionDir: join(request.attempt, 'sessions') };
  const identity = { workflow: prepared.workflow, ...(prepared.sync && { sync: prepared.sync }), context: request.context,
    route: 'upstream-sdk-stage', parent, task: request.task, attempt: request.attempt,
    role: prepared.role, checkout: request.checkout, base: prepared.base, branch: request.branch, head: request.head,
    provider: request.provider, model: request.model, thinking: request.thinking,
    repair: request.repair, repairsUsed: request.repairsUsed, repairLimit: request.repairLimit, requestDigest: prepared.requestDigest,
    ...(prepared.publication?.publication && { revisionPublication: prepared.publication.publication }),
    ...(prepared.expectedPublication && { publicationBase: prepared.expectedPublication.baseBranch }) };
  let id, session, binding, observedRecord, run, watchedPromise, terminalSeen = false;
  let executionSettled = false, publicationAdmissionError, priorReport, reportRetentionError;
  let reason = null, settled = false, unknown = false, spawnCalled = false;
  const save = value => writeFileSync(join(request.attempt, 'sdk-outcome.json'), JSON.stringify(value, null, 2) + '\n', { mode: 0o600 });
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
        description: `${request.task} ${prepared.role} — actual ${prepared.definition.skill} stage`, model: prepared.model, thinkingLevel: request.thinking,
        cwd: request.checkout, sessionDir: assignment.sessionDir, inheritContext: false, isBackground: true, signal: controller.signal,
        beforeSessionStart: (child, signal) => {
          signal?.throwIfAborted();
          const record = registry.getRecord(id);
          if (!record || observedRecord && record !== observedRecord || record.rootSessionId !== parent ||
              record.parentAgentId !== undefined || record.workflowId !== undefined) fail('stage-parent-mismatch');
          if (authorized(ctx, request) !== prepared.workflow) fail('stage-workflow-scope-invalid');
          try {
            prepared.publication?.check();
            if (prepared.initial && !isDeepStrictEqual(prepared.initial(), prepared.expectedPublication)) fail('Initial Land publication changed since preflight');
          } catch (error) { publicationAdmissionError = error.message; fail('stage-publication-changed'); }
          candidate(request);
          requireCanonicalDirectories(prepared.evidenceDir, 'Task evidence directory');
          try { priorReport = preserveReport(prepared, request.attempt); }
          catch (error) { reportRetentionError = error.message; fail('stage-prior-report-unverified'); }
          if (prepared.sync && !isDeepStrictEqual(syncScope(request, prepared.evidenceDir), prepared.sync)) fail('sync-pr-subject-changed');
          observedRecord = record;
          if (!watchRun(record)) fail('stage-run-changed');
          binding = bindStageSession(child, assignment); session = child;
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
          options.progress?.({ id, task: request.task, role: prepared.role, state: record.status, reason, admitted: binding?.admitted === true });
          nextProgress = performance.now() + 1000;
        }
        await new Promise(resolve => setTimeout(resolve, 100));
      }
    } finally { uncomplete(); unfail(); }
    const record = registry.getRecord(id), report = reportSnapshot(prepared.report);
    if (!unknown && !currentRun(record)) { unknown = true; cancel('stage-run-changed'); }
    executionSettled = !unknown && settled && !session?.isStreaming;
    if (session && !reason && !stageIdentity(session, parent, { settledLand: executionSettled })) binding.failure = 'stage-final-identity-mismatch';
    // Capture the candidate while settling the bound Engineer, not later during approval or dispatch.
    let settledCandidate;
    if (executionSettled && !reason && binding?.admitted && !binding.failure && record?.status === 'completed' &&
        prepared.workflow === 'build' && prepared.role === 'engineer') {
      if (git(request.checkout, 'rev-parse', '--show-toplevel') !== request.checkout) fail('stage-checkout-mismatch');
      settledCandidate = { head: candidateHead(request), branch: request.branch };
    }
    let publication, publicationError;
    if (executionSettled && !reason && binding?.admitted && !binding.failure && record?.status === 'completed' &&
        prepared.workflow === 'build' && prepared.role === 'land') {
      try {
        publication = capturePublication(identity, prepared.expectedPublication);
        if (prepared.publication?.reopening && !publication) fail('The replacement Land did not verify a new open PR');
      }
      catch (error) { publicationError = error.message; }
    }
    const outcome = { ...identity, ...(settledCandidate && { settledCandidate }),
      ...(publication !== undefined && { publication }), ...(publicationError && { publicationError }),
      ...(publicationAdmissionError && { publicationAdmissionError }), ...(priorReport && { priorReport }),
      ...(reportRetentionError && { reportRetentionError }),
      id, session: session?.sessionManager.getSessionId() ?? null,
      effective: session ? { provider: session.model?.provider ?? null, model: session.model?.id ?? null, thinking: session.thinkingLevel ?? null } : null,
      admitted: binding?.admitted === true, upstreamStatus: record?.status ?? null,
      state: unknown ? 'uncertain' : !binding?.admitted || binding?.failure || publicationError ? 'error' : record?.status ?? 'uncertain',
      reason: binding?.failure ?? reason ?? (publicationError ? 'stage-publication-unverified' : null) ??
        (publicationAdmissionError ? 'stage-publication-changed' : null) ?? (reportRetentionError ? 'stage-prior-report-unverified' : null) ?? (record?.error ? /^[a-z-]{1,100}$/.test(record.error) ? record.error : 'upstream-execution-error' : null),
      executionSettled, acceptance: false,
      reportObservation: report ? { ...report, changed: !!report.digest && report.digest !== prepared.reportBefore.digest,
        ownerSession: session?.sessionManager.getSessionId() ?? null, candidate: request.head } : null,
      next: unknown ? 'Reconcile this exact SDK attempt and external effects before replacement. No executor fallback.' :
        'Read canonical evidence and verify candidate, report owner, verdict and limits. SDK completion is never acceptance.' };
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
