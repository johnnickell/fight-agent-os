# Pi Build publication and recovery

This view shows how Build continues an open PR or a reopened TASK after a merge. See the
[recovery procedure](../../SUBAGENTS.md#outcomes-reports-and-recovery).

![Build checks Git and the exact pull request before resuming the retained checkout, preparing a replacement, or holding.](publication-flow.png)

The PNG shows the retained-checkout and merged-PR paths. The table also covers restoration for an open PR
whose source was retired. The repository includes the [Python renderer](publication-flow.py).
Dotted arrows show runtime calls or requested evidence, not static dependencies. SDK is Pi's software development kit;
`gh` is the GitHub CLI.

| Step | Source in this revision | Behavior |
|---|---|---|
| 1. First Land | [`stages.mjs`](../../src/build/stages.mjs) (`prepareStage`, `runStage`); [`publication.mjs`](../../src/build/publication.mjs) (`initialPublication`, `capturePublication`) | Build checks the target base and any known open PR. At settlement it matches the local output to the exact open PR head and checks ancestry. If cleanup retired the worktree and local branch, the matching local origin-tracking ref proves the output. |
| 2a. Open PR | [`workflow-extension.ts`](../../src/workflow-extension.ts); [`repair-owner.mjs`](../../src/build/repair-owner.mjs) (`resolveBuild`, `publicationCheckpoint`); [`publication.mjs`](../../src/build/publication.mjs) (`recoverPublication`) | Build checks the original run, receipt and prepared start. For an older receipt it verifies the exact open PR head and commit ancestry rather than inferring what Land published from planning files. An ordinary revision request or `--revise` reopens the verified Build if needed and carries the request and its limits into that run. It checks for a competing writer, rechecks the PR and checkout, and starts from the verified clean head or matching pending edits confirmed for that revision. TASK-only open-PR status reports in the current session without switching sessions, claiming the Build or changing its history. Only revision takes the exact run’s write lock and rechecks current proof. A refusal before binding needs restored publication proof and a fresh attempt, not a replay. |
| 2b. Retired checkout, open PR | [`repair-owner.mjs`](../../src/build/repair-owner.mjs) (`prepareRestoration`); [`publication.mjs`](../../src/build/publication.mjs) (`verifyRestoredPublication`) | Status remains read-only. Under the original Build lock, Pi checks retirement, the settled Land receipt, exact open PR and matching `origin` ref. It saves the replacement path in the session, then restores the original branch at the published head. A repeated revision uses the same saved checkout. Dispatch and admission recheck the proof. The first stage is fresh Engineer, and the revised candidate needs fresh independent assessment before Land updates the same PR. |
| 2c. Merged PR | [`repair-owner.mjs`](../../src/build/repair-owner.mjs) (`resolveBuild`, `prepareReopening`, `checkPriorLand`); [`publication.mjs`](../../src/build/publication.mjs) (`observeMerged`, `reopenedTask`) | Build checks the original Land receipt and matches the prepared start to that exact Build run, not an earlier settled Sync for the TASK. It checks the exact merge and current runnable TASK. If Land recorded a base, it must match the merged PR’s base before Build saves replacement intent. With no saved publication, it verifies the administrative commits in order from Land's input, including separate status and PR-link commits. It holds on ambiguous history and does not use the merged head as a substitute for closeout. It also holds on a competing open PR or conflicting original branch locally or at live `origin`. A TASK still marked done stays closed. Under the lock Build saves the replacement to the same session before creating its worktree. The old `--checkout` records the retired path. A path specified for the replacement must match; separate operator limits still apply. |
| 3–4. Revised child | [`repair-owner.mjs`](../../src/build/repair-owner.mjs) (`checkPublicationStage`); [`stages.mjs`](../../src/build/stages.mjs) (`beforeSessionStart`) | Build rechecks proof at preflight and admission. The retained and restored open-PR paths stay on the exact open PR. The merged-PR replacement path rechecks the exact Build's prepared start, lock, receipt, merged PR, absence of a competing open PR, current upstream TASK and live base and branch refs. Work evidence and Land closeout on the replacement branch do not change upstream approval. Conflicts stop admission. Preparation and first Engineer admission check for untracked files, even if Git normally hides them. After a settled refusal before binding, recovery checks the complete dispatch identity, matching receipt and current proof for the same candidate. Refusals, settled Review or QA failures, and cancellations before dispatch can occur in the same retry sequence. Build checks each attempt’s receipt and repair history. After dispatch it requires a matching dispatch record. For an assessor failure, Build checks settlement and the session, model and prompt admission evidence. If the terminal labels differ but the retry is otherwise verified, Build warns and allows only the refused role to retry without a repair charge. A settled finalization error can omit SDK state and session details. A cancellation before dispatch must have no dispatch record. If settlement cannot be verified, check the named worker and its effects against the original run before retrying. No failed attempt stands in for acceptance. |
| 5. Prior report | [`stages.mjs`](../../src/build/stages.mjs) (`priorReportBytes`, `preserveReport`) | Build writes a verified byte copy in the private attempt before a fresh Review or QA owner can replace the report. The copy is not a verdict for the revision. |

To read matching source from history, use `git show <the revision containing this trace>:harness/pi/src/build/publication.mjs`,
substituting the relevant repository path. This trace omits role and repair-allowance setup, authorized writes in
Land and hosted checks. It does not establish independent acceptance or live publication.

From the repository root, use the image prepared by `./bin/diagrams setup`. This command replaces the PNG:

```sh
FIGHT_AGENT_OS_USER="$(id -u):$(id -g)" ./bin/runtime docker compose --profile diagrams run \
  --rm --no-deps --pull never -T \
  --volume "$PWD/harness/pi/docs/pi-build-publication:/harness-publication" \
  diagrams /harness-publication/publication-flow.py
```
