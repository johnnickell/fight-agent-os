# Planning validation entry points

The [Planning guide](../../../planning/README.md) explains when to validate or refresh. This view shows how the host command and the build reach the same PHP validator without asking the build to run Docker for Planning.

![The wrapper’s three runtime choices and the direct build call reach the same PHP validator](entry-points.png)

**Existing implementation:** `7ef6ef37905baf22b9538c564d7223799f502c3c`. [Editable Python source](entry-points.py).

| Runtime step | Source at the implementation revision | What the source shows |
|---|---|---|
| Host command → PHP runtime | [`bin/planning-check`](../../../bin/planning-check) | Probes host PHP first. If unavailable or incompatible, it checks for a running Compose `web` service whose project directory and `/app` bind match this checkout. `--write` and `--ready` require a writable checkout mount and run as the caller’s UID and GID. |
| Host command → one-shot fallback | [`bin/planning-check`](../../../bin/planning-check) | Uses the prepared image with `--pull=never`, the calling user and a writable checkout mount. It does not start application services or prepare the image. Linked checkouts still mount shared Git metadata separately and read-only. |
| Selected runtime → PHP entry point | [`bin/planning-check`](../../../bin/planning-check) | Calls PHP with `-n`, forwards `--write` only for explicit refresh, and returns the validator's result without trying another runtime. `--ready` selects the runtime that refresh would use, then runs the entry point’s help mode without changing files or requiring current views. |
| Build → PHP entry point | [`scripts/build.php`](../../../scripts/build.php), Planning validation; [GitHub workflow](../../../.github/workflows/build.yml), canonical gate step | The build calls the same script with `PHP_BINARY` and `-n`. A Planning failure exits before application phases or reuse checks. The workflow invokes the build with runner PHP. |
| PHP entry point → Markdown | [`scripts/planning_portfolio.php`](../../../scripts/planning_portfolio.php), [`scripts/PlanningPortfolio.php`](../../../scripts/PlanningPortfolio.php) | The entry point passes the selected mode to the validator and refresh owner. Default validation does not write; explicit refresh updates generated views and eligible parent status. |

The dotted arrows show calls or data access, not deployment or test results. The diagram shows runtime selection, not image setup, archive moves, or other build phases. This source trace is not evidence that the hosted Planning step has run.
