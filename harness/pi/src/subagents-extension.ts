import { basename, dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { getAgentDir, type ExtensionAPI } from '@earendil-works/pi-coding-agent';
import { selectSessionSource } from '../vendor/pi-subagents/src/package-resources.js';
import installSubagents from '../vendor/pi-subagents/src/index.js';

/** Select Fight's packaged defaults for the single generic execution engine. */
export default function installFightSubagents(pi: ExtensionAPI) {
  // A worker may start after the personal package selection changed.
  const root = dirname(dirname(fileURLToPath(import.meta.url)));
  const releases = join(getAgentDir(), 'fight-harness', 'releases');
  const managed = (source: string) => dirname(source) === releases && /^[a-f0-9]{64}$/.test(basename(source));
  if (managed(root)) selectSessionSource(source => managed(source) ? root : source);
  installSubagents(pi, fileURLToPath(new URL('../profiles/subagents.json', import.meta.url)));
}
