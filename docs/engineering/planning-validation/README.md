# Planning validation entry points

The [Planning guide](../../../planning/README.md) explains when to validate or refresh. This view shows how the host command and the build reach the same PHP validator without asking the build to run Docker for Planning.

![The wrapper’s three runtime choices and the direct build call reach the same PHP validator](entry-points.png)

**Existing implementation:** `0d2ff2ed0cd74c3e81521d25547a25ee8bc5cee8`. [Editable Python source](entry-points.py).

| Runtime step | Source at the implementation revision | What the source shows |
|---|---|---|
| Host command → PHP runtime | [`bin/planning-check`](../../../bin/planning-check) | Probes host PHP first. If unavailable or incompatible, it checks for a running Compose `web` service whose project directory and `/app` bind match this checkout. `--write` skips a read-only checkout mount. |
| Host command → one-shot fallback | [`bin/planning-check`](../../../bin/planning-check) | Uses the prepared image with `--pull=never`, the calling user and a writable checkout mount. It does not start application services or prepare the image. Linked checkouts still mount shared Git metadata separately and read-only. |
| Selected runtime → PHP entry point | [`bin/planning-check`](../../../bin/planning-check) | Calls PHP with `-n`, forwards `--write` only for explicit refresh, and returns the validator's result without trying another runtime. `--ready` calls the entry point's help mode. |
| Build → PHP entry point | [`scripts/build.php`](../../../scripts/build.php), Planning validation; [GitHub workflow](../../../.github/workflows/build.yml), canonical gate step | The build calls the same script with `PHP_BINARY` and `-n`. A Planning failure exits before application phases or reuse checks. The workflow invokes the build with runner PHP. |
| PHP entry point → Markdown | [`scripts/planning_portfolio.php`](../../../scripts/planning_portfolio.php), [`scripts/PlanningPortfolio.php`](../../../scripts/PlanningPortfolio.php) | The entry point passes the selected mode to the validator and refresh owner. Default validation does not write; explicit refresh updates generated views and eligible parent status. |

The dotted arrows show calls or data access, not deployment or test results. Image setup, archive preflight, and other build phases are out of scope. This source trace is not evidence that the hosted Planning step has run.
