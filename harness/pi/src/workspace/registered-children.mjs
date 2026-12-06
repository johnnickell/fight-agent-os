import { constants, closeSync, fstatSync, ftruncateSync, openSync, readFileSync, realpathSync, renameSync, unlinkSync, writeFileSync } from 'node:fs';
import { randomUUID } from 'node:crypto';
import { dirname, join } from 'node:path';
import { candidates, challenge, directory, privateDirectory, privateFile, sessionFileIdentity, sameSessionFile, limits, sdkOutputLimit } from '../observation/custody.mjs';
import { clean } from './presentation.mjs';

const activeStates = new Set(['starting', 'running', 'settled-awaiting-exit']);
const keys = ['task', 'role', 'provider', 'model', 'thinking', 'worktree', 'attempt'];
const sourceKey = item => `${item.generation}:${item.id}`;
function admitted(value, witness) {
  const sdk = value?.source === 'pi-subagents';
  if (!value || value.parent !== witness.parent || value.generation !== witness.generation || !/^[a-f0-9-]{36}$/.test(value.id) ||
      !Number.isSafeInteger(value.started) || value.started > witness.at || !Number.isSafeInteger(value.order) || value.order < 1 ||
      !Number.isSafeInteger(value.sequence) || value.sequence < 0 || !Number.isSafeInteger(value.receivedAt) || value.receivedAt > witness.at ||
      !['connected', 'starting', 'disconnected'].includes(value.state) || ![...activeStates, 'completed', 'failed'].includes(value.lifecycle) ||
      !Number.isFinite(value.heartbeatSeconds) || value.heartbeatSeconds < 1 || value.heartbeatSeconds > 60 ||
      (value.identity?.assignment !== undefined && (typeof value.identity.assignment !== 'string' || value.identity.assignment.length > 600)) ||
      !keys.every(key => typeof value.identity?.[key] === 'string' && value.identity[key].length > 0 && value.identity[key].length <= 2200) ||
      !Array.isArray(value.history) || value.history.length > limits.records || value.history.some(text => typeof text !== 'string' || text.length > (sdk ? sdkOutputLimit : 1200)) ||
      value.history.reduce((sum, text) => sum + text.length, 0) > limits.units ||
      !Number.isSafeInteger(value.omitted) || value.omitted < 0 ||
      (value.gaps !== undefined && (!Number.isSafeInteger(value.gaps) || value.gaps < 0)) ||
      (sdk
        ? value.exitCode !== null || !['running', 'completed', 'steered', 'aborted', 'stopped', 'error'].includes(value.upstreamStatus) ||
          value.lifecycle !== (value.upstreamStatus === 'running' ? 'running' : ['completed', 'steered'].includes(value.upstreamStatus) ? 'completed' : 'failed')
        : (['completed', 'failed'].includes(value.lifecycle) ? !Number.isInteger(value.exitCode) || value.exitCode < 0 || value.exitCode > 255 || (value.lifecycle === 'completed') !== (value.exitCode === 0) : value.exitCode !== null))) throw new Error('Invalid admitted child');
  if (clean(value.identity.worktree) !== value.identity.worktree || realpathSync(value.identity.worktree) !== value.identity.worktree) throw new Error('Noncanonical admitted worktree');
  return { ...value, identity: Object.fromEntries([...keys, ...(value.identity.assignment === undefined ? [] : ['assignment'])].map(key => [key, clean(value.identity[key]).replace(/\n/g, ' ')])), history: value.history.map(text => sdk ? clean(text) : clean(text).replace(/\n/g, ' ')), verified: true };
}
export class RegisteredChildren {
  constructor(cwd, changed = () => {}, { discover = candidates, verify = challenge, now = Date.now, preferences = true, retention = false } = {}) {
    this.cwd = realpathSync(cwd); this.changed = changed; this.discover = discover; this.verify = verify; this.now = now; this.preferences = preferences;
    this.retention = retention; this.retentionOwner = randomUUID();
    this.sources = new Map(); this.selected = null; this.pin = null; this.session = null; this.file = null;
    this.epoch = 0; this.closed = false; this.open = true; this.pending = null; this.paused = false; this.frozen = null;
    this.removed = 0;
    this.notice = 'Waiting for actual Pi session identity';
  }
  start(session, file) {
    if (this.closed || this.session !== null || typeof session !== 'string' || !session) return;
    this.session = session; this.sessionFile = file;
    if (this.retention) this.retentionPath = join(directory(this.cwd, session), 'main-view.json');
    try { this.file = file ? sessionFileIdentity(file) : null; } catch { this.file = null; }
    if (!this.file) this.notice = 'Native session file lifetime pending/unavailable; no child or log authority admitted';
    this.loadPreference(); return this.refresh();
  }
  sessionChanged(session, file) {
    if (session === this.session && file === this.file?.path) return;
    this.retain(null); this.invalidateRefresh(); this.sources.clear(); this.selected = null; this.pin = null; this.paused = false; this.frozen = null;
    this.removed = 0;
    this.session = null; this.file = null; this.notice = 'Session changed: old readers, pin and source context cleared'; this.changed();
    if (session) return this.start(session, file);
  }
  active(item) {
    return item?.verified && ['starting', 'connected'].includes(item.state) && activeStates.has(item.lifecycle) &&
      this.now() - item.receivedAt <= Math.max(5000, item.heartbeatSeconds * 3000);
  }
  completed(item) { return item?.verified && item.source === 'pi-subagents' && ['completed', 'failed'].includes(item.lifecycle); }
  recompute() {
    const previous = this.selected;
    if (this.pin && this.sources.has(this.pin)) this.selected = this.pin;
    else if (!(this.explicit && this.completed(this.sources.get(this.selected))) && !this.active(this.sources.get(this.selected))) {
      this.selected = [...this.sources.values()].filter(item => this.active(item)).sort((a, b) =>
        b.started - a.started || (a.generation === b.generation ? b.order - a.order : 0) || a.id.localeCompare(b.id)).map(sourceKey)[0] ??
        [...this.sources.values()].filter(item => this.completed(item))
          .sort((a, b) => b.started - a.started || b.order - a.order || a.id.localeCompare(b.id)).map(sourceKey)[0] ?? null;
    }
    if (previous !== this.selected) { this.explicit = false; this.paused = false; this.frozen = null; }
  }
  fileCurrent() {
    if (!this.file) return true;
    try { if (sameSessionFile(sessionFileIdentity(this.sessionFile), this.file)) return true; } catch {}
    this.invalidateRefresh(); this.sources.clear(); this.selected = null; this.pin = null; this.paused = false; this.frozen = null;
    this.session = null; this.file = null; this.sessionFile = null; this.retain(null);
    this.notice = 'Actual session file replaced/unavailable: admissions, pin and source authority cleared; reopen explicitly';
    return false;
  }
  invalidateRefresh() {
    this.epoch++; this.refreshController?.abort(); this.refreshController = null; this.pending = null;
  }
  async refresh() {
    if (this.closed || !this.open || !this.session || !this.fileCurrent() || !this.file || this.pending) return this.pending;
    const epoch = this.epoch, session = this.session, file = this.file;
    const controller = new AbortController(); this.refreshController = controller;
    const pending = (async () => {
      const next = new Map(); let refused = 0;
      try {
        for (const candidate of this.discover(this.cwd, session)) {
          if (controller.signal.aborted) return;
          try {
            const witness = await this.verify(this.cwd, session, candidate.path, candidate.descriptor, { signal: controller.signal });
            if (epoch !== this.epoch || this.closed || !this.open || !this.fileCurrent()) return;
            if (!sameSessionFile(witness.parentFile, file)) throw new Error('Actual Pi session file does not match launch custody');
            if (!Array.isArray(witness.children) || witness.children.length > limits.children) throw new Error('Custody child capacity exceeded');
            const admittedItems = [];
            for (const value of witness.children) {
              const item = admitted(value, witness), key = sourceKey(item), previous = this.sources.get(key);
              if (previous && (JSON.stringify(previous.identity) !== JSON.stringify(item.identity) || item.started !== previous.started || item.order !== previous.order || item.sequence < previous.sequence)) throw new Error('Attempt replaced or sequence regressed');
              admittedItems.push([key, item]);
            }
            for (const [key, item] of admittedItems) next.set(key, item);
          } catch { refused++; }
        }
        if (epoch !== this.epoch || this.closed || !this.open) return;
        // Count only previously observed removals; never claim a complete upstream history or infer their cause.
        this.removed = Math.min(Number.MAX_SAFE_INTEGER, this.removed + [...this.sources].filter(([key, item]) => item.verified && !next.has(key)).length);
        // Keep a pinned lost source visibly disconnected, but never use invalidated custody for logs.
        const lost = this.sources.get(this.pin);
        if (lost && !next.has(this.pin)) next.set(this.pin, { ...lost, verified: false, state: 'disconnected' });
        const preferred = this.restorablePreference(next);
        const priority = key => key === preferred?.key || key === this.pin || key === this.selected ? 1 : 0;
        const sorted = [...next.entries()].sort(([a, x], [b, y]) => priority(b) - priority(a) || y.started - x.started || a.localeCompare(b));
        this.sources = new Map(sorted.slice(0, limits.children)); this.recompute();
        this.notice = `${refused ? `${refused} stale/replaced/mismatched custody candidate(s) refused. ` : ''}${next.size > limits.children ? 'Capacity: newest eight plus retained selection/pin only. ' : ''}${next.size ? 'Trusted-local child association verified; pane is human-only' : 'No eligible monitor association; unregistered/unsupported children unavailable, never guessed'}`;
        if (this.removed) this.notice += ` · Observed lost/evicted attempts: ${this.removed}; window is not complete history`;
        this.restorePreference(preferred); this.savePreference(); this.changed();
      } catch { if (epoch === this.epoch && !this.closed) { for (const item of this.sources.values()) item.verified = false; this.recompute(); this.notice = 'Registration discovery unavailable/capacity exceeded; no unverified source admitted'; this.changed(); } }
    })().finally(() => {
      // A late old-session completion must not release the current refresh's lock.
      if (this.refreshController === controller) { this.pending = null; this.refreshController = null; }
    });
    this.pending = pending; return pending;
  }
  tick() {
    if (this.closed) return;
    if (!this.fileCurrent()) { this.changed(); return; }
    if (!this.file && this.sessionFile) {
      try { this.file = sessionFileIdentity(this.sessionFile); this.invalidateRefresh(); } catch {}
    }
    this.recompute(); this.changed(); void this.refresh();
  }
  get verifiedWorktree() { if (!this.fileCurrent()) return null; const item = this.sources.get(this.selected); return item?.verified ? item.identity.worktree : null; }
  get orderedSources() { return [...this.sources].sort(([a, x], [b, y]) => y.started - x.started || (x.generation === y.generation ? y.order - x.order : 0) || a.localeCompare(b)); }
  action(type) {
    if (this.closed || !this.session) return;
    if (type === 'toggle') {
      this.open = !this.open; this.invalidateRefresh();
      if (!this.open) { for (const item of this.sources.values()) { item.verified = false; item.state = 'disconnected'; } this.recompute(); this.notice = 'Readers closed; children unchanged'; }
      else void this.refresh();
    } else if (type === 'reconnect') { this.open = true; void this.refresh(); }
    else if (type === 'pin' && (this.pin !== null || this.selected !== null)) {
      this.preference = null; this.pin = this.pin === null ? this.selected : null;
      if (this.pin === null) this.explicit = false;
      this.recompute();
    }
    else if (type === 'next' || type === 'previous') {
      const eligible = this.orderedSources.filter(([key, item]) => this.active(item) || key === this.pin || this.completed(item)).map(([key]) => key);
      if (eligible.length) {
        const current = eligible.indexOf(this.selected), delta = type === 'next' ? 1 : -1;
        this.preference = null;
        this.selected = eligible[(current + delta + eligible.length) % eligible.length]; this.explicit = true;
        if (this.pin !== null) this.pin = this.selected;
      }
    } else if (type === 'pause') { this.paused = !this.paused; this.pausedSequence = this.sources.get(this.selected)?.sequence ?? 0; this.frozen = this.paused ? [...(this.sources.get(this.selected)?.history ?? [])] : null; }
    // A frozen display belongs to one selection, never a subsequently selected child.
    if (type !== 'pause') { this.paused = false; this.frozen = null; }
    this.savePreference(); this.changed();
  }
  // One expiring display hint in the existing custody directory, never membership or log authority.
  // A separate preference file keeps the main and companion writers from clobbering each other.
  retain(key) {
    if (!this.retention || !this.retentionPath) return;
    const temporary = `${this.retentionPath}.pending`;
    let fd;
    try {
      if (key && !this.closed && this.file && this.sources.get(key)?.verified &&
          sameSessionFile(sessionFileIdentity(this.sessionFile), this.file)) {
        privateDirectory(directory(this.cwd, this.session));
        fd = openSync(temporary, constants.O_WRONLY | constants.O_CREAT | constants.O_NOFOLLOW | constants.O_NONBLOCK, 0o600);
        const info = fstatSync(fd);
        if (!info.isFile() || info.nlink !== 1 || info.uid !== process.getuid() || info.mode & 0o077) throw new Error();
        ftruncateSync(fd, 0);
        writeFileSync(fd, JSON.stringify({ owner: this.retentionOwner, selected: key, parentFile: this.file, expires: this.now() + 5000 }));
        closeSync(fd); fd = undefined; renameSync(temporary, this.retentionPath);
      } else {
        privateFile(this.retentionPath);
        if (JSON.parse(readFileSync(this.retentionPath, 'utf8')).owner === this.retentionOwner) unlinkSync(this.retentionPath);
      }
    } catch {
      // Real source loss releases the hint too; a crashed reader expires after five seconds.
      try { privateFile(this.retentionPath); if (JSON.parse(readFileSync(this.retentionPath, 'utf8')).owner === this.retentionOwner) unlinkSync(this.retentionPath); } catch {}
    } finally { if (fd !== undefined) closeSync(fd); try { privateFile(temporary); unlinkSync(temporary); } catch {} }
  }
  loadPreference() {
    this.preference = null;
    if (!this.preferences) return;
    try {
      const path = join(directory(this.cwd, this.session), 'preference.json'); privateFile(path);
      const saved = JSON.parse(readFileSync(path, 'utf8'));
      const pinned = saved.pin != null;
      const key = pinned ? saved.pin : saved.explicit === true ? saved.selected : null;
      if (typeof key === 'string' && /^[a-f0-9-]{36}:[a-f0-9-]{36}$/.test(key)) this.preference = { key, pinned };
    } catch {}
  }
  restorablePreference(sources) {
    const choice = this.preference; if (!choice) return null;
    const item = sources.get(choice.key);
    // An editable hint can stay pending without admitting a child or reserving a pane slot.
    return (choice.pinned ? item?.verified : this.active(item) || this.completed(item)) ? choice : null;
  }
  restorePreference(choice) {
    if (!choice || !this.sources.has(choice.key)) return;
    if (this.selected !== choice.key) { this.paused = false; this.frozen = null; }
    this.selected = choice.key;
    this.pin = choice.pinned ? choice.key : null;
    this.explicit = !choice.pinned;
    this.preference = null;
  }
  savePreference() {
    if (!this.preferences || !this.session || this.closed || this.preference) return;
    let fd, temporary;
    try {
      const root = directory(this.cwd, this.session), path = join(root, 'preference.json');
      privateDirectory(root);
      try { if (privateFile(path).nlink !== 1) throw new Error(); } catch (error) { if (error.code !== 'ENOENT') throw error; }
      // Stage one level up so concurrent saves never consume a custody scan slot.
      const staging = dirname(root); privateDirectory(staging);
      const pending = join(staging, `.preference-${randomUUID()}.pending`);
      fd = openSync(pending, constants.O_WRONLY | constants.O_CREAT | constants.O_EXCL | constants.O_NOFOLLOW, 0o600);
      temporary = pending;
      writeFileSync(fd, JSON.stringify({ selected: this.selected, pin: this.pin, explicit: this.explicit === true }) + '\n');
      closeSync(fd); fd = undefined;
      renameSync(temporary, path); temporary = undefined;
    } catch { this.notice += ' · Preference not saved'; } finally {
      if (fd !== undefined) closeSync(fd);
      if (temporary) try { unlinkSync(temporary); } catch {}
    }
  }
  view() {
    const item = this.sources.get(this.selected);
    return ['AUTOMATIC current-session children · observation only', `${this.pin === null ? 'UNPINNED' : 'PINNED'} · ${item ? `${item.identity.role} ${item.identity.task}` : 'IDLE — no eligible active child'}${this.open ? '' : ' · READERS CLOSED'}`,
      '[ / ] choose · f pin/unpin · p pause · c readers · r rediscover', `Primary session: ${clean(this.session ?? '(waiting)')}`,
      ...[...this.sources.entries()].map(([key, source]) => `${key === this.selected ? '>' : ' '} ${key === this.pin ? '[PIN] ' : ''}${source.identity.role} ${source.identity.task} · ${source.verified ? (this.active(source) ? source.state : 'unknown/inactive — heartbeat expired or last known terminal') : 'CUSTODY LOST'}/${source.lifecycle}\n  Worktree ${source.identity.worktree}\n  Attempt ${source.identity.attempt}\n  Generation ${source.generation} · child ${source.id}`),
      this.notice, item ? `Last known ${item.source === 'pi-subagents' ? `upstream ${item.upstreamStatus} (SDK; no process exit or acceptance)` : `${item.lifecycle}${item.exitCode === null ? '' : ` (exit ${item.exitCode}; not acceptance)`}`} · sequence ${item.sequence} · omitted ${item.omitted} · pipe gaps ${item.gaps ?? 'unknown (earlier custodian)'}${this.paused ? ' · DISPLAY PAUSED' : ''}` : 'Legacy/unregistered children unavailable; never relaunched',
      ...(this.paused ? this.frozen ?? [] : item?.history ?? []), 'Conversation cwd/grants unchanged; no pane output enters Pi/model context.'].join('\n');
  }
  close() { if (this.closed) return; this.retain(null); this.savePreference(); this.closed = true; this.invalidateRefresh(); this.sources.clear(); this.selected = null; this.pin = null; this.paused = false; this.frozen = null; }
}
