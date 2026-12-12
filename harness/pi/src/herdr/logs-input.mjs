import { emitKeypressEvents } from 'node:readline';
import { extendedEnterOrEscape } from './extended-keys.mjs';

/** Decode and bound human-only log-pane input, including split/coalesced terminal sequences */
export function installLogInput(input, logs, { closing, close, canChoose, scroll, changed }) {
  let actions = Promise.resolve(), queued = 0;
  emitKeypressEvents(input);
  input.on('keypress', (text, key) => {
    if (key.name === 'q' || key.ctrl && key.name === 'c') { void close(); return; }
    if (key.name === 'pageup' || key.name === 'pagedown') {
      const delta = key.name === 'pageup' ? 5 : -5;
      scroll(logs.logs.menu ? -delta : delta); changed(); return;
    }
    const name = extendedEnterOrEscape(key.sequence) ?? key.name;
    const action = { up: 'up', down: 'down', return: 'choose', enter: 'choose', escape: 'cancel' }[name] ??
      { s: 'select', ' ': 'mark', f: 'follow', m: 'main', p: 'pause', c: 'toggle', r: 'reconnect', i: 'info' }[text];
    if (!action || queued >= 16 || closing()) return;
    queued++; scroll(0, true);
    // Submit now: bind accepted controls to their current stack/generation before a later tick.
    const pending = logs.action(action, { canChoose }).catch(() => {
      if (!closing()) logs.hold('UNAVAILABLE — reader action failed; reopen from native Pi');
    }).finally(() => { queued--; });
    actions = Promise.all([actions, pending]).then(() => {});
  });
  return { settled: () => actions, pending: () => queued };
}
