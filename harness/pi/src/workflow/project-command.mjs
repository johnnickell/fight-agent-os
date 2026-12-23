import { execFile, spawnSync } from 'node:child_process';
import { accessSync, constants, lstatSync, readFileSync, realpathSync } from 'node:fs';
import { delimiter, dirname, isAbsolute, join } from 'node:path';
import { git, worktreeRoots } from '../build/target.mjs';

export const projectRunbook = project => join(project.source ?? project.installation, 'docs/engineering/PROJECT_ENVIRONMENTS.md');
const validSlug = /^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/;
const legacyUsage = /^Project operation incomplete: Use project SLUG \{worktree\|up\|status\|logs\|stop\|down(?:\|allocation)?\} \{TASK-NNNNN\|--main\}$/;

// The committed profile selects the lifecycle; the machine map only resolves its slug.
export function projectLifecycle(root, { isolatedBuild = false } = {}) {
  const profile = 'etc/local-tooling.json';
  if (!/^100(?:644|755) blob /.test(git(root, 'ls-tree', 'HEAD', '--', profile))) return;
  if (JSON.parse(git(root, 'show', `HEAD:${profile}`)).project_lifecycle !== 'fight-project') return;
  const command = process.env.PATH?.split(delimiter).filter(isAbsolute).map(path => join(path, 'fight-project')).find(path => {
    try { return realpathSync(path).endsWith('/bin/project'); } catch { return false; }
  });
  const source = command && dirname(dirname(realpathSync(command)));
  const installation = process.env.FIGHT_PROJECT_INSTALLATION ?? (source && worktreeRoots(source)[0]);
  if (!command || !installation) throw Error('Verify the installed fight-project and its project registration');
  const project = { installation: realpathSync(installation), command, source,
    supplier: process.env.FIGHT_INGRESS_SUPPLIER ? realpathSync(process.env.FIGHT_INGRESS_SUPPLIER) : null };
  project.slug = registeredSlug(project, root, { allowLegacy: true });
  const selected = isolatedBuild && managedProjectSelection(project);
  if (!selected) return project;
  const { project: to, reason } = selected;
  projectSelectionFiles(to);
  requireSameRegistration({ ...to, installation: project.installation }, root);
  if (to.installation !== project.installation) requireSameRegistration(to, root);
  return { ...to, selectionReason: reason };
}

function registeredSlug(project, root, { allowLegacy = false } = {}) {
  const result = spawnSync(project.command, ['--registration', root], { cwd: root, encoding: 'utf8', timeout: 30_000,
    env: { ...process.env, FIGHT_PROJECT_INSTALLATION: project.installation } });
  const diagnostic = result.stderr?.trim();
  if (allowLegacy && result.status === 1 && !result.stdout?.trim() && legacyUsage.test(diagnostic)) {
    return legacyRegisteredSlug(project, root);
  }
  let registration;
  try { registration = JSON.parse(result.stdout); } catch { /* Report the native failure below. */ }
  if (result.status !== 0 || registration?.root !== root || registration.installation !== project.installation ||
      typeof registration.slug !== 'string' || !validSlug.test(registration.slug)) {
    throw Error(`Cannot verify project registration using ${project.command}. ${diagnostic || 'Restore the matching launcher and project map.'}`);
  }
  return registration.slug;
}

// Pre-query launchers still validate their own map at invocation. Pi only needs the old slug lookup to address them.
function legacyRegisteredSlug(project, root) {
  const file = join(project.installation, 'var/projects.json');
  try {
    if (realpathSync(file) !== file || !lstatSync(file).isFile()) throw Error();
    const slugs = Object.entries(JSON.parse(readFileSync(file, 'utf8'))).filter(([, path]) => path === root);
    if (slugs.length === 1 && validSlug.test(slugs[0][0])) return slugs[0][0];
  } catch { /* Name the original map and remedy below. */ }
  throw Error(`Cannot resolve the project slug for ${project.command}. Restore the original registration in ${file}.`);
}

export function requireSameRegistration(project, root, { historical = false } = {}) {
  const slug = historical ? legacyRegisteredSlug(project, root) : registeredSlug(project, root);
  if (slug !== project.slug) throw Error('The selected project registration differs from the saved slug. Restore the original registration.');
}

// Only explicit owner-managed selections can replace a saved command; PATH is not consulted here.
export function managedProjectSelection(from) {
  const file = join(from.installation, 'var/project-installations.json');
  let choices;
  try { choices = JSON.parse(readFileSync(file, 'utf8')); }
  catch (error) {
    if (error.code === 'ENOENT') return;
    throw Error(`Cannot read managed fight-project selection: ${file}. Correct it before continuing.`);
  }
  const pilot = Object.hasOwn(choices?.pilots ?? {}, from.slug);
  const choice = pilot ? choices.pilots[from.slug] : choices?.default;
  if (choice === undefined) return;
  const { source, registration = from.installation } = choice ?? {};
  if (![source, registration].every(path => typeof path === 'string' && isAbsolute(path))) {
    throw Error(`Use absolute source and registration directories in ${file}.`);
  }
  if (source === from.source && registration === from.installation) return;
  const command = join(source, 'bin/project');
  return { reason: pilot ? `managed pilot for ${from.slug}` : 'managed default', project: {
    ...from, source, installation: registration, command,
    ...(registration !== from.installation && !from.supplier && { supplier: from.installation, supplierOptional: true }),
  } };
}

export function projectSelectionFiles(project) {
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
    return [command, guide, registration].map(path => {
      const { dev, ino, size, mtimeNs, ctimeNs } = lstatSync(path, { bigint: true });
      return { dev, ino, size, mtimeNs, ctimeNs };
    });
  } catch (error) {
    throw Error(`The fight-project command, matching runbook, or registration is unavailable: ${project.command}. Restore that exact installation before continuing.`, { cause: error });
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
