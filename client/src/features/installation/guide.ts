type Source = readonly [label: string, url: string];
type Task = Readonly<{
  title: string;
  purpose: string;
  action: string;
  command?: string;
  expected: string;
  verify: string;
  recovery: string;
  sources: readonly Source[];
}>;

const runtime: Source = [
  'Fight Planning runtime',
  'https://github.com/johnnickell/fight-agent-os/blob/develop/docs/engineering/PLANNING_RUNTIME.md'
];
const ingress: Source = [
  'Fight shared HTTPS',
  'https://github.com/johnnickell/fight-agent-os/blob/develop/docs/engineering/LOCAL_INGRESS.md'
];
const roots: Source = [
  'Fight approved roots',
  'https://github.com/johnnickell/fight-agent-os/blob/develop/docs/engineering/APPROVED_ROOTS.md'
];
const git: Source = [
  'Git installation',
  'https://git-scm.com/book/en/v2/Getting-Started-Installing-Git'
];
const github: Source = ['GitHub CLI installation', 'https://github.com/cli/cli#installation'];
const docker: Source = ['Docker Engine', 'https://docs.docker.com/engine/install/'];
const compose: Source = ['Docker Compose', 'https://docs.docker.com/compose/install/'];

export const guideRevision = '1';
export const guideSource = 'client/src/features/installation/guide.ts';
export const guideSourceUrl =
  'https://github.com/johnnickell/fight-agent-os/blob/develop/client/src/features/installation/guide.ts';
export const profiles = {
  arch: {
    label: 'Omarchy / Arch Linux (pacman)',
    support: 'Pending qualification — first Linux reference path, not yet verified',
    action:
      'In your terminal, review the full upgrade and the listed packages. Follow the Arch Docker documentation to explicitly configure and start the local engine; access to the Docker socket carries host privilege.',
    command: 'sudo pacman -Syu git github-cli docker docker-compose mkcert',
    sources: [
      ['Omarchy documentation', 'https://learn.omacom.io/2/the-omarchy-manual'],
      ['Arch Linux Docker', 'https://wiki.archlinux.org/title/Docker'],
      ['Arch Linux pacman', 'https://wiki.archlinux.org/title/Pacman']
    ]
  },
  apt: {
    label: 'Debian / Ubuntu (apt-get)',
    support: 'Best effort — package and runtime steps are not verified',
    action:
      'Use these base packages only where your release offers them. Install Docker Engine and the Compose plugin using Docker’s instructions for your exact distribution and release; review the signing key, repository and service changes first.',
    command: 'sudo apt-get update\nsudo apt-get install git gh mkcert',
    sources: [
      ['Debian APT', 'https://www.debian.org/doc/manuals/debian-reference/ch02.en.html'],
      ['Docker on Debian', 'https://docs.docker.com/engine/install/debian/'],
      ['Docker on Ubuntu', 'https://docs.docker.com/engine/install/ubuntu/']
    ]
  },
  dnf: {
    label: 'Fedora (dnf)',
    support: 'Best effort — package and runtime steps are not verified',
    action:
      'Use these base packages on an applicable Fedora release; do not enable an undeclared repository if a package is missing. Follow Docker’s Fedora instructions separately for the Engine and Compose plugin, reviewing the signing key, repository and service changes first.',
    command: 'sudo dnf install git gh mkcert',
    sources: [
      ['Fedora DNF', 'https://docs.fedoraproject.org/en-US/quick-docs/dnf/'],
      ['Docker on Fedora', 'https://docs.docker.com/engine/install/fedora/']
    ]
  },
  mac: {
    label: 'macOS',
    support: 'Pending qualification — TASK-00076 must qualify the exact macOS release',
    action:
      'With Homebrew already installed, review the formulae and install only missing tools. Choose the Docker Desktop installer for your CPU and start it yourself; acknowledge any system changes in its own installer. Use the actual path to an already installed OpenSSL with x509 -checkhost and verify -verify_hostname for shared HTTPS.',
    command: 'brew install git gh mkcert openssl@3',
    sources: [
      ['Apple: Mac with Apple silicon', 'https://support.apple.com/en-us/116943'],
      ['Homebrew documentation', 'https://docs.brew.sh/Manpage'],
      ['Docker Desktop on Mac', 'https://docs.docker.com/desktop/setup/install/mac-install/']
    ]
  },
  other: {
    label: 'Other platform',
    support: 'Unsupported by this guide',
    action: 'Stop here. No package or runtime instruction is qualified for this selection.',
    command: undefined,
    sources: []
  }
} as const;

