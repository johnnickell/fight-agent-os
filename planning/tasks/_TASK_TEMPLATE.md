---
id: TASK-NNNNN
ticket: TICKET-NNNNN
kind: feature
title: Brief executable outcome
status: needs-triage
order:
blocked_by:
pr:
---

# Brief executable outcome

## Outcome

State the bounded use case or chore and its independently reviewable outcome. Identify the deliverable:
plan, test procedure, runtime behavior or executable instructions, authorized deployment, or a mix.
A TASK normally owns one PR.

## Scope

- In scope:
- Out of scope: name the excluded action and its object. For example, preserve “publish the starter package”
  when carrying a TICKET restriction into a TASK. An explicit [Build](../../.pi/skills/build/SKILL.md) delegates
  non-force publication, including a draft if required to obtain hosted evidence. Ready publication still requires
  current independent Review, applicable QA and any proof required before readiness. Human merge, package release
  and deployment are separate decisions. Record local-only, no-push or no-PR limits when the maintainer sets them.

## Use cases and contracts

| Use case | Commands | Queries | Events | Expected side effects |
|---|---|---|---|---|
| Describe the interaction | Name or justified N/A | Name or justified N/A | Name or justified N/A | Describe changes |

## Validation and permissions

State validation, permissions, and rejection behavior. Explain justified exclusions. Silence does not waive
the shared security process.

## Acceptance criteria

- [ ] Observable behavior or artifact, including relevant failure paths.

## Verification and evidence

[Match checks to the deliverable](../../docs/engineering/EXECUTION.md#choose-checks-for-the-deliverable)
and apply the [QA scenario scope](../../docs/engineering/QA.md#scenario-scope). Name who on the agent team
runs each check, what they observe and record, and the applicable gate. A use case
about a person using the product never assigns that person a test. Separate this TASK's checks from future
live checks owned by other TASKs. Preserve any live evidence expressly required here. For a bug, reproduce it
and add one failing regression test before fixing it. Verify documentation and tooling directly without adding
tooling tests to the product suite.

## Coordination

Hand off dependency-ordered SUBTASKs under `.runs/`. Record deliberately separate SUBTASK PRs and their order.
The parent TASK retains responsibility for the complete outcome.

## Completion notes

Record actual verification, review state, PR, and remaining decisions. Do not imply merge or deployment from
completed implementation. Refresh the generated views after updating metadata.
