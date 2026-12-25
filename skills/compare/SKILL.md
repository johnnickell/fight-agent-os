---
name: compare
description: Audit one responsibility across selected repositories in a single offline report.
---

# Compare

Start in the invoking project. Apply its [comparison scope](../../docs/engineering/COMPARISON_SCOPE.md).
For example, compare BootstrapSuperAdmin across Symfony, Slim, CodeIgniter, Laravel and Yii.
Use one agreed requirement and the same question for every selected project.

Record each repository, exact revision, pending changes, inspected paths and gaps.
Trace the behavior from entry point to observable result. Distinguish implemented behavior
from planned work. A common pattern alone cannot establish a requirement.

Use the [offline report guide](references/report.md). Separate confirmed drift, justified
framework differences and open questions. For each finding cite the requirement, source
at the inspected revision and consequence for a user or maintainer.

Return one report path, the main conclusion and limitations. Leave inspected checkouts unchanged.
Do not create TASKs, enforce a new Build check or start remediation.
