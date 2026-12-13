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

Agent OS can read the sibling layout: `<main-parent>/.worktrees/<main-basename>/source/<slug>` and its
`runtime/<compose-project>` sibling. New allocations still use `<main>/.runs/worktrees/<slug>`. The runtime
keeps the exact path-derived Compose identity and uses any existing `var/worktrees/<project>` configuration
and `.runs/compose/<project>` cache in place. A sibling checkout without legacy state uses the sibling runtime
for both output and Compose cache. Preparation pins the checkout, project and runtime in `locator.json`;
`bin/runtime inspect --worktree /absolute/checkout` reports the selected runtime. A surviving locator can
resume teardown after source removal. Competing state or an aliased path is a hold, not a migration request.

Shared workflows use a sibling layout only where the target documents support. Targets without support keep
their previous allocation and teardown procedures; do not apply Agent OS commands or assume its layout for
another target. To roll back a future allocation switch, restore the prior allocation default but retain both
readers until the existing source/runtime pairs retire normally. Do not move a checkout, recalculate its
identity from a new path, or rewrite historical locators or receipts.

Use `bin/down --worktree /absolute/registered/checkout` before qualifying source removal. Follow the target's
[resource retirement procedure](RESOURCE_LIFECYCLE.md#retire-runtime-then-finish-the-task), including exact
binding retirement for enrolled worktrees before source removal. Run the target's `bin/runtime finish` from
its canonical safe checkout only after those checks, delivery verification and durable outcomes.
Its guarded Worktrunk remover rechecks exact native hooks and source ownership. If the canonical target has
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
