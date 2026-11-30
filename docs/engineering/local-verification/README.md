# Local verification flow

![The local runner selects passes, checks prior evidence or runs owners, and reports results without deciding acceptance](verification-flow.png)

Existing implementation at `a8d447cf8afaee94d7e7ce85a250addf7aa4fc71`. Dotted arrows show runtime actions or evidence flow. [Editable diagram](verification-flow.py) · [Runbook](../BUILD.md#run-the-local-verification-passes).

| Step | Source at that revision | What the source shows |
| --- | --- | --- |
| 1–2 | [`bin/verify`](../../../bin/verify), [`local_verification.php`](../../../scripts/local_verification.php), [`VerificationScope.php`](../../../scripts/VerificationScope.php) (`scopeReport`) | The wrapper selects the checkout. `--base` compares Git and local source; `--full` selects every pass. An unaffected check claims no receipt. Unknown inputs select all. |
| 3–4 | [`LocalVerification.php`](../../../scripts/LocalVerification.php) (`inputs`, `reusable`, `verify`) | A selected pass matches current inputs against a successful receipt, its log and its required artifacts. Force or a receipt miss invalidates old success and calls the owner; an unqualified prerequisite fails. |
| 5 | [`LocalVerification.php`](../../../scripts/LocalVerification.php) (`COMMANDS`, `run`, `verify`) | A receipt is written only after its owner exits successfully and inputs stay stable. Smoke depends on successful client checks but its proof is separate. |
| 6 | [Execution standards](../EXECUTION.md#gate-evidence-reuse) | Local results supply evidence, not permission or an independent verdict. Review, QA and Land retain their own duties. |

Use `git show a8d447cf8afaee94d7e7ce85a250addf7aa4fc71:<repository-path>` to retrieve the cited implementation. This source trace stops at the owning commands and does not show application behavior, browser infrastructure, or hosted integration. For shared HTTPS specifically, `LocalVerification::sharedBrowserRoute` calls the live selected gateway endpoint installed by [`browser_smoke_setup.php`](../../../scripts/browser_smoke_setup.php); the full journeys still belong to [`browser_smoke.php`](../../../scripts/browser_smoke.php). On a prepared route with unidentifiable supplier identity, the current runner takes the fresh-owner path and keeps the log and report without issuing a reuse receipt.
