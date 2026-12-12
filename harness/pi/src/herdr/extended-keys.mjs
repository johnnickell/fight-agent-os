/** Decode the unmodified CSI-u presses that readline frames but does not name */
export function extendedEnterOrEscape(sequence) {
  return { '\x1b[13u': 'enter', '\x1b[13;1u': 'enter', '\x1b[27u': 'escape', '\x1b[27;1u': 'escape' }[sequence];
}
