# Selective Pi resume repair

![Selective Pi resume repair: native allowance check, authorized reads, revalidation, and held result or evidence](resume-flow.png)

**Existing implementation**, source commit `b4bb2a6a166b4af7916820b8c560332218fd66fb`. Dotted arrows show runtime steps and outcomes. [Editable diagram](resume-flow.py) · [Operation and limits](../COMPACTION.md#selective-source-repair).

| Step | Source | What the source shows |
| --- | --- | --- |
| 1 | [`workflow-extension.ts`](../src/workflow-extension.ts), `installResumeRepair` | The workflow supplies the live checkout selection; Pi supplies resume and compaction events. |
| 2 | [`resume-repair.ts`](../src/workflow/resume-repair.ts), `repairHistory` and `append` | Fight checks the original session and confirms its native spent entry before allowing reads. |
| 3 | `resume-repair.ts`, `fight_resume_repair` and `ctx.executeTool` | Pi admits the exact `read` or literal `grep`; Fight stops on denial, an incomplete excerpt, cancellation or deadline. |
| 4 | `resume-repair.ts`, `locate` and the final source checks | Fight checks each original path again before returning evidence. A resumed caller still owns current-fact, authority and pending-operation checks. |

The source trace covers the repair tool only. It omits operator retry and linked continuation after material policy drift. It does not show a Git snapshot, forcible cancellation of Pi's in-flight hook, or a guarantee of semantic recall. Retrieve the represented code with `git show b4bb2a6a166b4af7916820b8c560332218fd66fb:harness/pi/src/workflow/resume-repair.ts`.

To update the image, copy `resume-flow.py` to a temporary directory under `docs/` (the renderer's mount).
Run `./bin/diagrams render docs/<temporary-directory>/resume-flow.py` from the repository root, inspect the
output, copy `resume-flow.png` back beside its source, and remove the temporary directory.
