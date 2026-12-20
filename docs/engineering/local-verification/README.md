# Local verification flow

![Build carries the operator’s decision to the bound stages. bin/verify rejects bad options before PHP; selected exclusions stop before owner and receipt effects.](verification-flow.png)

**Existing implementation:** [`acf055571cfdcb61fe523d0ee70a67742bb8f908`](https://github.com/johnnickell/fight-agent-os/tree/acf055571cfdcb61fe523d0ee70a67742bb8f908). Dotted arrows show runtime actions or evidence flow. [Editable diagram](verification-flow.py) · [Runbook](../BUILD.md#run-the-local-verification-passes).

| Step | Source at that revision | What the source shows |
| --- | --- | --- |
| A | [Build skill](../../../.pi/skills/build/references/exceptions.md#apply-an-operators-local-verification-exclusions), [`stages.mjs`](../../../harness/pi/src/build/stages.mjs) (`verificationDecision`) | The coordinator records an explicit operator decision in the existing ledger. Stage dispatch validates the record and uses it only for the matching TASK, branch and candidate. A withdrawal restores normal local selection. |
| B–C | [`stages.mjs`](../../../harness/pi/src/build/stages.mjs) (`prepareStage`, `reviewInputs`, `checkCurrentReview`), [Execution standards](../EXECUTION.md#operator-directed-local-verification-exclusions) | The applicable decision travels in worker assignments; it is part of both Review passes’ inputs. On the normal Build path, QA and Land cannot substitute Review evidence from a different scope, and Land checks the scope of any current QA attempt. Workers use the flags when running the local gate; stage dispatch does not invoke it. Land reports the exclusions and what stayed untested. |
| 1 | [`bin/verify`](../../../bin/verify), [`local_verification.php`](../../../scripts/local_verification.php) | The public shell entry rejects unknown names and conflicting force options before invoking the pinned PHP bootstrap. Valid arguments reach the checkout's runner. |
| 2–3 | [`VerificationScope.php`](../../../scripts/VerificationScope.php) (`scopeReport`), [`LocalVerification.php`](../../../scripts/LocalVerification.php) (`run`) | `--base` compares Git and local paths; `--full` or unknown inputs select all. The runner reports each original decision before applying any exclusion for that pass. Unaffected and excluded checks remain distinct. An excluded pass never reaches prerequisite probes, force invalidation, receipt reuse or its owner. |
| 4–5 | [`LocalVerification.php`](../../../scripts/LocalVerification.php) (`inputs`, `reusable`, `verify`) | A remaining pass checks its inputs and can reuse a success only with a matching receipt, log and required artifacts. Force or a miss invalidates old success and leads to a fresh owner run if prerequisites qualify. A selected Frontend failure blocks smoke. Excluding Frontend alone does not exclude smoke or remove its checked production bundle requirement. |
| 6 | [`LocalVerification.php`](../../../scripts/LocalVerification.php) (`COMMANDS`, `run`, `verify`), [Gate evidence reuse](../EXECUTION.md#gate-evidence-reuse) | Only a successful owner run with stable inputs and reusable evidence can issue a receipt. Remaining failures still block, and zero with exclusions does not mean a full pass. Results are evidence for the stages, not independent verdicts or publication permission. |

Use `git show acf055571cfdcb61fe523d0ee70a67742bb8f908:<repository-path>` to retrieve the cited implementation.
The view traces local admission, pass execution and decision handoff. It omits setup commands, worker internals,
recovery and delivery details, hosted verification, browser infrastructure and application behavior. It is a source
trace, not a live execution or acceptance result. On a prepared shared HTTPS route with unidentifiable supplier
identity, the runner takes the fresh-owner path and keeps the log and report without issuing a reuse receipt.
