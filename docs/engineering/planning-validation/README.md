# Planning validation entry points

The [Planning guide](../../../planning/README.md) explains when to validate or refresh. The host wrapper and the application build reach the same PHP validator. Neither needs Docker just to validate Planning.

![Pinned host PHP and the build call share the same validator](entry-points.png)

**Diagram subject:** TASK-00771 changes against `776fbf93cf8b4235adb84b8834e6deabfc2b8931`. [Editable source](entry-points.py).

| Runtime step | Current source | What the source shows |
|---|---|---|
| Host wrapper → pinned PHP | [`bin/planning-check`](../../../bin/planning-check), [host bootstrap](../../../scripts/Tooling/host-php) | The wrapper runs as the caller. No container fallback starts; a prepared interpreter runs offline. |
| Pinned PHP → project command | [Tooling dispatch](../../../scripts/tooling-run.php) | The selected provider must expose API 1 and the required capability. A missing provider fails before the local command runs. |
| Build → PHP entry point | [`scripts/build.php`](../../../scripts/build.php) | The build calls the same validator with `PHP_BINARY` and `-n`. A Planning failure stops application phases and checks for reuse. |
| GitHub → PHP entry point | [Planning workflow](../../../.github/workflows/planning-pass.yml) | The workflow calls the validator with runner PHP when selected. It does not invoke the local build. |
| Planning entry point → Markdown | [`scripts/planning_portfolio.php`](../../../scripts/planning_portfolio.php), [`scripts/PlanningPortfolio.php`](../../../scripts/PlanningPortfolio.php) | Default validation does not write. Explicit refresh updates generated views and eligible parent status. |

The arrows show calls or data access, not deployment or test results. The diagram does not show the archive operation, other build phases or hosted evidence.
