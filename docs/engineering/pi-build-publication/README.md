# Pi Build publication and recovery

This view shows what Build verifies before it resumes a published task or starts a revised worker. It describes
existing implementation at `385bf2c95bf2a33bb8dcad28550280037b43efd1`. See the
[operator procedure](../../../harness/pi/SUBAGENTS.md#outcomes-reports-and-recovery).

![Build checks local Git and the open pull request at Land, resume and child admission. Conflicts hold; a revised assessor starts only after prior report bytes have been retained.](publication-flow.png)

[Editable Python source](publication-flow.py). Dotted arrows show runtime calls or requested evidence, not
static dependencies. SDK means Pi's software development kit; `gh` is the GitHub CLI.

| Step | Source at the revision above | Verified source behavior |
|---|---|---|
| 1. First Land | [`stages.mjs`](../../../harness/pi/src/build/stages.mjs) (`prepareStage`, `runStage`); [`publication.mjs`](../../../harness/pi/src/build/publication.mjs) (`initialPublication`, `capturePublication`) | Build checks the target-policy base and any known open pull request (PR). At settled Land, it matches the local output to the exact open PR head before recording publication. |
| 2. TASK-only resume | [`repair-owner.mjs`](../../../harness/pi/src/build/repair-owner.mjs) (`resolveBuild`, `publicationCheckpoint`); [`publication.mjs`](../../../harness/pi/src/build/publication.mjs) (`recoverPublication`, `legacyCloseout`) | Build compares the original Pi history and receipt. Without a recorded publication, Git and the committed TASK must prove the supported direct administrative child. |
| 3–4. Revised child | [`repair-owner.mjs`](../../../harness/pi/src/build/repair-owner.mjs) (`checkPublicationStage`); [`stages.mjs`](../../../harness/pi/src/build/stages.mjs) (`beforeSessionStart`) | Build binds the original worktree and branch, and rechecks the PR at both preflight and admission. A removed checkout is report-only. Conflict stops admission. |
| 5. Prior report | [`stages.mjs`](../../../harness/pi/src/build/stages.mjs) (`priorReportBytes`, `preserveReport`) | Build writes a verified byte copy in the private attempt before a fresh Review or QA worker can replace the canonical report. The copy is not a verdict for the revision. |

To retrieve a cited file at the represented revision, run `git show 385bf2c95bf2a33bb8dcad28550280037b43efd1:harness/pi/src/build/stages.mjs`, substituting its linked path.
This source trace omits model selection, repair accounting, role initialization, Land's separate authorized
writes and hosted checks. It does not establish independent acceptance, GitHub credential availability or live
publication. The TASK's controlled Pi fixtures exercise the read and admission paths without a hosted write.
