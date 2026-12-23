# Pi Build publication and recovery

Build resume and stage admission use one read-only publication decision. Resume presents what remains;
admission checks whether a specific worker may act. Neither can treat an earlier observation as permission
for a later write. See [Build recovery](../../SUBAGENTS.md#outcomes-reports-and-recovery).

![Build resume and stage admission share a publication decision; Land and the installed project command own writes](publication-flow.png)

**Existing implementation:** `f3dfc275d173553780a6d48cd7d5c86aba57eda0`. Open the matching
[editable Python source](publication-flow.py) in the repository revision that supplied this image. The
[previous detailed view](https://github.com/johnnickell/fight-agent-os/tree/d221b5c25f3ec039244d82cd18fc11f1c8f91d02/harness/pi/docs/pi-build-publication)
remains in Git history. Dotted arrows show calls or results at runtime, not static dependencies.
SDK means Pi's software development kit; PR means pull request. If reading from an installed package,
use the governing source checkout for the Python file and the links outside `harness/pi`.

| Step | Source at the runtime revision | What crosses the boundary |
|---|---|---|
| 1a. Resume | [`workflow-extension.ts`](../../src/workflow-extension.ts) (`locateBuild`); [`repair-owner.mjs`](../../src/build/repair-owner.mjs) (`resolveBuild`) | Bare or explicit resume looks up the original session and run before asking for a publication decision. This lookup does not bind a worker. |
| 1b. Stage preflight | [`stages.mjs`](../../src/build/stages.mjs) (`prepareStage`); [`repair-owner.mjs`](../../src/build/repair-owner.mjs) (`checkPublicationStage`) | The stage adapter uses the requested assignment and saved run facts rather than performing session discovery. It calls the same publication decision as resume. |
| 2. Shared read | [`repair-owner.mjs`](../../src/build/repair-owner.mjs) (`publicationDecision`, `publicationCheckpoint`); [`publication.mjs`](../../src/build/publication.mjs) (`observeCloseout`, `verifyRestoredPublication`, `observeMerged`) | The decision combines saved receipts with current PR and origin ref evidence. It distinguishes ordinary ready delivery, a draft or interrupted closeout, and reopened or restored delivery. Retained Land recovery uses the verified merged or closed row from the all-state list instead of reading that PR again. After unchanged Work, both restored Build recovery and retained Simplify re-entry start with the branch listing. A match verifies the exact open PR with its origin ref. Only an empty listing allows an exact merge check. That empty result already rules out a competing open delivery for this decision. A conflicting or missing result is not permission to publish. |
| 3a. Present what remains | [`repair-owner.mjs`](../../src/build/repair-owner.mjs) (`resolveBuild`, `retirementComplete`); [`workflow-extension.ts`](../../src/workflow-extension.ts) (interactive Build recovery) | Report a hold, offer the original continuation, or route only remaining eligible retirement. Verified readiness does not prove retirement. A verified completed repeat selects no checkout and starts no stage. |
| 3b. Check an assignment | [`repair-owner.mjs`](../../src/build/repair-owner.mjs) (`checkPublicationStage`) | Match the role, original run, checkout and clean candidate as required for that path. If hosted evidence is missing, only supported, independently authorized local evidence can continue. A local closeout binding grants no Land authority. A verified completed publication cannot be replayed. |
| 4. Recheck at startup | [`stages.mjs`](../../src/build/stages.mjs) (`beforeSessionStart`); [`repair-owner.mjs`](../../src/build/repair-owner.mjs) (publication binding `check`) | Before binding the worker, obtain a new decision, compare it with preflight and check the candidate again. Changed evidence holds admission. |
| Eligible publication and retirement | [Land skill](../../../../.pi/skills/land/SKILL.md#continue-a-retained-closeout); [`workflow-extension.ts`](../../src/workflow-extension.ts) (`fight_project`); [`project-command.mjs`](../../src/workflow/project-command.mjs) (`retireDelivery`, `runProject`); [installed command runbook](../../../../docs/engineering/PROJECT_ENVIRONMENTS.md#use-from-pi) | Land rechecks mutable evidence before any missing authorized write and reuses the verified draft when applicable. An adopted Build delegates eligible retirement to its bound `fight-project down`. Pi checks the matching outcome; missing source alone is not clean retirement. A protected checkout can stay while eligible runtime cleanup finishes. |

Retrieve matching source with `git show f3dfc275d173553780a6d48cd7d5c86aba57eda0:harness/pi/src/build/repair-owner.mjs`,
substituting the file path as needed. The view describes the decision-to-admission boundary, not every publication
transition. It omits individual acceptance, report retention, repair accounting, hosted checks and resource guards.
It is a source trace, not proof of live PR state, independent acceptance or successful retirement.

## Simplify a completed change

![Simplify checks authority before choosing read-only resolution, the original Build or a linked follow-up](simplify-flow.png)

This historical view shows the original Simplify implementation at `a115b50f81566bd57407ab4cf1e4844294b412b8`.
[Editable Python source at that commit](https://github.com/johnnickell/fight-agent-os/blob/a115b50f81566bd57407ab4cf1e4844294b412b8/harness/pi/docs/pi-build-publication/simplify-flow.py).
Use the current publication trace above for the shared resume and stage checks.

| Path | Source and result |
|---|---|
| Read-only or unresolved permission | [`workflow-extension.ts`](../../src/workflow-extension.ts) (`locateBuild`, `resumeRecovered`) verifies the target and native Build evidence. [`simplify.mjs`](../../src/build/simplify.mjs) (`simplifyLimits`) checks decision rows, not stage summaries. Review-only stays read-only. Checkout and publication limits apply to their respective effects. |
| Original request in prose | `fight_continue_simplify` uses the active interactive request, not a tool-provided permission or citation. Pi rechecks the exact subject and limits before continuing local work, same-PR recovery or a linked follow-up. |
| Separate linked Build after merge | [`workflow-extension.ts`](../../src/workflow-extension.ts) hands the verified merge to the coordinator, not directly to a worker. The [Build skill](https://github.com/johnnickell/fight-agent-os/blob/a115b50f81566bd57407ab4cf1e4844294b412b8/.pi/skills/build/SKILL.md#simplify-a-completed-change) calls for a separate linked TASK and Build only for surviving cleanup. |
| Verified no-op | [`simplify.mjs`](../../src/build/simplify.mjs) (`activeSimplify`) identifies the settlement; [`repair-owner.mjs`](../../src/build/repair-owner.mjs) (`resolveBuild`) checks the checkout and publication evidence. Eligible retirement can remain, but a no-op does not call for assessment or publication. Closed-unmerged or unverified publication holds follow-up. |
| Changed candidate | [`stages.mjs`](../../src/build/stages.mjs) checks scope and authority at preflight and admission. Review stays fresh and independent, QA applies as usual, and Land uses the existing delivery path only when permitted. |

The historical view omits target ambiguity, dirty checkouts, repair accounting, retirement guards and hosted checks.
The arrows describe the source and instructions, not hosting evidence or acceptance.

## Render the publication view

From the selected registered checkout, follow the [diagram guide](../../../../docs/engineering/DIAGRAMS.md#render-locally)
for `./bin/runtime setup`, `./bin/diagrams setup` (if the image is missing), and `./bin/diagrams versions`.
This one-shot render replaces the PNG without starting app services or using shared ingress:

```sh
FIGHT_AGENT_OS_USER="$(id -u):$(id -g)" ./bin/runtime docker compose --profile diagrams run \
  --rm --no-deps --pull never -T \
  --volume "$PWD/harness/pi/docs/pi-build-publication:/harness-publication" \
  diagrams /harness-publication/publication-flow.py
```

To render the historical Simplify view, use `diagrams /harness-publication/simplify-flow.py` as the final arguments instead.
