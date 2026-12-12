# Pi Build publication and recovery

This view shows the existing implementation at `f56f94da489ae22d8f1e5ca5232a31401522ad85`, including
[TASK-00719](../../../../planning/tasks/00719-TASK.md)'s same-session revision. See the
[operator procedure](../../SUBAGENTS.md#outcomes-reports-and-recovery).

![Build checks local Git and the open pull request at Land, resume and child admission. Conflicts hold; a revised assessor starts only after prior report bytes have been retained.](publication-flow.png)

In the repository checkout, the [editable Python source](publication-flow.py) is beside this file. The Pi
package ships this trace and the PNG, not the Python renderer source. Dotted arrows show runtime calls or
requested evidence, not static dependencies. SDK means Pi's software development kit; `gh` is the GitHub CLI.

| Step | Source at the revision above | Behavior |
|---|---|---|
| 1. First Land | [`stages.mjs`](../../src/build/stages.mjs) (`prepareStage`, `runStage`); [`publication.mjs`](../../src/build/publication.mjs) (`initialPublication`, `capturePublication`) | Build checks the target-policy base and any known open pull request (PR). At settled Land, it matches the local output to the exact open PR head and checks ancestry. If cleanup retired the worktree and local branch, the matching local `origin` tracking ref proves the output. |
| 2. Same-session request or TASK-only resume | [`workflow-extension.ts`](../../src/workflow-extension.ts); [`repair-owner.mjs`](../../src/build/repair-owner.mjs) (`resolveBuild`); [`publication.mjs`](../../src/build/publication.mjs) (`recoverPublication`) | Build matches the original Pi history, receipt and any prepared start. The owner requests a revision in the same terminal; TASK-only resume can reopen it without starting a worker. If the checkout is gone, matching recorded evidence is report-only. Legacy recovery needs the retained checkout and checks the published descendant's final administrative changes, including Board placement and empty-section placeholders. |
| 3–4. Revised child | [`repair-owner.mjs`](../../src/build/repair-owner.mjs) (`checkPublicationStage`); [`stages.mjs`](../../src/build/stages.mjs) (`beforeSessionStart`) | Build rechecks the prepared ledger, original checkout and exact PR at preflight and admission. The first native revision Engineer requires an operator request and a clean checkout. Conflict stops admission. |
| 5. Prior report | [`stages.mjs`](../../src/build/stages.mjs) (`priorReportBytes`, `preserveReport`) | Build writes a verified byte copy in the private attempt before a fresh Review or QA worker can replace the canonical report. The copy is not a verdict for the revision. |

To read pinned source, run `git show f56f94da489ae22d8f1e5ca5232a31401522ad85:harness/pi/src/workflow-extension.ts`,
substituting the relevant repository path. This trace omits model selection, repair allowance changes, role initialization, Land's separate authorized
writes and hosted checks. It does not establish independent acceptance, GitHub credential availability or live
publication. The TASK's controlled Pi fixtures exercise the read and admission paths without a hosted write.

To render from the repository root, reuse the image from `./bin/diagrams setup` and mount this directory in
its renderer. The command replaces the PNG next to the Python source.

```sh
FIGHT_AGENT_OS_USER="$(id -u):$(id -g)" ./bin/runtime docker compose --profile diagrams run \
  --rm --no-deps --pull never -T \
  --volume "$PWD/harness/pi/docs/pi-build-publication:/harness-publication" \
  diagrams /harness-publication/publication-flow.py
```
