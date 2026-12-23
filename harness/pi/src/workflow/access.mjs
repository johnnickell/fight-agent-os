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
  what: 'inspect', ask: 'inspect', ci: 'inspect', 'audit-simplify': 'inspect', simplify: 'coordination', handoff: 'scratch', learn: 'scratch',
});
export const isQuestion = skill => ['ask', 'what', 'audit-simplify'].includes(skill);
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

/** Bind workflow responsibilities to a launcher or explicit operator, never model-authored input */
export class WorkflowAccess {
  constructor(phase = 'local', scope = {}) {
    this.role = 'engineer'; this.revision = 0;
    this.defaultCheckout = scope.checkout ?? null;
    this.skill = 'work'; this.taskId = scope.taskId ?? null; this.checkout = this.defaultCheckout;
    this.nativeCheckout = null; this.project = null;
    if (phase !== 'local') this.select(phase);
    this.launcher = phase === 'local' ? null : this.role;
  }
  /** Restore known selection facts from append order, not the navigated conversation branch */
  static restore({ phase, sessionId, entries, taskId, checkout }) {
    const access = new WorkflowAccess(phase, { taskId, checkout });
    // An explicit launcher is a new trusted selection on every startup/reload.
    if (access.launcher !== null) return access;
    const prior = entries.findLast(roleCheckpoint);
    const data = prior?.data;
    const checkoutRoot = data?.checkoutRoot ?? data?.syncRoot;
    if (['fight-workflow-role-v2', 'fight-workflow-role-v3'].includes(prior?.customType) && data?.sessionId === sessionId &&
      data.launcher === null && stageRole(data.role) === data.role) {
      if (prior.customType === 'fight-workflow-role-v2') access.select(data.role);
      if (prior.customType === 'fight-workflow-role-v3' && Object.hasOwn(skillEffects, data.skill) &&
          skillRole(data.skill) === data.role && (data.taskId === null || scopedSubject(data.skill, data.taskId)) &&
          ((typeof data.checkout === 'string' && isAbsolute(data.checkout)) ||
            (resolvesCheckout(data.skill, data.taskId) && data.taskId !== null && data.checkout === null &&
              typeof checkoutRoot === 'string' && isAbsolute(checkoutRoot) && checkoutRoot === checkout))) {
        // v3 only saved the old inspect selection. Cleanup selects the owning Build, not simplify.
        access.role = data.role; access.skill = data.skill === 'simplify' ? 'audit-simplify' : data.skill;
        access.taskId = data.taskId; access.checkout = data.checkout;
        if (taskCheckout(data.skill, data.taskId) && data.checkout !== null && ['default', 'explicit'].includes(data.nativeCheckout)) {
          access.nativeCheckout = data.nativeCheckout;
          access.project = data.project ?? null;
        }
      }
    }
    return access;
  }
  /** Reuse the last Work path for this TASK unless the operator named another checkout */
  savedWork({ entries, sessionId, task, checkout }) {
    const entry = entries.findLast(entry => entry.customType === 'fight-workflow-role-v3' &&
      entry.data?.sessionId === sessionId && entry.data.skill === 'work' && entry.data.taskId === task &&
      ['default', 'explicit'].includes(entry.data.nativeCheckout));
    if (!entry) return;
    const selected = entry.data.checkout ?? entry.data.requestedCheckout ?? null;
    if (checkout && selected !== checkout) {
      throw Error(`${task} already has a recorded Work checkout: ${selected ?? 'original isolated assignment'}.`);
    }
    if (selected === null ? entry.data.checkout === null && entry.data.project : typeof selected === 'string' && isAbsolute(selected)) {
      return { checkout: selected, admitted: entry.data.checkout === selected && selected !== null,
        kind: entry.data.nativeCheckout, project: entry.data.project ?? null };
    }
  }
  /** Take the checkout from the run being resumed, not the most recent selection */
  resumeBuild({ entries, sessionId, checkpoint, task, target, reserved = false, checkReserved,
    initialCheckout, requestedCheckout, project, prepare }, hasSkill, persist) {
    const index = entries.findIndex(entry => entry.id === checkpoint);
    const matches = entry => entry.customType === 'fight-workflow-role-v3' &&
      entry.data?.sessionId === sessionId && entry.data.skill === 'build' && entry.data.taskId === task;
    const original = entries.findLast(entry => matches(entry) && entry.data.boundBuild === checkpoint)?.data ??
      (index < 0 ? undefined : entries.slice(0, index).findLast(matches)?.data);
    let selected = target ?? original?.checkout ?? null;
    if (reserved && selected) checkReserved(selected);
    if (initialCheckout) {
      if (selected && selected !== initialCheckout) throw Error(`${task} already has a recorded checkout: ${selected}.`);
      selected = initialCheckout;
    }
    if (prepare) {
      const replacement = prepare(checkout => {
        if (requestedCheckout !== undefined && requestedCheckout !== checkout) {
          throw Error('The replacement layout changed or the requested checkout does not match; verify and retry the same Build');
        }
      });
      if (!replacement) {
        if (requestedCheckout !== undefined) throw Error(`Use /skill:build ${task} without checkout options to report the completed Build.`);
        return false;
      }
      selected = replacement;
    }
    const kind = prepare ? (requestedCheckout ? 'explicit' : 'default') : initialCheckout ? 'explicit' : original?.nativeCheckout ?? 'default';
    const effective = project ?? original?.project ?? null;
    if (this.skill !== 'build' || this.taskId !== task || this.checkout !== selected || !isDeepStrictEqual(this.project, effective)) {
      this.input(`/skill:build ${task}`, 'interactive', hasSkill, persist, selected ? { checkout: selected, kind, project: effective } : undefined);
    }
    return true;
  }
  checkpoint(sessionId, role = this.role) {
    const current = this.pending && this.pending.role === role ? this.pending : this;
    return { sessionId, role, launcher: this.launcher,
      ...(current.checkout || (resolvesCheckout(current.skill, current.taskId) && current.role === role) ?
        { skill: current.role === role ? current.skill : 'review', taskId: current.taskId,
          checkout: current.checkout,
          ...(current.nativeCheckout && current.role === role ? { nativeCheckout: current.nativeCheckout, ...(current.project && { project: current.project }) } : {}),
          ...(current.checkout === null ? { checkoutRoot: this.defaultCheckout,
            ...(current.requestedCheckout && { requestedCheckout: current.requestedCheckout }) } : {}) } : {}) };
  }
  select(value, persist = () => {}) {
    const key = normalizeRole(value);
    const role = Object.hasOwn(skillEffects, key) ? skillRole(key) : key === 'team-lead' ? 'qa' : stageRole(key);
    if (!role) throw new Unavailable('unknown-workflow-role');
    const skill = Object.hasOwn(skillEffects, key) ? key : key === 'team-lead' ? 'build' : ({ engineer: 'work', reviewer: 'review', qa: 'qa', land: 'land' })[role];
    const next = { role, skill, taskId: this.taskId, checkout: this.checkout ?? this.defaultCheckout,
      nativeCheckout: null, project: null, requestedCheckout: null, ...this.requested };
    this.pending = next;
    try { persist(role); } finally { this.pending = undefined; }
    if (['role', 'skill', 'taskId', 'checkout', 'nativeCheckout', 'project', 'requestedCheckout'].some(key => next[key] !== this[key])) {
      Object.assign(this, next); this.revision++;
    }
  }
  static parseInput(text, source, hasSkill) {
    if (source !== 'interactive' || !text.startsWith('/skill:')) return;
    // Match Pi's expansion token: only a literal space separates the name from its arguments.
    const separator = text.indexOf(' ');
    const skill = separator === -1 ? text.slice(7) : text.slice(7, separator);
    const args = separator === -1 ? '' : text.slice(separator + 1);
    if (isQuestion(skill) || skill === 'simplify' || !Object.hasOwn(skillEffects, skill)) {
      if (!hasSkill(skill)) throw new Unavailable('workflow-skill-not-loaded');
      return;
    }
    // Sync selects exactly one TASK; extra subjects/options must not broaden integration authority.
    const sync = skill === 'sync';
    const syncInput = sync ? /^\s*(TASK-\d{5})(?:\s+--checkout\s+("[^"\r\n]+"|'[^'\r\n]+'|\/[^\s"']+))?\s*$/.exec(args) : null;
    if (sync && !syncInput) throw new Unavailable('workflow-subject-required');
    const build = skill === 'build';
    const checkoutMarker = /(?:^|\s)--checkout(?=\s|=|$)/g;
    const checkoutOption = sync ? null : build ? checkoutMarker.exec(args) : /(?:^|\s)--checkout\s+(.+)$/.exec(args);
    if (skill === 'work') {
      const options = args.match(checkoutMarker);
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
    const value = sync ? syncInput[2] : checkoutOption?.[1];
    const quoted = value?.match(/^(?:"(.*)"|'(.*)')$/);
    let path = quoted ? quoted[1] ?? quoted[2] : value;
    if (build && checkoutOption) {
      // Consume one whole operand before normalization can erase trailing scope.
      const tail = args.slice(checkoutOption.index + checkoutOption[0].length);
      const operand = /^\s+(?:"([^"\r\n]+)"|'([^'\r\n]+)'|([^\s"']+))\s*$/.exec(tail);
      if (!operand) throw new Unavailable('workflow-checkout-required');
      path = operand[1] ?? operand[2] ?? operand[3];
    }
    if (path !== undefined && (!isAbsolute(path) || /[\x00-\x1f\x7f]/.test(path))) throw new Unavailable('workflow-checkout-required');
    if (!hasSkill(skill)) throw new Unavailable('workflow-skill-not-loaded');
    const checkout = path === undefined ? undefined : resolve(path);
    // Recovery scope: bare (null), explicit path, or unsupported (undefined).
    const buildScope = build && taskId !== null && subjectText.trim() === taskId ? checkout ?? null : undefined;
    return { skill, taskId, checkout, buildScope };
  }
  input(text, source, hasSkill, persist, native = undefined) {
    const parsed = WorkflowAccess.parseInput(text, source, hasSkill);
    if (!parsed) return;
    const { skill, taskId, checkout } = parsed;
    this.requested = { taskId, requestedCheckout: native?.pending ? checkout : null,
      checkout: native?.pending ? null : native?.checkout ?? checkout ?? (
      resolvesCheckout(skill, taskId) && taskId !== null ? null : this.defaultCheckout),
      project: native?.project ?? null, nativeCheckout: native?.kind ?? (taskCheckout(skill, taskId) && checkout ? 'explicit' : null) };
    try { this.select(skill, persist); } finally { this.requested = undefined; }
    return true;
  }
}
