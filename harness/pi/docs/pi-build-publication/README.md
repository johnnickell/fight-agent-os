# Pi Build publication and recovery

This view shows what Build verifies before it resumes a published task or starts a revised worker. It describes
the recovery implementation at `c5d0a41bae7024bcead85e31a268ec5f0eb43a24`. See the
[operator procedure](../../SUBAGENTS.md#outcomes-reports-and-recovery).

![Build checks Git and the exact pull request. An exact open PR with no checkout is report-only. A verified merge and runnable TASK can prepare a replacement, unless the original branch has a competing PR or an unverified ref.](publication-flow.png)

In the repository checkout, the [editable Python source](publication-flow.py) is beside this file. The Pi
package ships this trace and the PNG, not the Python renderer source. Dotted arrows show runtime calls or
requested evidence, not static dependencies. SDK means Pi's software development kit; `gh` is the GitHub CLI.

| Step | Source at the revision above | Verified source behavior |
|---|---|---|
| 1. First Land | [`stages.mjs`](../../src/build/stages.mjs) (`prepareStage`, `runStage`); [`publication.mjs`](../../src/build/publication.mjs) (`initialPublication`, `capturePublication`) | Build checks the target-policy base and any known open pull request (PR). At settled Land, it matches the local output to the exact open PR head and checks ancestry. If cleanup retired the worktree and local branch, the matching local `origin` tracking ref proves the output. |
| 2. TASK-only resume | [`repair-owner.mjs`](../../src/build/repair-owner.mjs) (`resolveBuild`, `prepareReopening`); [`publication.mjs`](../../src/build/publication.mjs) (`recoverPublication`, `observeMerged`, `reopenedTask`) | Build matches Pi history, the settled receipt and any prepared start. A verified open PR with no checkout is report-only. A contradictory recorded subject holds before any merged-PR fallback. For a merged PR, Build checks for a competing open PR on the original branch and proves the original closeout and current runnable TASK revision from Git. It names a competing PR and stops before saving a replacement. It checks local Git and live `origin` for the original branch. It leaves either ref unchanged when absent or at the proved closeout or exact merged PR head. A different head, an unverified remote ref, or a local branch registered elsewhere holds. Under the lock it saves the replacement to the original session before adding the worktree. A TASK still marked done stays closed. |
| 3–4. Revised child | [`repair-owner.mjs`](../../src/build/repair-owner.mjs) (`checkPublicationStage`); [`stages.mjs`](../../src/build/stages.mjs) (`beforeSessionStart`) | At each stage preflight and SDK admission, Build checks the selected branch and candidate. For an open PR it rechecks the retained publication. For a replacement it rechecks the lock, original receipt, exact merged PR, absence of a competing open PR on the original branch, runnable TASK on `origin/develop`, and live origin refs for `develop`, the original branch and the replacement. Work evidence and authorized Land closeout on the replacement branch are separate from upstream approval. A stale ref, unverified or unmerged original remote work, closed or changed TASK, or other conflict stops admission. |
| 5. Prior report | [`stages.mjs`](../../src/build/stages.mjs) (`priorReportBytes`, `preserveReport`) | Build writes a verified byte copy in the private attempt before a fresh Review or QA worker can replace the canonical report. The copy is not a verdict for the revision. |

To retrieve a cited file at the represented revision, run `git show c5d0a41bae7024bcead85e31a268ec5f0eb43a24:harness/pi/src/build/stages.mjs`, substituting its repository path.
This source trace omits model selection, repair allowance changes, role initialization, Land's separate authorized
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
