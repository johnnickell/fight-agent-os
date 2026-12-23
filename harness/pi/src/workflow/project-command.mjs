import { execFile, spawnSync } from 'node:child_process';
import { accessSync, constants, lstatSync, readFileSync, realpathSync } from 'node:fs';
import { delimiter, dirname, isAbsolute, join } from 'node:path';
import { git, worktreeRoots } from '../build/target.mjs';

export const projectRunbook = project => join(project.source ?? project.installation, 'docs/engineering/PROJECT_ENVIRONMENTS.md');

// The committed profile selects the lifecycle; the machine map only resolves its slug.
export function projectLifecycle(root) {
  const profile = 'etc/local-tooling.json';
  if (!/^100(?:644|755) blob /.test(git(root, 'ls-tree', 'HEAD', '--', profile))) return;
  if (JSON.parse(git(root, 'show', `HEAD:${profile}`)).project_lifecycle !== 'fight-project') return;
  const command = process.env.PATH?.split(delimiter).filter(isAbsolute).map(path => join(path, 'fight-project')).find(path => {
    try { return realpathSync(path).endsWith('/bin/project'); } catch { return false; }
  });
  const source = command && dirname(dirname(realpathSync(command)));
  const installation = process.env.FIGHT_PROJECT_INSTALLATION ?? (source && worktreeRoots(source)[0]);
  if (!installation) throw Error('Verify the installed fight-project and its project registration');
  const map = JSON.parse(readFileSync(join(installation, 'var/projects.json'), 'utf8'));
  const slugs = Object.keys(map).filter(slug => map[slug] === root);
  if (!command || slugs.length !== 1 || !/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/.test(slugs[0])) throw Error('Verify the installed fight-project and its project registration');
  return { slug: slugs[0], installation: realpathSync(installation), command, source,
    supplier: process.env.FIGHT_INGRESS_SUPPLIER ? realpathSync(process.env.FIGHT_INGRESS_SUPPLIER) : null };
}

// The corrected command and its guide stay paired; the saved ingress supplier does not move.
export function proposedProjectSelection(from, source, installation) {
  if (![source, installation].every(isAbsolute)) throw Error('Use absolute command source and registration directories');
  source = realpathSync(source);
  installation = realpathSync(installation);
  return { ...from, source, installation, command: join(source, 'bin/project'),
    ...(installation !== from.installation && !from.supplier && { supplier: from.installation, supplierOptional: true }) };
}

export function validateProjectSelection(project, base) {
  try {
    const command = realpathSync(project.command);
    const source = project.source ?? dirname(dirname(command));
    const guide = projectRunbook({ ...project, source });
    const registration = join(project.installation, 'var/projects.json');
    accessSync(command, constants.X_OK);
    if (command !== join(source, 'bin/project') || !lstatSync(command).isFile() ||
        realpathSync(guide) !== guide || !lstatSync(guide).isFile() ||
        realpathSync(registration) !== registration || !lstatSync(registration).isFile() ||
        project.supplier && realpathSync(project.supplier) !== project.supplier) throw Error();
    const map = JSON.parse(readFileSync(registration, 'utf8'));
    const slugs = Object.keys(map).filter(slug => map[slug] === base);
    if (slugs.length !== 1 || slugs[0] !== project.slug) throw Error();
    const files = [command, guide, registration].map(path => {
      const { dev, ino, size, mtimeNs, ctimeNs } = lstatSync(path, { bigint: true });
      return { dev, ino, size, mtimeNs, ctimeNs };
    });
    return { command, files };
  } catch {
    throw Error(`The fight-project command, matching runbook, or registration is unavailable: ${project.command}. Restore that exact installation before continuing.`);
  }
}

export function requireProjectLifecycle(project) {
  if (!project) throw Error('Managed lifecycle needs the committed "project_lifecycle": "fight-project" declaration in etc/local-tooling.json. Repository commands are unchanged. Resume earlier runs on their original harness.');
  return project;
}

