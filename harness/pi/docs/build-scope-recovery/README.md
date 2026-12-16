# Build recovery after an approved TASK scope commit

Pi can continue the same Build after a scope-only TASK commit. If the checkout changes between preflight
and the SDK binding check, Pi holds the stage. A confirmed non-start, including first Land, can retry on the
original candidate without another repair debit once Pi verifies the clean checkout and adopted scope again.

![Scope adoption, SDK binding check and same-count retry in the original Pi Build](build-scope-recovery.png)

**Existing implementation source: `b98919d51528a83ddcbea3efc63cc228c94bf450` (TASK-00767).**
[Editable Python](build-scope-recovery.py). The diagram and this trace follow the source commit; the traced
implementation is unchanged by the diagram commit. Dotted arrows show runtime steps, not automatic decisions.

| Step | Source at that revision | Boundary |
|---|---|---|
| 1–2. Verify and adopt | [`workflow-extension.ts`](../../src/workflow-extension.ts), Build continuation; [`repair-owner.mjs`](../../src/build/repair-owner.mjs), `resolveBuild`, `verifyScope`, `adoptScope` | Find the original run. Match the recorded decision to the exact TASK body edit on the clean direct child. Require the same branch and the original lock. Write one adoption to Pi history; mismatches or unresolved execution hold the affected work. |
| 3. Choose and preflight | [Build skill](../../../../.pi/skills/build/SKILL.md), [`stages.mjs`](../../src/build/stages.mjs), `prepareStage`; [`history.mjs`](../../src/build/history.mjs), `stageHistory` | Use fresh independent Review if implementation is complete, or Engineer for remaining implementation. Check the adopted scope and repair account. The coordinator chooses; history does not schedule. |
| 4–5. Dispatch and bind or refuse | [`build-stages-extension.ts`](../../src/build-stages-extension.ts), `installBuildStages`; `stages.mjs`, `runStage` and `beforeSessionStart`; `repair-owner.mjs`, `checkScopeStage` | Dispatch identity is recorded before spawning. The hook repeats the candidate and scope checks before worker binding. A settled SDK error for the scope recheck can prove non-start; uncertain execution cannot. |
| 6. Resume the refusal | `history.mjs`, `refusedStage` and `stageHistory`; `stages.mjs`, `checkAdmissionRecovery` and `prepareStage`; `workflow-extension.ts`, `continuation` | Compare the outcome to the dispatch and attempt file. Reverify the registered candidate and adopted scope. Admit only a fresh attempt for the same role and candidate, keeping the repair flag, usage and limit. First Land can recheck scope only when its recorded dispatches prove scope refusal before binding. A bound or uncertain Land must reconcile its effects through the separate publication checks. |

Retrieve the cited implementation with `git show b98919d51528a83ddcbea3efc63cc228c94bf450:PATH`.
This view omits report-retention details, provider transport and separate Land publication recovery. It traces
source, not a verdict, publication, or a production observation. See the [current runbook](../../SUBAGENTS.md#outcomes-reports-and-recovery)
for operator and coordinator guidance and the [historical view](../../../../docs/engineering/native-workflow/build-recovery.md) for the earlier owner lookup flow.

The [owning renderer](../../../../docs/engineering/DIAGRAMS.md#render-locally) mounts only repository `docs/`.
Stage a copy of the Python source there for rendering and bring just the inspected PNG back here.
