import { build } from 'esbuild';
import { execFileSync } from 'node:child_process';
import { copyFile, mkdir, mkdtemp, rm, symlink, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import process from 'node:process';

const reports = resolve('../.runs/build/reports/client');
const temporary = await mkdtemp(join(tmpdir(), 'fight-react-consumer-'));
try {
  const [packed] = JSON.parse(
    execFileSync(
      'npm',
      ['pack', '../packages/react', '--ignore-scripts', '--json', '--pack-destination', temporary],
      { encoding: 'utf8' }
    )
  );
  const modules = join(temporary, 'node_modules');
  const installed = join(modules, '@fight-systems/react-foundation');
  await mkdir(installed, { recursive: true });
  execFileSync('tar', [
    '-xzf',
    join(temporary, packed.filename),
    '--strip-components=1',
    '-C',
    installed
  ]);
  // Use the one locked dependency install; the library itself must resolve from extracted bytes.
  for (const dependency of [
    'react',
    'react-dom',
    'react-bootstrap',
    'bootstrap',
    'formik',
    '@types'
  ]) {
    await symlink(resolve('node_modules', dependency), join(modules, dependency), 'dir');
  }
  await writeFile(
    join(temporary, 'consumer.tsx'),
    `
import { createAccountSession, LoginPage } from '@fight-systems/react-foundation/account';
import type { AccountSession, AccountSessionOptions, RealtimeGrant } from '@fight-systems/react-foundation/account';
import { BrandProvider, PageHeading, ShellLayout } from '@fight-systems/react-foundation/controls';
import '@fight-systems/react-foundation/styles.css';
export function observeRealtimeGrant(session: AccountSession, update: (grant: string | null) => void): () => void {
  const { getRealtimeGrant, subscribeRealtimeGrant } = session.coordinator;
  const read = () => update(getRealtimeGrant());
  const unsubscribe = subscribeRealtimeGrant(read);
  read();
  return unsubscribe;
}
export function handoff(session: AccountSession, previous: RealtimeGrant | null): string | null {
  const { captureRealtimeGrant, canOverlapRealtimeGrants } = session.coordinator;
  const next = captureRealtimeGrant();
  return next && canOverlapRealtimeGrants(previous, next) ? next.credential : null;
}
export function Account() {
  const options: AccountSessionOptions = { realtimeRenewalLeadMs: 10_000 };
  const session = createAccountSession({ schemaVersion: 2, apiBasePath: '/api/v1' }, () => ({ clear() {}, dispose() {} }), options);
  return <BrandProvider brand={{ name: 'Harbor Desk' }}><ShellLayout><PageHeading>Sign in</PageHeading><LoginPage service={session.coordinator} schemas={session.schemas} /></ShellLayout></BrandProvider>;
}
`
  );
  await writeFile(join(temporary, 'css.d.ts'), "declare module '*.css';\n");
  execFileSync(
    process.execPath,
    [
      resolve('node_modules/typescript/bin/tsc'),
      '--noEmit',
      '--strict',
      '--jsx',
      'react-jsx',
      '--lib',
      'ES2022,DOM,DOM.Iterable',
      '--module',
      'ESNext',
      '--moduleResolution',
      'Bundler',
      'consumer.tsx',
      'css.d.ts'
    ],
    { cwd: temporary, stdio: 'inherit' }
  );
  const bundle = await build({
    absWorkingDir: temporary,
    entryPoints: ['consumer.tsx'],
    bundle: true,
    outdir: 'out',
    write: false,
    format: 'esm',
    jsx: 'automatic',
    metafile: true,
    logLevel: 'silent'
  });
  const inputs = Object.keys(bundle.metafile.inputs);
  if (
    !inputs.includes('node_modules/@fight-systems/react-foundation/dist/styles.css') ||
    !inputs.includes('node_modules/@fight-systems/react-foundation/dist/account.js') ||
    !inputs.includes('node_modules/@fight-systems/react-foundation/dist/controls.js')
  ) {
    throw new Error('Consumer did not resolve all public entry points from the packed library');
  }
  await copyFile(join(temporary, packed.filename), join(reports, packed.filename));
  await writeFile(join(reports, 'fight-react-pack.json'), `${JSON.stringify(packed, null, 2)}\n`);
  console.log(`Qualified ${packed.id}: ${packed.entryCount} packed files, ${packed.integrity}`);
} finally {
  await rm(temporary, { recursive: true, force: true });
}
