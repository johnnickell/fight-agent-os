import { isAbsolute, resolve } from 'node:path';
import { isDeepStrictEqual } from 'node:util';
import { normalizeRole, stageRole } from '../stage-roles.mjs';

class Unavailable extends Error {
  constructor(code) { super(code); this.code = code; }
}
export const skillEffects = Object.freeze({
  work: 'source', review: 'review-report', qa: 'qa-report', land: 'delivery', build: 'coordination', sync: 'coordination',
  next: 'inspect', fix: 'bug-planning', 'audit-code': 'inspect', 'audit-runs': 'inspect', retro: 'inspect',
  architecture: 'inspect', 'security-audit': 'inspect',
  adopt: 'inspect', compare: 'scratch', 'design-review': 'inspect', grill: 'epic-planning', 'to-tickets': 'ticket-planning',
  'to-tasks': 'task-planning', wayfinder: 'map-planning', research: 'research', design: 'scratch',
  prototype: 'scratch', 'writing-for-agents': 'instructions', graphify: 'graph', release: 'release',
  what: 'inspect', ask: 'inspect', ci: 'inspect', simplify: 'inspect', handoff: 'scratch', learn: 'scratch',
});
export const isQuestion = skill => skill === 'ask' || skill === 'what';
const roleCheckpoint = entry => entry.type === 'custom' &&
  ['fight-workflow-role-v1', 'fight-workflow-role-v2', 'fight-workflow-role-v3'].includes(entry.customType);
