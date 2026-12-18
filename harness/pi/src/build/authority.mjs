import { lstatSync, realpathSync } from 'node:fs';
import { dirname } from 'node:path';

// Actual SessionManager objects share authority across Pi's module loaders. No
// process.env mutation, transcript entry, profile or agent name grants a role.
const key = Symbol.for('fight:session-workflow-authority');
const state = globalThis[key] ??= { workflows: new WeakMap(), stages: new WeakMap(), sdk: new WeakSet() };
export const stageDefinitions = Object.freeze(Object.fromEntries(Object.entries({
  engineer: { skill: 'work', agent: 'fight-engineer', effects: ['source', 'checks', 'commit', 'task-handoff'] },
  reviewer: { skill: 'review', agent: 'fight-reviewer', effects: ['inspect', 'checks', 'review-report'] },
  qa: { skill: 'qa', agent: 'fight-qa', effects: ['inspect', 'checks', 'qa-report'] },
  land: { skill: 'land', agent: 'fight-land', effects: ['source', 'checks', 'commit', 'authorized-delivery', 'owned-cleanup', 'task-handoff'] },
}).map(([role, value]) => [role, Object.freeze({ ...value, effects: Object.freeze(value.effects) })])));
const syncEffects = {
  integrate: ['accepted-integration', 'checks', 'commit', 'task-handoff'],
  'verify-integration': ['verify-integration', 'checks', 'task-handoff'],
  'update-pr': ['checks', 'existing-pr-update', 'owned-cleanup', 'task-handoff'],
  'verify-published': ['checks', 'verify-publication', 'owned-cleanup', 'task-handoff'],
};

export function stageDefinition(workflow, role, action) {
  const definition = stageDefinitions[role];
  if (workflow === 'build') {
    if (action === undefined) return definition;
    if (role === 'land' && action === 'cleanup-only') return { ...definition, effects: ['checks', 'owned-cleanup', 'task-handoff'] };
    return undefined;
  }
  if (workflow === 'review' && role === 'reviewer' && action === undefined) return definition;
  if (workflow !== 'sync' || !Object.hasOwn(syncEffects, action) ||
      (['integrate', 'verify-integration'].includes(action) ? role !== 'engineer' : role !== 'land')) return undefined;
  return { ...definition, effects: syncEffects[action] };
}

const fail = code => { throw new Error(code); };

export function rememberSdkSession(manager) { state.sdk.add(manager); }
export function isSdkSession(manager) { return state.sdk.has(manager); }
export function publishWorkflow(manager, workflow) { state.workflows.set(manager, workflow); }
export function sessionWorkflow(manager) { return state.workflows.get(manager); }
export function stageBinding(manager) { return state.stages.get(manager); }
export function closeWorkflow(manager) {
  state.workflows.delete(manager);
  const stage = state.stages.get(manager);
  if (stage) stage.live = false;
}

export function checkStageExtensions(loaded, requiredExtensions) {
  if (loaded.errors.length || !requiredExtensions.every(path => loaded.extensions.some(extension => extension.path === path))) {
    fail('stage-fight-extensions-unavailable');
  }
}

/** Bind one actual fresh stage before upstream initializes its extensions */
export function bindStageSession(session, assignment, beforeBind) {
  const manager = session.sessionManager;
  const definition = stageDefinition(assignment.workflow ?? 'build', assignment.role, assignment.cleanupOnly ? 'cleanup-only' : assignment.sync?.action);
  if (!manager || state.stages.has(manager) || session.messages?.length !== 0 ||
      manager.getEntries().some(entry => ['message', 'custom_message'].includes(entry.type))) fail('stage-session-not-fresh');
  if (assignment.reviewPass && (assignment.role !== 'reviewer' || !['standards', 'spec'].includes(assignment.reviewPass) || assignment.report !== null)) {
    fail('stage-assignment-invalid');
  }
  const effects = assignment.reviewPass ? ['inspect', 'checks', 'review-pass-report'] : definition?.effects;
  if (manager.getSessionId() === assignment.parent || !/^TASK-\d{5}$/.test(assignment.task) ||
      !definition || assignment.skill !== definition.skill ||
      JSON.stringify(assignment.effects) !== JSON.stringify(effects)) fail('stage-assignment-invalid');
  if (realpathSync(manager.getCwd()) !== assignment.checkout || manager.getCwd() !== assignment.checkout) fail('stage-checkout-mismatch');
  const file = manager.getSessionFile?.();
  if (!file || dirname(file) !== assignment.sessionDir || manager.getSessionDir() !== assignment.sessionDir ||
      realpathSync(assignment.sessionDir) !== assignment.sessionDir) fail('stage-session-storage-unqualified');
  if (session.model?.provider !== assignment.provider || session.model?.id !== assignment.model ||
      session.thinkingLevel !== assignment.thinking) fail('stage-model-mismatch');
  if (typeof session.subscribe !== 'function' || !session.resourceLoader?.getExtensions ||
      !session.extensionRunner?.hasHandlers('session_start')) fail('stage-session-api-unavailable');
  checkStageExtensions(session.resourceLoader.getExtensions(), assignment.requiredExtensions);
  if (!assignment.instructions.every(content => content && session.systemPrompt.includes(content))) fail('stage-governing-context-missing');
  beforeBind?.();
  rememberSdkSession(manager);
  const binding = { ...assignment, sessionId: manager.getSessionId(), live: true };
  state.stages.set(manager, binding);
  return binding;
}

/** Observe the bound SDK session, independently of its displayed workflow */
export function stageIdentity(session, parent, { settledLand = false } = {}) {
  const binding = stageBinding(session.sessionManager);
  if (!binding?.live || binding.parent !== parent || binding.sessionId !== session.sessionManager.getSessionId() ||
      binding.checkout !== session.sessionManager.getCwd() ||
      session.model?.provider !== binding.provider || session.model?.id !== binding.model || session.thinkingLevel !== binding.thinking) return null;
  // An admitted Land worker can retire its own cwd. After it stops, the
  // session still owns that exact binding; final observation grants no effects.
  try { if (realpathSync(binding.checkout) !== binding.checkout) return null; }
  catch (error) {
    if (error.code !== 'ENOENT' || !settledLand || !binding.admitted || binding.role !== 'land' ||
        binding.checkout === binding.base || lstatSync(binding.checkout, { throwIfNoEntry: false })) return null;
  }
  return { task: binding.task, role: binding.role, attempt: binding.attempt };
}
