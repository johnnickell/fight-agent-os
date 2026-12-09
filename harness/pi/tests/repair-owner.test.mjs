import assert from 'node:assert/strict';
import test from 'node:test';
import { randomUUID } from 'node:crypto';
import { mkdtempSync, mkdirSync, writeFileSync, rmSync, realpathSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { repairOwnerHint } from '../src/build/repair-owner.mjs';

test('resume guidance matches the saved parent history and distinguishes independent Builds', async t => {
  const root = realpathSync(mkdtempSync(join(tmpdir(), "Pi's repair ")));
  t.after(() => rmSync(root, { recursive: true, force: true }));
  const task = 'TASK-00001', current = randomUUID();
  const files = new Map();
  const find = (_cwd, id) => files.get(id);
  const hint = (id = current) => repairOwnerHint({ roots: [root], task, current: id, find });
  function receipt(workflow = 'build', recordedParent) {
    const parent = randomUUID(), attempt = join(root, '.runs/build', task, 'run', parent);
    mkdirSync(attempt, { recursive: true });
    const data = { workflow, parent, base: root, task, attempt, repairsUsed: 5, repairLimit: 5, checkout: root };
    writeFileSync(join(attempt, 'sdk-outcome.json'), JSON.stringify(data));
    const file = join(root, parent + '.jsonl');
    files.set(parent, file);
    writeFileSync(file, [
      { type: 'session', id: parent, cwd: root },
      { type: 'custom', customType: 'fight-build-sdk-attempt-v1', data: { ...data, parent: recordedParent ?? parent } },
    ].map(row => JSON.stringify(row)).join('\n'));
    return parent;
  }
  receipt('sync');
  receipt('build', current); // Copied history belongs to a different parent.
  assert.match(await hint(), /Could not verify/);
  const owner = receipt();
  const text = await hint();
  assert.ok(text.includes(owner) && text.includes('5 of 5'));
  assert.ok(text.includes("cd -- '" + root.replaceAll("'", "'\\''") + "' && pi --session '"));
  assert.match(await hint(owner), /This session owns/);
  const other = receipt();
  const ambiguous = await hint();
  assert.match(ambiguous, /Multiple Build sessions/);
  assert.ok(ambiguous.includes(owner) && ambiguous.includes(other));
});