const taskCheckout = (skill, task) => ['build', 'work'].includes(skill) && /^TASK-\d{5}$/.test(task);
const resolvesCheckout = (skill, task) => skill === 'build' || skill === 'sync' || taskCheckout(skill, task);
const skillRole = skill => ({ work: 'engineer', review: 'reviewer', qa: 'qa', land: 'land', build: 'qa', sync: 'qa' })[skill] ?? 'reviewer';
const subject = value => typeof value === 'string' && /^(TASK|TICKET|EPIC|WF)-\d{3,5}$/.test(value);
const releaseVersion = value => typeof value === 'string' && value.length <= 96 ?
  /^v?((?:0|[1-9]\d*)\.(?:0|[1-9]\d*)\.(?:0|[1-9]\d*)(?:-[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?(?:\+[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?)$/.exec(value)?.[1] ?? null : null;
const reactFoundationTarget = 'react-foundation';
const releaseSubject = value => typeof value === 'string' && releaseVersion(
  value.startsWith(`${reactFoundationTarget} `) ? value.slice(reactFoundationTarget.length + 1) : value
) !== null;
const releaseAssessor = skill => skill === 'review' || skill === 'qa';
const scopedSubject = (skill, value) => skill === 'sync' || skill === 'writing-for-agents' ?
  typeof value === 'string' && /^TASK-\d{5}$/.test(value) : skill === 'release' ? releaseSubject(value) :
  (releaseAssessor(skill) && typeof value === 'string' && value.startsWith('release ') && releaseSubject(value.slice(8))) ||
  subject(value) || (!['work', 'review', 'qa', 'land', 'build'].includes(skill) &&
  typeof value === 'string' && /^[A-Za-z0-9][A-Za-z0-9._-]{0,95}$/.test(value));
// A shell inspection cannot change the reserved run's identity. It still prevents
// choosing a different checkout. Never infer command effects from shell text.
function mayHavePrepared({ type, message }, binding) {
  if (type !== 'message') return false;
  const inspect = name => (!binding && name === 'bash') || ['fight_workflow_status', 'read', 'ls', 'grep', 'find'].includes(name);
  if (message.role === 'toolResult') return !inspect(message.toolName);
  if (message.role === 'assistant') return message.content.some(part => part.type === 'toolCall' && !inspect(part.name));
  return binding && message.role === 'bashExecution';
}

/** Bind workflow responsibilities to a launcher or explicit operator, never model-authored input */
export class WorkflowAccess {
  constructor(phase = 'local', scope = {}) {
    this.role = 'engineer'; this.revision = 0;
    this.defaultCheckout = scope.checkout ?? null;
    this.skill = 'work'; this.taskId = scope.taskId ?? null; this.checkout = this.defaultCheckout; this.mode = scope.mode ?? 'default';
    this.nativeCheckout = null;
    if (phase !== 'local') this.select(phase);
    this.launcher = phase === 'local' ? null : this.role;
  }
  /** Restore current authority from append order, never from the navigated conversation branch */
  static restore({ phase, sessionId, entries, parentSession, taskId, checkout, mode }) {
    const access = new WorkflowAccess(phase, { taskId, checkout, mode });
    // An explicit launcher is a new trusted selection on every startup/reload.
    if (access.launcher !== null) return access;
    const prior = entries.findLast(roleCheckpoint);
    const data = prior?.data;
    const checkoutRoot = data?.checkoutRoot ?? data?.syncRoot;
    if (['fight-workflow-role-v2', 'fight-workflow-role-v3'].includes(prior?.customType) && data?.sessionId === sessionId &&
      data.launcher === null && stageRole(data.role) === data.role) {
      access.select(data.role);
      if (prior.customType === 'fight-workflow-role-v3' && Object.hasOwn(skillEffects, data.skill) &&
          skillRole(data.skill) === data.role && (data.taskId === null || scopedSubject(data.skill, data.taskId)) &&
          ((typeof data.checkout === 'string' && isAbsolute(data.checkout)) ||
            (resolvesCheckout(data.skill, data.taskId) && data.taskId !== null && data.checkout === null &&
              typeof checkoutRoot === 'string' && isAbsolute(checkoutRoot) && checkoutRoot === checkout)) &&
          ['default', 'query', 'status'].includes(data.mode)) {
        access.skill = data.skill; access.taskId = data.taskId; access.checkout = data.checkout; access.mode = data.mode;
        if (taskCheckout(data.skill, data.taskId) && data.checkout !== null && ['default', 'explicit'].includes(data.nativeCheckout) &&
            (data.skill !== 'work' || data.mode === 'default')) {
          access.nativeCheckout = data.nativeCheckout;
        }
      } else if (prior.customType === 'fight-workflow-role-v3') access.select('review');
    }
    else if (prior || parentSession || entries.some(entry => ['message', 'custom_message'].includes(entry.type))) {
      // Forked/legacy/conflicting provenance is readable but cannot inherit source-write authority.
      access.select('reviewer');
    }
    return access;
  }
  /** Find the last admitted Work checkout without treating inspections as assignments. */
  savedWork({ entries, sessionId, task, checkout }) {
    if (this.launcher !== null) return;
    const trusted = entry => entry.customType === 'fight-workflow-role-v3' && entry.data?.sessionId === sessionId && entry.data.launcher === null;
    const checkpoints = entries.filter(roleCheckpoint);
    const index = checkpoints.findLastIndex(entry => trusted(entry) && entry.data.skill === 'work' &&
      entry.data.mode === 'default' && ['default', 'explicit'].includes(entry.data.nativeCheckout));
    if (index < 0) return;
    const restore = entry => WorkflowAccess.restore({ sessionId, checkout: this.defaultCheckout, entries: [entry] });
    const original = restore(checkpoints[index]);
    if (!original.nativeCheckout || original.taskId !== task || checkout && checkout !== original.checkout) {
      throw Error(`This terminal already has a Work assignment for ${original.taskId ?? 'a saved TASK'} at ${original.checkout ?? 'its original checkout'}. Resume it without changing TASK or checkout.`);
    }
    const inspection = selection => (skillEffects[selection.skill] === 'inspect' || selection.skill === 'work' && selection.mode !== 'default') &&
      (isQuestion(selection.skill) || selection.taskId === null || selection.taskId === original.taskId) &&
      [null, this.defaultCheckout, original.checkout].includes(selection.checkout);
    if (checkpoints.slice(index + 1).some(entry => !trusted(entry) || !inspection(restore(entry)))) {
      throw Error(`${task}: Work already has a saved checkout but a later workflow selection conflicts. Reconcile the original assignment before retrying.`);
    }
    return { checkout: original.checkout, kind: original.nativeCheckout };
  }
  /** Re-select an exact Build from a verified native operator re-entry, not from session startup alone. */
  resumeBuild({ entries, sessionId, checkpoint, task, target, cwd, originalCwd = cwd,
    reserved = false, settled = false, checkReserved = undefined, initialCheckout = undefined, returnToBuild = undefined, recordedCheckout = undefined, requestedCheckout = undefined, prepare = undefined }, hasSkill, persist) {
    const index = entries.findIndex(entry => entry.id === checkpoint);
    const anchor = index < 0 ? -1 : entries.slice(0, index).findLastIndex(roleCheckpoint);
    const fail = () => { throw new Error(`${task}: the owning session's Build selection is missing or conflicts with a later assignment. Reconcile its original scope before retrying.`); };
    if (this.launcher !== null || anchor < 0) fail();
    const restore = entry => entry.customType === 'fight-workflow-role-v3' && entry.data?.sessionId === sessionId && entry.data.launcher === null
      ? WorkflowAccess.restore({ sessionId, checkout: entry.data.checkoutRoot === cwd ? cwd : originalCwd, entries: [entry] }) : null;
    let original = restore(entries[anchor]);
    if (reserved) target = original?.checkout;
    const sameBuild = selection => selection?.skill === 'build' && selection.taskId === task && selection.mode === 'default' &&
      (selection.checkout === null || selection.checkout === target) && selection.checkout === original?.checkout;
    if (!sameBuild(original)) fail();
    const safeSelection = selection => sameBuild(selection) || recordedCheckout && selection?.skill === 'build' &&
      selection.taskId === task && selection.mode === 'default' && selection.checkout === recordedCheckout ||
      selection && skillEffects[selection.skill] === 'inspect' && (isQuestion(selection.skill) || selection.taskId === null || selection.taskId === task) &&
      [cwd, originalCwd, target, recordedCheckout].includes(selection.checkout);
    const unscoped = selection => returnToBuild && selection?.taskId === null && selection.mode === 'default' &&
      ['writing-for-agents', 'land'].includes(selection.skill) && [cwd, originalCwd, target].includes(selection.checkout);
    const returnKind = () => original.nativeCheckout ?? (original.checkout === null ? 'default' : 'explicit');
    let needsConfirmation = false;
    // Older Pi builds persisted an empty selection on a mistyped TASK. It assigned no work.
    const emptyBuild = selection => settled && selection?.skill === 'build' && selection.taskId === null &&
      selection.mode === 'default' && selection.checkout === originalCwd && selection.nativeCheckout === null;
    let lastEmpty = false;
    for (const entry of entries.slice(index + 1).filter(roleCheckpoint)) {
      const selection = restore(entry);
      lastEmpty = emptyBuild(selection);
      if (lastEmpty) {
        if (!isDeepStrictEqual(entry.data, selection.checkpoint(sessionId))) fail();
        continue;
      }
      if (unscoped(selection)) {
        needsConfirmation = true;
        continue;
      }
      // A confirmed return or first explicit selection pins this checkpoint to the verified checkout.
      if (entry.data?.boundBuild === checkpoint) {
        const kind = needsConfirmation ? returnKind() : 'explicit';
        if (reserved && original.checkout === null && !initialCheckout) target = selection?.checkout;
        if (!selection || selection.checkout !== target || selection.nativeCheckout !== kind) fail();
        original = selection;
        if (!sameBuild(selection)) fail();
        needsConfirmation = false;
      }
      if (!safeSelection(selection)) fail();
    }
    if (!safeSelection(this) && !(lastEmpty && emptyBuild(this)) && !(needsConfirmation && unscoped(this))) fail();
    if (reserved || initialCheckout) {
      if (initialCheckout && original.checkout !== null) fail();
      if (entries.slice(index + 1).some(entry => mayHavePrepared(entry, !!initialCheckout))) {
        throw Error(`${task}: preparation may already have started. Reconcile the original ledger and context before selecting a checkout.`);
      }
    }
    if (reserved && original.checkout) checkReserved(original.checkout);
    if (needsConfirmation && returnToBuild !== 'confirmed') return 'confirm';
    if (initialCheckout || needsConfirmation) {
      this.input(`/skill:build ${task}`, 'interactive', hasSkill, persist,
        { checkout: initialCheckout ?? target, kind: initialCheckout ? 'explicit' : returnKind() });
      return true;
    }
    let selected = original.checkout;
    if (prepare) {
      const replacement = prepare(checkout => {
        if (requestedCheckout !== undefined && requestedCheckout !== checkout) {
          throw Error('The replacement layout changed or the requested checkout does not match; verify and retry the same Build');
        }
        if (original.checkout !== null && original.nativeCheckout !== 'default' && original.checkout !== checkout &&
            requestedCheckout === undefined && !recordedCheckout) {
          throw Error(`The original Build was explicitly restricted to ${original.checkout}. To replace that checkout and use a new PR, enter /skill:build ${task} --checkout "${checkout}" in this terminal.`);
        }
      });
      if (!replacement) {
        if (requestedCheckout !== undefined) throw Error(`Use /skill:build ${task} without checkout options to report the completed Build.`);
        return false;
      }
      selected = replacement;
    }
    if (!sameBuild(this) || this.checkout !== selected) this.input(`/skill:build ${task}${selected === null || original.nativeCheckout ? '' : ` --checkout "${selected}"`}`,
      'interactive', hasSkill, persist, original.nativeCheckout ? { checkout: selected, kind: original.nativeCheckout } : undefined);
    return true;
  }
  checkpoint(sessionId, role = this.role) {
    const current = this.pending && this.pending.role === role ? this.pending : this;
    return { sessionId, role, launcher: this.launcher,
      ...(current.checkout || (resolvesCheckout(current.skill, current.taskId) && current.role === role) ?
        { skill: current.role === role ? current.skill : 'review', taskId: current.taskId,
          checkout: current.checkout, mode: current.mode,
          ...(current.nativeCheckout && current.role === role ? { nativeCheckout: current.nativeCheckout } : {}),
          ...(current.checkout === null ? { checkoutRoot: this.defaultCheckout } : {}) } : {}) };
  }
  select(value, persist = () => {}) {
    const key = normalizeRole(value);
    const role = Object.hasOwn(skillEffects, key) ? skillRole(key) : key === 'team-lead' ? 'qa' : stageRole(key);
    if (!role) throw new Unavailable('unknown-workflow-role');
    const skill = Object.hasOwn(skillEffects, key) ? key : key === 'team-lead' ? 'build' : ({ engineer: 'work', reviewer: 'review', qa: 'qa', land: 'land' })[role];
    const next = { role, skill, taskId: this.taskId, checkout: this.checkout ?? this.defaultCheckout,
      mode: this.mode, nativeCheckout: null, ...this.requested };
    this.pending = next;
    try { persist(role); } finally { this.pending = undefined; }
    if (['role', 'skill', 'taskId', 'checkout', 'mode', 'nativeCheckout'].some(key => next[key] !== this[key])) {
      Object.assign(this, next); this.revision++;
    }
  }
  input(text, source, hasSkill, persist, native = undefined) {
    if (source !== 'interactive' || !text.startsWith('/skill:')) return;
    // Match Pi's expansion token: only a literal space separates the name from its arguments.
    const separator = text.indexOf(' ');
    const skill = separator === -1 ? text.slice(7) : text.slice(7, separator);
    const args = separator === -1 ? '' : text.slice(separator + 1);
    if (isQuestion(skill) || !Object.hasOwn(skillEffects, skill)) {
      if (!hasSkill(skill)) throw new Unavailable('workflow-skill-not-loaded');
      return;
    }
    // Sync selects exactly one TASK; extra subjects/options must not broaden integration authority.
    const sync = skill === 'sync';
    const syncInput = sync ? /^\s*(TASK-\d{5})(?:\s+--checkout\s+("[^"\r\n]+"|'[^'\r\n]+'|\/[^\s"']+))?\s*$/.exec(args) : null;
    if (sync && !syncInput) throw new Unavailable('workflow-subject-required');
    const checkoutOption = sync ? null : /(?:^|\s)--checkout\s+(.+)$/.exec(args);
    if (['build', 'work'].includes(skill)) {
      const options = args.match(/(?:^|\s)--checkout(?=\s|=|$)/g);
      if (options && (options.length !== 1 || !checkoutOption)) throw new Unavailable('workflow-checkout-required');
    }
    const releaseAssessment = releaseAssessor(skill) && /^\s*release(?:\s|$)/.test(args);
    const subjectText = args.slice(0, checkoutOption?.index);
    if (skill === 'build' && subjectText.trim() && !/^(?:TASK-\d{5}|(?:TICKET|EPIC|WF)-\d{3,5})(?:\s|$)/.test(subjectText.trim())) {
      throw new Unavailable('workflow-subject-required');
    }
    const releaseArgs = subjectText.trim().split(/\s+/).slice(releaseAssessment ? 1 : 0);
    const reactFoundation = (skill === 'release' || releaseAssessment) && releaseArgs[0] === reactFoundationTarget;
    const selectionText = ['build', 'work'].includes(skill) ? subjectText : args;
    const taskId = sync ? syncInput[1] : skill === 'writing-for-agents' ?
      subjectText.match(/\bTASK-\d{5}\b/)?.[0] ?? null :
      skill === 'land' ? subjectText.match(/\b(?:TASK|TICKET|EPIC|WF)-\d{3,5}\b/)?.[0] ?? null :
      skill === 'release' || releaseAssessment ? (() => {
      const normalized = releaseVersion(reactFoundation ? releaseArgs[1] : args.trim().split(/\s+/)[releaseAssessment ? 1 : 0]);
      if (!normalized) {
        if (!args.trim() && !releaseAssessment) return null;
        throw new Unavailable('workflow-subject-required');
      }
      return `${releaseAssessment ? 'release ' : ''}${reactFoundation ? `${reactFoundationTarget} ` : ''}${normalized}`;
    })() : selectionText.match(/\b(?:TASK|TICKET|EPIC|WF)-\d{3,5}\b/)?.[0] ??
      (/^[A-Za-z0-9][A-Za-z0-9._-]{0,95}(?:\s|$)/.exec(selectionText)?.[0].trim() ?? null);
    if (taskId !== null && !scopedSubject(skill, taskId)) throw new Unavailable('workflow-subject-required');
    const checkout = (sync ? syncInput[2] : checkoutOption?.[1])?.replace(/^(?:"(.*)"|'(.*)')$/, '$1$2');
    if (checkout !== undefined && (!isAbsolute(checkout) || /[\x00-\x1f\x7f]/.test(checkout))) throw new Unavailable('workflow-checkout-required');
    if (!hasSkill(skill)) throw new Unavailable('workflow-skill-not-loaded');
    this.requested = { taskId, checkout: native?.checkout ?? (checkout ? resolve(checkout) :
      resolvesCheckout(skill, taskId) && taskId !== null ? null : this.defaultCheckout), nativeCheckout: native?.kind ?? null,
      mode: reactFoundation ? (skill === 'release' && releaseArgs[2] === 'status' ? 'status' : 'default') :
        sync ? 'default' : /\b(query|trace)\b/.test(selectionText) ? 'query' :
        /\b(status|preview|dry-run)\b/.test(selectionText) ? 'status' : 'default' };
    try { this.select(skill, persist); } finally { this.requested = undefined; }
    return true;
  }
}
