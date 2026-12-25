---
name: land
description: Publish an accepted TASK and retire its owned checkout. The operator merges.
---

# Land

Confirm the checkout, requested base, accepted revision, Review and QA results, and authorization
to publish and clean up. Check Git, the remote branch, existing PR and CI before each remaining action.

Follow the target's closeout rules. Verify any planning-only closeout against the accepted change.
Return behavior changes to Build. Push missing commits and open or update the same PR against the
requested base. Verify the head and the target's readiness checks, then mark it ready.
Report outstanding merge checks. Leave the merge to the operator.

For authorized [retirement](../../docs/engineering/PROJECT_ENVIRONMENTS.md), save the outcome outside
the checkout. From outside it, run `fight-project SLUG down TASK-ID` with `FIGHT_PROJECT_RETIRE_OID`
set to the published commit, `FIGHT_PROJECT_RETIRE_PR` to the PR URL and `FIGHT_PROJECT_RETIRE_OUTCOME`
to the outcome file. Resume interrupted cleanup with the same inputs without republishing.

Return the PR URL, head, readiness, checks and cleanup result, including anything still pending.
