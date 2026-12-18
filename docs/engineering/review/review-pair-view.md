# One TASK Review, two independent assessments

![Pi TASK Review dispatch, independent Standards and Spec workers, and combined report publication](review-pair-flow.png)

**Existing implementation:** [`faa7be82478f365dda9b1ef128058ff13d590a9c`](https://github.com/johnnickell/fight-agent-os/tree/faa7be82478f365dda9b1ef128058ff13d590a9c). See the [editable Python](review-pair-flow.py) and [Review standards](../REVIEW.md#two-named-passes).

The coordinator gives both fresh reviewers the same candidate without sharing either reviewer's conversation.
Each reviewer returns a separate assessment. Both results must be current and settled before the report is
published. An incomplete pair leaves the previous report alone.

| Image edge | Source trace | Meaning |
| --- | --- | --- |
| 1a and 1b | [`stages.mjs`](../../../harness/pi/src/build/stages.mjs): `runStage`, `runPreparedStage`, `runReviewPair` (`Promise.allSettled`), `runWorker`; [`authority.mjs`](../../../harness/pi/src/build/authority.mjs): worker binding | One logical Review admits separate, pass-bound SDK sessions concurrently. Recovery may start only one. |
| 2a and 2b | `stages.mjs`: `runReviewPair`; [`review-pair.mjs`](../../../harness/pi/src/build/review-pair.mjs): `assessment`, `publishReview` | Check the pass, subject, owner and digest before publishing the combined report atomically on behalf of the designated reviewer. SDK completion does not prove acceptance. |
| Incomplete | `stages.mjs`: `runReviewPair`, `prepareStage` | Keep the valid peer and earlier canonical report. Missing work does not publish a new verdict. |
| 3 | `stages.mjs`: `runPreparedStage`, `runReviewPair`; [`repair-owner.mjs`](../../../harness/pi/src/build/repair-owner.mjs): `resolveBuild` | Later Build or Sync intake reads the standalone attempt receipt. There is no direct call from report publication. Settled standalone history does not claim ownership; ambiguous or active work can still hold intake. |

Dotted arrows show runtime requests and evidence flow. The view omits worker tools, finding contents, the repair
ledger, QA and delivery. The source trace does not establish an OS boundary or an independent verdict.

To update the view, follow the [diagram runbook](../DIAGRAMS.md#render-locally) and render with
`./bin/diagrams render docs/engineering/review/review-pair-flow.py`. Keep the Python, PNG and trace together.
