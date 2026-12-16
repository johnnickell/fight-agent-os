# Build recovery after an approved TASK scope commit

Pi can continue the same Build after a scope-only TASK commit. If the branch, HEAD or pending edits change
at the adopted-scope binding check, Pi holds the stage. A proven non-start can retry without another repair
debit once Pi verifies the original branch, HEAD and clean checkout. First Land keeps both scope checks across
retries, even when successive refusals have different causes. If Pi cannot prove Land never started, reconcile
publication and cleanup separately.

![Scope adoption, SDK binding check and same-count retry in the original Pi Build](build-scope-recovery.png)

**Existing implementation source: `da5d58ae295ea538b27e45fdbf97bcd62b270ea2` (TASK-00767).**
[Editable Python](build-scope-recovery.py). The diagram and this trace follow the source commit; the traced
implementation is unchanged by the diagram commit. Dotted arrows show runtime steps, not automatic decisions.

| Step | Source at that revision | Boundary |
|---|---|---|
| 1–2. Verify and adopt | [`workflow-extension.ts`](../../src/workflow-extension.ts), Build continuation; [`repair-owner.mjs`](../../src/build/repair-owner.mjs), `resolveBuild`, `verifyScope`, `adoptScope` | Find the original run. Match the recorded decision to the exact TASK body edit on the clean direct child. Require the same branch and the original lock. Write one adoption to Pi history; mismatches or unresolved execution hold the affected work. |
| 3. Choose and preflight | [Build skill](../../../../.pi/skills/build/SKILL.md), [`stages.mjs`](../../src/build/stages.mjs), `prepareStage`; [`history.mjs`](../../src/build/history.mjs), `stageHistory` | Use fresh independent Review if implementation is complete, or Engineer for remaining implementation. Check the adopted scope and repair account. The coordinator chooses; history does not schedule. |
| 4–5. Dispatch and bind or refuse | [`build-stages-extension.ts`](../../src/build-stages-extension.ts), `installBuildStages`; `stages.mjs`, `runStage` and `beforeSessionStart`; `repair-owner.mjs`, `checkScopeStage` | Dispatch identity is recorded before spawning. After checking the parent and publication, the hook repeats the candidate and scope checks before binding. When the adopted-scope verifier applies, a branch or HEAD mismatch uses the scope refusal path. Other candidate mismatches keep their usual handling. A settled refusal can prove non-start; uncertain execution cannot. |
| 6. Resume the refusal | `history.mjs`, `admissionRefusal` and `stageHistory`; `stages.mjs`, `checkAdmissionRecovery` and `prepareStage`; `repair-owner.mjs`, `checkScopeStage` and `checkPublicationStage`; `workflow-extension.ts`, `continuation` | Verify the failed prerequisite. For first Land, compare every prior Land outcome to Pi history and its attempt file. Require matching dispatch evidence or a proven preflight non-start. Keep the scope checks at preflight and binding even if the reason changes. Use a fresh attempt for the same candidate and role with the same repair flag, usage and limit. Reconcile bound or uncertain Land through the separate publication checks. |

Retrieve the cited implementation with `git show da5d58ae295ea538b27e45fdbf97bcd62b270ea2:PATH`.
This view omits report-retention details, provider transport and separate Land publication recovery. It traces
source, not a verdict, publication, or a production observation. See the [current runbook](../../SUBAGENTS.md#outcomes-reports-and-recovery)
for operator and coordinator guidance and the [historical view](../../../../docs/engineering/native-workflow/build-recovery.md) for the earlier owner lookup flow.

The [owning renderer](../../../../docs/engineering/DIAGRAMS.md#render-locally) mounts only repository `docs/`.
Stage a copy of the Python source there for rendering and bring just the inspected PNG back here.