function deliveryInputs(publication, evidenceDir, checkout) {
  if (!publication?.pr || publication.draft || !/^[a-f0-9]{40}$/.test(publication.head)) throw Error('No verified ready publication for retirement');
  const outcome = join(evidenceDir, 'land.md');
  if (!isAbsolute(outcome) || outcome.startsWith(`${checkout}/`) || !lstatSync(outcome, { throwIfNoEntry: false })?.isFile() ||
      realpathSync(outcome) !== outcome) throw Error('The original delivery outcome is missing or not outside the retiring checkout');
  return { oid: publication.head, pr: publication.pr, outcome };
}

export async function retireDelivery(subject, evidenceDir, verifyPublication) {
  let inputs, hold;
  try { inputs = deliveryInputs(verifyPublication(), evidenceDir, subject.checkout); }
  catch (error) { hold = error instanceof Error ? error.message : 'Delivery evidence is unavailable'; }
  const result = await runProject(subject.project, subject, 'down', inputs);
  return { result, hold };
}

export function runProject(project, { base, checkout, task, branch }, action, { oid, pr, outcome, onto, planReopening } = {}) {
  if (project.source && realpathSync(project.command) !== join(project.source, 'bin/project')) throw Error('The original installed project command changed');
  const selector = checkout === base ? '--main' : task;
  if (selector === '--main' && project.main !== true) throw Error('Main was not explicitly selected for this assignment');
  const env = { ...process.env };
  for (const key of Object.keys(env)) if (key.startsWith('FIGHT_PROJECT_') || key === 'FIGHT_INGRESS_SUPPLIER') delete env[key];
  Object.assign(env, { FIGHT_PROJECT_INSTALLATION: project.installation, FIGHT_PROJECT_ROOT: base,
    ...(project.supplier && { FIGHT_INGRESS_SUPPLIER: project.supplier }),
    ...(project.supplierOptional && { FIGHT_PROJECT_IMPLICIT_SUPPLIER: '1' }),
    ...(checkout && { FIGHT_PROJECT_CHECKOUT: checkout }), ...(branch && { FIGHT_PROJECT_BRANCH: branch }),
    ...(action === 'worktree' && onto && { FIGHT_PROJECT_BASE_OID: onto }),
    ...(action === 'worktree' && planReopening && { FIGHT_PROJECT_PLAN_REOPENING: '1' }),
    ...(action === 'down' && selector !== '--main' && oid && { FIGHT_PROJECT_RETIRE_OID: oid,
      ...(pr && outcome && { FIGHT_PROJECT_RETIRE_PR: pr, FIGHT_PROJECT_RETIRE_OUTCOME: outcome }) }) });
  const args = [project.slug, action, selector], options = { cwd: base, env, encoding: 'utf8', maxBuffer: 2 ** 20 };
  if (action === 'worktree') {
    const child = spawnSync(project.command, args, options);
    if (child.error) throw child.error;
    return report(child.stdout, child.stderr, child.status);
  }
  return new Promise((resolve, reject) => {
    execFile(project.command, args, action === 'allocation' ? { ...options, timeout: 30_000 } : options, (error, stdout, stderr) => {
      if (error && typeof error.code !== 'number') return reject(error);
      try { resolve(report(stdout, stderr, error?.code ?? 0)); } catch (cause) { reject(cause); }
    });
  });
  function report(stdout, stderr, status) {
    let result;
    try { result = JSON.parse(stdout.trimEnd().split('\n').at(-1)); } catch { /* Report missing command result below. */ }
    if (result?.slug !== project.slug || result.task !== (selector === '--main' ? null : task) || result.action !== action ||
        !Array.isArray(result.completed) || checkout && result.checkout != null && result.checkout !== checkout) {
      throw Error(`fight-project did not report the bound assignment${stderr ? `: ${stderr.trim()}` : ''}`);
    }
    const logs = action === 'logs' && stdout.trimEnd().split('\n').slice(0, -1).join('\n');
    return { ...result, ok: status === 0, ...(logs && { logs }), ...(stderr.trim() && { diagnostic: stderr.trim() }) };
  }
}