export type Platform = keyof typeof profiles;

export function guideTasks(platform: Platform): readonly Task[] {
  const profile = profiles[platform];
  const identify: Task = {
    title: 'Identify your host and support level',
    purpose:
      'Choose the instructions for your actual host. Running a check is not proof that the install works.',
    action:
      'Select your platform above. Compare its status with the host’s OS and CPU; no selection leads to an automatic install.',
    command: 'uname -sm',
    expected: 'Linux or Darwin on ARM64 or x86-64. Other hosts are outside this guide.',
    verify:
      'On Linux compare the distribution with /etc/os-release; on macOS use sw_vers. Do not reuse commands for a different package manager.',
    recovery:
      'If the host or CPU does not match, change the selection or stop. Do not override runtime checks.',
    sources: [
      ...profile.sources,
      [
        'Fight host prerequisites',
        'https://github.com/johnnickell/fight-agent-os/blob/develop/docs/engineering/RESOURCE_LIFECYCLE.md#host-php-bootstrap'
      ]
    ]
  };
  if (platform === 'other') return [identify];
  return [
    identify,
    {
      title: 'Check prerequisites before starting Fight',
      purpose: 'Find likely blockers without starting services or authenticating.',
      action:
        'From the selected checkout, run the diagnostic. Add --check-github only if you want a single direct, anonymous HTTPS HEAD request to github.com. You can manually copy the terminal report; it is not uploaded.',
      command: './bin/planning-preflight',
      expected:
        'A source revision, UTC observation time and pass, warning, failure, unsupported or not-checkable lines. A pass is not installation success.',
      verify:
        'Compare tool versions and command availability. The conventional local Docker socket check does not confirm the selected context. Port observations are not a reservation. No credential item, root mount, image, or persistence is verified.',
      recovery:
        'Resolve missing prerequisites with their owning tool. If outbound access is blocked, do not disable TLS checks or substitute an unreviewed mirror.',
      sources: [
        [
          'Fight preflight source',
          'https://github.com/johnnickell/fight-agent-os/blob/develop/bin/planning-preflight'
        ],
        git,
        github,
        docker,
        compose
      ]
    },
    {
      title: 'Install only the missing prerequisites',
      purpose: 'Prepare source-host tooling, Docker and Compose, and the local HTTPS tools.',
      action: profile.action,
      ...(profile.command ? { command: profile.command } : {}),
      expected:
        'The package manager changes the host only with your approval. Source-host authentication, Docker startup and certificate trust are separate decisions.',
      verify:
        'Rerun preflight and check git --version, gh availability, docker compose version, and the local Docker context. To authenticate GitHub CLI when needed, run gh auth login yourself and use its browser flow; do not share credentials or paste them into Fight. Check gh auth status privately without showing the token.',
      recovery:
        'Cancel unexpected package, trust or permission changes. Use the distribution’s package history and supported rollback to undo changes, not blind downgrades. Use gh auth logout to remove the local sign-in and GitHub’s account settings for remote revocation where necessary.',
      sources: [
        ...profile.sources,
        git,
        github,
        docker,
        compose,
        ['GitHub CLI authentication', 'https://cli.github.com/manual/gh_auth_login'],
        ['mkcert', 'https://github.com/FiloSottile/mkcert']
      ]
    },
    {
      title: 'Prepare the selected installation',
      purpose:
        'Build the repository-pinned service images and browser assets without admitting application traffic.',
      action:
        'From the main checkout only, create an owner-only .env from .env.example if absent and configure its independent keys privately before setup. In a registered worktree use its separate, disposable settings instead: select its exact path with --worktree on up, including for --build-only. Run each reviewed command yourself and stop on the first failure.',
      command:
        './bin/runtime setup\n./bin/up --build-only\n./bin/composer install --no-interaction --prefer-dist --no-progress\n./bin/client setup\n./bin/client build',
      expected:
        'Setup prepares ignored secret files and locked Pi tooling; image/dependency setup can download pinned inputs. Browser output is built for this installation only.',
      verify:
        'Run ./bin/runtime inspect in the intended checkout. Check that the selected project is correct and that no application gateway was started by these steps.',
      recovery:
        'On a partial secret set or dependency failure, stop and inspect privately. Do not overwrite or rotate secrets blindly. Pi tooling preparation does not configure a Harness, Runner, provider account or Agent.',
      sources: [
        runtime,
        ['Pi project documentation', 'https://pi.dev/'],
        [
          'Access token configuration',
          'https://github.com/johnnickell/fight-agent-os/blob/develop/docs/engineering/ACCESS_TOKENS.md'
        ]
      ]
    },
    {
      title: 'Prepare HTTPS, migrate, and start Planning',
      purpose: 'Expose only the selected application, with a current schema and verified HTTPS.',
      action:
        'Follow the linked HTTPS runbooks to choose your existing front door. Trust enrollment (mkcert -install), DNS/domain changes, the shared network and listeners, and leaf issuance are explicit operator actions. Reuse an existing trusted supplier; never restart it to add a task. For a first shared supplier, select independent or external mode, then explicitly prepare ingress, issue the leaf and start the supplier as documented. For local invitation activation, explicitly choose the private catcher and configure the exact browser, activation and reset origins before startup; the default provider does not send mail. Back up existing data before migrations or policy changes. Inspect the managed-policy preview before applying it; do not reconcile a policy you did not approve. These commands show main with shared ingress; for an unenrolled direct main install use the direct HTTPS runbook and ./bin/up, or for a worktree use the exact --worktree PATH for both leaf setup and startup.',
      command:
        './bin/https setup --ingress\n./bin/database start\n./bin/database status\n./bin/database migrate\n./bin/managed-policy preview --internal\n./bin/managed-policy apply --internal\n./bin/up --shared-ingress',
      expected:
        'Only the operator applies reviewed migrations and reconciles the managed permission catalog. Policy reconciliation changes managed definitions and Role membership, not User assignments. Startup prints the verified HTTPS URL only after readiness checks.',
      verify:
        'Check ./bin/database status, ./bin/ingress status for shared ingress, and open the printed URL with ordinary certificate verification. For a fresh database use the explicit Super Admin runbook, complete invitation activation privately and then open this guide from Dashboard.',
      recovery:
        'Stop the selected gateway before recovery if the schema or origin is wrong. Correct the exact TLS/DNS or migration prerequisite; do not skip certificate checks or assume a migration is reversible. Retire only owned routes/leaves after their references are removed. Do not remove shared trust while peers use it.',
      sources: [
        runtime,
        ingress,
        [
          'Fight direct HTTPS',
          'https://github.com/johnnickell/fight-agent-os/blob/develop/docs/engineering/LOCAL_HTTPS.md'
        ],
        [
          'Fight local DNS and domain setup',
          'https://github.com/johnnickell/fight-agent-os/blob/develop/docs/engineering/LOCAL_DOMAINS.md'
        ],
        [
          'First Super Admin',
          'https://github.com/johnnickell/fight-agent-os/blob/develop/docs/engineering/SUPER_ADMIN_BOOTSTRAP.md'
        ],
        [
          'Local invitation email',
          'https://github.com/johnnickell/fight-agent-os/blob/develop/docs/engineering/INVITATION_EMAIL.md'
        ],
        [
          'Fight managed authority',
          'https://github.com/johnnickell/fight-agent-os/blob/develop/docs/engineering/MANAGED_POLICY.md'
        ]
      ]
    },
    {
      title: 'Approve only the intended project root',
      purpose:
        'Give the selected installation access to the exact tree you plan to use, not your home directory.',
      action:
        'Choose a canonical directory on supported local storage whose parents untrusted users cannot modify. Replace the sample name, path and digest. Run the preview first and inspect it before applying. After approval, explicitly run the existing up command for your installation to apply the bind; read-only is the default.',
      command:
        './bin/runtime roots status\n./bin/runtime roots add example /absolute/canonical/project\n./bin/runtime roots add example /absolute/canonical/project --apply PREVIEW_DIGEST',
      expected:
        'Approval saves the desired settings. The app sees a root only after a verified runtime reconfiguration; this is not Project or Agent authority.',
      verify:
        'Run ./bin/runtime roots status and refresh the application observations. Resolve any stale mount or inaccessible path before handing it off.',
      recovery:
        'If exposure is wrong, stop this installation’s https_php service. Preview and explicitly apply removal, then recreate with the original ingress mode and inspect again. Removal does not delete source.',
      sources: [
        roots,
        ['Docker bind mounts', 'https://docs.docker.com/engine/storage/bind-mounts/']
      ]
    },
    {
      title: 'Back up before an update or data change',
      purpose:
        'Keep a matching database and object-store restore point, with separately protected secrets.',
      action:
        'Use the exact database dump and SeaweedFS archive commands in the Fight runbook. Choose a private backup directory outside disposable data. Stop the selected gateway, app writers and SeaweedFS first as documented; keep PostgreSQL available for the dump. Run the commands deliberately and store the matching secrets privately, never in a diagnostic or ticket.',
      command: './bin/runtime inspect\n./bin/runtime docker compose stop https https_php seaweedfs',
      expected:
        'The selected service is interrupted while writers are stopped. The coordinated backup contains database metadata and matching object bytes from one quiet interval.',
      verify:
        'Check archive integrity and digests, then exercise restoration into an approved empty target using matching images and credentials. List the dump and archive without sharing their contents.',
      recovery:
        'Do not update or discard older backups after an incomplete snapshot. Preserve the stopped data, resolve backup failures, or restart the unchanged installation using its existing mode and verify readiness.',
      sources: [
        runtime,
        ['PostgreSQL pg_dump', 'https://www.postgresql.org/docs/17/app-pgdump.html'],
        ['SeaweedFS project', 'https://github.com/seaweedfs/seaweedfs']
      ]
    },
    {
      title: 'Update or recover the same installation',
      purpose: 'Restore a verified working state without turning a diagnostic into a repair.',
      action:
        'Record pinned images, source revision and schema. Plan downtime, stop this installation’s gateway first and select a reviewed source revision. Repeat preparation against its pins. Review database status before explicitly migrating. If managed authority changed, inspect its preview and reconcile the approved policy explicitly. Restart with the same ingress mode. For failure recovery use the Fight runbook’s restore commands only on an approved empty target; never overwrite live volumes.',
      command: './bin/runtime docker compose stop https\n./bin/database status',
      expected:
        'Readiness is restored only after the chosen revision, schema, storage and HTTPS checks agree. Normal main stop retains storage; worktree down destroys its disposable database and storage.',
      verify:
        'Recheck the exact HTTPS URL, database status, known object size/digest with signed access, and approved roots. Review any partial observations below; anonymous S3 refusal is not a persistence check.',
      recovery:
        'Switching back an image or commit does not undo schema changes. Preserve data, compare migration history and restore from a verified compatible backup when needed. Do not prune Docker, restart shared ingress or delete data as a default repair.',
      sources: [
        runtime,
        ['PostgreSQL pg_restore', 'https://www.postgresql.org/docs/17/app-pgrestore.html'],
        ingress
      ]
    },
    {
      title: 'Hand off to Project registration',
      purpose: 'Move from installation setup to the separate, authorized Project workflow.',
      action:
        'When the installation and approved root are available, follow the Project registration runbook for an existing Project and designated checkout. This guide makes no registration request.',
      expected:
        'The authorized operator follows the separate registration contract. No Planning cutover or Harness/Runner setup follows automatically.',
      verify:
        'Confirm the approved root is available and the intended checkout is contained. Check the registered Project using the owning read operation after registration.',
      recovery:
        'If authority, host or checkout access is unavailable, stop. Use the documented conflict preview or ask the installation owner, rather than inferring identity or bypassing admission.',
      sources: [
        roots,
        [
          'Fight Project registration',
          'https://github.com/johnnickell/fight-agent-os/blob/develop/docs/engineering/REPOSITORY_REGISTRATION.md'
        ]
      ]
    }
  ];
}
