# Pi Build publication and recovery

This view shows what Build verifies before it resumes a published task or starts a revised worker. It describes
existing implementation at `8d1fbfe887dc109ec406046e2cadaa8ac823110d`. See the
[operator procedure](../../SUBAGENTS.md#outcomes-reports-and-recovery).

![Build checks local Git and the open pull request at Land, resume and child admission. Conflicts hold; a revised assessor starts only after prior report bytes have been retained.](publication-flow.png)

In the repository checkout, the [editable Python source](publication-flow.py) is beside this file. The Pi
package ships this trace and the PNG, not the Python renderer source. Dotted arrows show runtime calls or
requested evidence, not static dependencies. SDK means Pi's software development kit; `gh` is the GitHub CLI.

| Step | Source at the revision above | Verified source behavior |
|---|---|---|
| 1. First Land | [`stages.mjs`](../../src/build/stages.mjs) (`prepareStage`, `runStage`); [`publication.mjs`](../../src/build/publication.mjs) (`initialPublication`, `capturePublication`) | Build checks the target-policy base and any known open pull request (PR). At settled Land, it matches the local output to the exact open PR head and checks ancestry. If cleanup retired the worktree and local branch, the matching local `origin` tracking ref proves the output. |
| 2. TASK-only resume | [`repair-owner.mjs`](../../src/build/repair-owner.mjs) (`resolveBuild`, `reconcilePreparedStart`, `publicationCheckpoint`); [`publication.mjs`](../../src/build/publication.mjs) (`recoverPublication`, `legacyCloseout`) | Build compares the original Pi history, receipt and any prepared start. When checkout and branch are gone, the settled outcome, local commit ancestry and exact open PR support reporting only, even if the tracking ref is gone. A legacy run without a recorded publication needs its retained checkout; Git must prove any changed head is a direct administrative child, including correct Board placement and empty-section placeholders. |
| 3–4. Revised child | [`repair-owner.mjs`](../../src/build/repair-owner.mjs) (`checkPublicationStage`); [`stages.mjs`](../../src/build/stages.mjs) (`beforeSessionStart`) | Build binds the original worktree and branch, and rechecks the prepared ledger and PR at both preflight and admission. A removed checkout is report-only. Conflict stops admission. |
| 5. Prior report | [`stages.mjs`](../../src/build/stages.mjs) (`priorReportBytes`, `preserveReport`) | Build writes a verified byte copy in the private attempt before a fresh Review or QA worker can replace the canonical report. The copy is not a verdict for the revision. |

To retrieve a cited file at the represented revision, run `git show 8d1fbfe887dc109ec406046e2cadaa8ac823110d:harness/pi/src/build/stages.mjs`, substituting its repository path.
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
