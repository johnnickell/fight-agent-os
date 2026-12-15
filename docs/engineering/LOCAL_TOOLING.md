# Local tooling across projects

Each repository owns its Docker wrappers, gate and resource configuration. When shared Work, Review, QA or
Land operates on another project, resolve its local instructions and commands first. Do not import Agent OS
services, ingress, schema preparation or an application receipt into a library or starter.

For this repository use [resource lifecycle](RESOURCE_LIFECYCLE.md), [build](BUILD.md) and
[gate evidence reuse](EXECUTION.md#gate-evidence-reuse). The adopted Common, AccessControl, Slim, Symfony,
Laravel, Yii and CodeIgniter implementations expose the same explicit main/worktree command boundary through
their local `docs/engineering/LOCAL_TOOLING.md`; their actual service sets and gates remain project-owned.

## Worktree layout support

Resolve the target's canonical main checkout through Git common-directory and registration metadata, even from
inside a linked worktree. Use an existing checkout's exact registered path and the owning target's runtime
commands. Keep the run ledger, reports and handoffs under the target's canonical `.runs/`. An explicit
checkout selection does not make that checkout disposable.

The target opts in to new sibling allocations with a regular `.config/fight-worktree-layout` containing
`sibling-v1` on its own line. Agent OS opts in. Allocate source at
`<main-parent>/.worktrees/<main-basename>/source/<slug>`; the target places its settings, locator, output and
Compose cache under the adjacent `runtime/<compose-project>`. Do not mount their shared parent or link
through main. Keep shared ingress and its certificates under the existing supplier owner.

Native Agent OS Build and Work use this declaration when they need a new isolated checkout. If you are
allocating manually, first verify the canonical `main`, the vacant unaliased `checkout` calculated from that
layout, and the approved `branch`, then use:

```sh
wt -C "$main" switch --create "$branch" --base develop --path "$checkout" --no-cd
```

Run with the explicit path rather than overriding Worktrunk's global template or moving a registration.
Qualify effective startup hooks and check the returned registration, branch and head. Do not clobber an
occupied path. Explicit user selections and existing run bindings take precedence. Sync recreating a removed
checkout uses the current allocation rule for that new native registration, on the same verified PR branch;
a retry uses the recorded recreation path. Human QA selects an existing checkout first and uses the layout
advertised by its operator checkout only for a fresh allocation.

Preparation pins the exact path-derived Compose identity and runtime in `locator.json`. Inspect it with
`bin/runtime inspect --worktree /absolute/checkout`; a surviving locator can resume teardown after source
removal. Legacy registrations keep their `var/worktrees/<project>` configuration and `.runs/compose/<project>`
cache. Competing state or an alias is a hold, not a migration request. To roll back new allocations, remove
the declaration but retain both readers and leave existing paths and locators alone. Targets without the
declaration keep their own previous allocation and teardown procedures. Do not adopt Agent OS commands for them.

Use `bin/down --worktree /absolute/registered/checkout` before qualifying source removal. Follow the target's
[resource retirement procedure](RESOURCE_LIFECYCLE.md#retire-runtime-then-finish-the-task). After delivery
verification and durable outcomes, run guarded `bin/runtime finish` from the canonical safe checkout. Use
plain `finish` only for worktrees known not to be enrolled. For enrolled worktrees, run finish inside
`with-retirement` using the saved proof: use `registered` for source removal or `removed` to resume
saved-state cleanup. If proof is unavailable, stale or foreign, keep the affected source and registration
or saved state; independently eligible Docker and ingress cleanup may continue.

### Resume interrupted Agent OS cleanup

Keep the original absolute checkout path, Compose project, published OID and PR, and the surviving outcome
record in the existing handoff. Keep the runtime's `locator.json`, `down.json` and any `finish.json` in their
original location until cleanup is verified. Record the last command and which effects are still unknown.

From the canonical safe checkout, inspect the original path and project with
`./bin/runtime inspect --worktree "$checkout"`; check Git registration, the local ref, and the saved state too.
If the path and project still match, resume with `./bin/down --worktree "$checkout"`, then repeat the
[original guarded finish command](RESOURCE_LIFECYCLE.md#retire-runtime-then-finish-the-task) with the same
outcome, OID and PR. Use the original supplier's retirement proof for enrolled worktrees. Human QA resumes
with its original exact checkout using [its own down command](HUMAN_QA.md). For cancellation, run scoped
down and retain unpublished or unclear source unless it qualifies under the existing source guards.

A missing path, a matching Docker name or an exit code is not enough. If the source is already gone, a
validated saved locator is required to remove surviving Docker resources. Without it, only verified native
absence can close out; retain any unproven resources. A changed locator or runtime directory holds remaining
cleanup. Report which identity changed and use the original saved state; do not accept replacement state based
on its name. A stopped peer with a missing bind does not block cleanup if resolved path components prove
it is outside the protected roots. A running peer with a missing bind holds deletion unless the engine or
host can independently establish its live mount root. In that case, still retire eligible scoped Docker
resources and report the retained paths and what would clear the hold. Verify stopped containers, volumes,
networks, task image tags and builder resources, as well as source, Git registration and saved state. Do not
stop a peer to clear a hold, recreate source, redirect by branch, prune, or fall back to direct Git removal.

The guarded Worktrunk remover rechecks exact native hooks and source ownership. If the canonical target has
not yet adopted `bin/down`, keep the application source hold; a provider's remover is not permission to bypass it or copy
an unreviewed command into an active main checkout. Explicitly owned generated Git fixtures with no runtime
may use the shared remover's narrow [runtime-free fixture mode](RESOURCE_LIFECYCLE.md#runtime-free-qualification-fixtures),
which qualifies native absence and preserves source/hook guards rather than inventing a down command.
Independent Docker effects may still be retired through their existing owning command. Never redirect removal
to a provider or another project.

A normal target `bin/build` validates planning freshly and reuses only its own qualifying application receipt.
Use `--force` for deliberate fresh application execution. Shared Docker layers and local gate evidence are
separate caches: down retains shared layers, while removing/recreating the runtime does not invalidate application
receipt reuse. Report fresh planning, reused original application evidence and independent acceptance
separately. Review/QA requirements and publication authority remain unchanged.

For recreating a published application TASK after its original cleanup, see [human QA operations](HUMAN_QA.md).
The candidate `bin/qa up/list/down` layer uses these same supplier paths. Work's bounded macOS/Herd browser
qualification is recorded in TASK-00556; independent acceptance remains pending. Explicit end-of-session QA down does not alter Land's original cleanup timing.

This rollout uses isolated feature worktrees and existing engineering instructions without new TASK documents.
It covers Common, Agent OS, AccessControl and the five starter projects. `epic-legacy` is excluded by the
user's current scope. Implementation and direct qualification do not establish independent Review/QA acceptance.
