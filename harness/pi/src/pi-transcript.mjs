import { closeSync, constants, fstatSync, openSync, readSync, readdirSync, realpathSync } from 'node:fs';
import { join } from 'node:path';

export const uuid = value => typeof value === 'string' && /^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/.test(value);

export function entries(directory) {
  if (realpathSync(directory) !== directory) throw new Error('Indirect directory');
  return readdirSync(directory, { withFileTypes: true });
}

// Never follow a pathname supplied by a receipt. Reject aliases, hard links and special files.
export function readOwned(path, limit, prefix = false) {
  if (realpathSync(path) !== path) throw new Error('Indirect file');
  const fd = openSync(path, constants.O_RDONLY | constants.O_NOFOLLOW | constants.O_NONBLOCK);
  try {
    const stat = fstatSync(fd);
    if (!stat.isFile() || stat.nlink !== 1 || stat.uid !== process.getuid() || (!prefix && stat.size > limit)) throw new Error('Unavailable file');
    const bytes = Buffer.alloc(Math.min(stat.size, limit));
    let offset = 0;
    while (offset < bytes.length) {
      const n = readSync(fd, bytes, offset, bytes.length - offset, null);
      if (!n) throw new Error('Changed file');
      offset += n;
    }
    return bytes.toString('utf8');
  } finally { closeSync(fd); }
}

export function readSession(directory, id, cwd, visit) {
  if (!uuid(id)) throw new Error('Missing session');
  const matches = entries(directory).filter(file => file.name.endsWith('_' + id + '.jsonl'));
  if (matches.length !== 1 || !matches[0].isFile()) throw new Error('Ambiguous session');
  const path = join(directory, matches[0].name);
  const lines = (visit ? readOwned(path, 64 * 1024 * 1024) : readOwned(path, 8192, true)).trimEnd().split('\n');
  const header = JSON.parse(lines.shift());
  if (header?.type !== 'session' || header.id !== id || header.cwd !== cwd) throw new Error('Unrelated session');
  if (visit) for (const line of lines) visit(JSON.parse(line));
  return header.timestamp;
}

const sensitive = /(?:password|passwd|secret|private.key|cookie|api.?key|bearer|authorization:|(?:passphrase|credential|token|key|pwd)\b|\b\w+\s*=|(?:sk|ghp|xox[baprs])[-_]|https?:\/\/|\/Users\/|@|[A-Za-z0-9_+/=-]{30,})/i;
const levels = ['off', 'minimal', 'low', 'medium', 'high', 'xhigh', 'max'];
export const level = value => levels.includes(value) ? value : null;

export function conversation(showText) {
  const facts = { users: 0, responses: 0, tools: 0, toolErrors: 0, usageSamples: 0, tokens: null,
    reasoningTokens: null, estimatedUsd: null, reportedEffort: [], ...(showText && { turns: [], failedTools: [], omitted: 0 }) };
  function add(key, value) {
    if (Number.isSafeInteger(value) && value >= 0) facts[key] = (facts[key] ?? 0) + value;
  }
  function observe({ type, message, timestamp }) {
    if (type !== 'message' || !message) return;
    const { role, content, usage } = message;
    if (role === 'toolResult') {
      facts.tools++;
      if (message.isError === true) {
        facts.toolErrors++;
        if (showText && facts.failedTools.length < 20 && Number.isFinite(Date.parse(timestamp))) {
          const name = ['bash', 'read', 'write', 'edit', 'fight_build_stage'].includes(message.toolName) ? message.toolName : 'other';
          facts.failedTools.push({ at: new Date(timestamp).toISOString(), name });
        }
      }
      return;
    }
    if (role === 'assistant') {
      facts.responses++;
      if (Number.isSafeInteger(usage?.totalTokens) && usage.totalTokens >= 0) facts.usageSamples++;
      add('tokens', usage?.totalTokens);
      add('reasoningTokens', usage?.reasoning);
      const cost = usage?.cost?.total;
      if (Number.isFinite(cost) && cost > 0) facts.estimatedUsd = (facts.estimatedUsd ?? 0) + cost;
      const effort = level(message.providerThinkingLevel);
      if (effort && !facts.reportedEffort.includes(effort)) facts.reportedEffort.push(effort);
    } else if (role === 'user') facts.users++;
    else return;
    if (!showText || !Number.isFinite(Date.parse(timestamp))) return;
    const blocks = typeof content === 'string' ? [{ type: 'text', text: content }] : content;
    if (!Array.isArray(blocks)) return;
    for (const block of blocks) {
      if (block?.type !== 'text' || typeof block.text !== 'string') continue;
      const text = block.text.replace(/\s+/g, ' ').trim();
      if (!text) continue;
      if (sensitive.test(text) || /<skill\b|<system\b/i.test(text)) { facts.omitted++; continue; }
      if (facts.turns.length === 40) {
        // Keep the opening exchange and the most recent corrections and outcome.
        facts.turns.splice(10, 1);
        facts.omitted++;
      }
      facts.turns.push({ at: new Date(timestamp).toISOString(), role, text: text.slice(0, 320), ...(text.length > 320 && { truncated: true }) });
    }
  }
  return { facts, observe };
}
