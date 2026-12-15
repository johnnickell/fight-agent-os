---
name: integrate
description: Update the selected local Agent OS checkout from origin/develop, refresh its configured development stack and report verified browser URLs. Only use on explicit /skill:integrate.
---

# Integrate

Verify the checkout before refreshing it. Check for an actual active writer on the target; do not refresh over its changes. The displayed workflow selection is not a conflict.

Use native Git worktree registration to identify the canonical Agent OS checkout. If the session selects a checkout, verify that exact registered path; stop if stale or ambiguous, never fall back to main. Run `bin/integrate --worktree /absolute/registered/checkout` for a selected linked checkout. Otherwise run `bin/integrate` from the canonical main checkout. Do not infer a linked target from the shell directory. Use the command from the checkout containing this skill if the target has not received it yet.

Report the command's outcome and copy only the URLs it verified. On failure, stop at the named step and give its next action. Do not resolve conflicts, bypass [runtime prerequisites](../../../docs/engineering/RESOURCE_LIFECYCLE.md), enroll ingress or publish. This is not accepted-work Sync.
