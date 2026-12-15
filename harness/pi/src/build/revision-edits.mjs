import { createHash } from 'node:crypto';
import { closeSync, constants, lstatSync, openSync, readSync, realpathSync } from 'node:fs';
import { join } from 'node:path';
import { gitOutput } from './target.mjs';

// Porcelain v2 includes index blob IDs and modes. Bind working bytes too, including untracked files.
export function revisionSnapshot(checkout) {
  const status = gitOutput(checkout, '--no-optional-locks', 'status', '--porcelain=v2', '-z', '--no-renames',
    '--untracked-files=all', '--ignore-submodules=none');
  if (!status) return { digest: null, files: '' };
  const unsupported = () => { throw Error('Cannot verify all pending revision paths. Preserve them and inspect git status before retrying.'); };
  if (status.includes('\ufffd')) unsupported();
  const hash = createHash('sha256').update(status), files = [], buffer = Buffer.alloc(65536);
  for (const row of status.slice(0, -1).split('\0')) {
    const tracked = /^1 (..) N\.\.\. (?:[0-7]{6} ){3}(?:[a-f0-9]+ ){2}(.+)$/s.exec(row);
    if (!tracked && !row.startsWith('? ')) unsupported();
    const path = tracked ? tracked[2] : row.slice(2);
    files.push((tracked ? tracked[1] : '??') + ' ' + JSON.stringify(path));
    const file = join(checkout, path);
    const stat = lstatSync(file, { throwIfNoEntry: false });
    if (!stat && tracked?.[1].includes('D')) {
      hash.update('deleted\0');
      continue;
    }
    if (!stat?.isFile() || !file.startsWith(checkout + '/') || realpathSync(file) !== file) unsupported();
    const fd = openSync(file, constants.O_RDONLY | constants.O_NOFOLLOW);
    try {
      const bytes = createHash('sha256');
      let n;
      while ((n = readSync(fd, buffer))) bytes.update(buffer.subarray(0, n));
      hash.update(stat.mode + ':' + bytes.digest('hex') + '\0');
    } finally { closeSync(fd); }
  }
  return { digest: hash.digest('hex'), files: files.join('\n') };
}
