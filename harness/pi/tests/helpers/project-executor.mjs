import childProcess from 'node:child_process';
import fs from 'node:fs';
import { syncBuiltinESMExports } from 'node:module';

// Harness scratch is mounted noexec. Keep real file/registration checks and substitute only fixture launches.
export function mockProjectExecutor(t, executors) {
  const { accessSync } = fs, { execFile } = childProcess;
  const access = t.mock.method(fs, 'accessSync', (path, mode) => {
    if (!executors.has(path)) return accessSync(path, mode);
    if (mode === fs.constants.X_OK && !(fs.statSync(path).mode & 0o111)) throw Error(`Fixture is not executable: ${path}`);
  });
  const invoke = t.mock.method(childProcess, 'execFile', (file, args, options, callback) => {
    if (!executors.has(file)) return execFile(file, args, options, callback);
    const { code = 0, report, diagnostic = '' } = executors.get(file)(args, options);
    queueMicrotask(() => callback(code ? Object.assign(Error(diagnostic), { code }) : null, JSON.stringify(report), diagnostic));
  });
  syncBuiltinESMExports();
  t.after(() => { access.mock.restore(); invoke.mock.restore(); syncBuiltinESMExports(); });
}
