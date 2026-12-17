---
name: fix
description: Diagnose a reported bug, find or draft its TASK, and route an authorized repair with or without PR delivery.
---

# Fix

This skill owns diagnosis and routing. Resolve the intended repository/checkout, reported symptom,
expected contract, environment and impact. Inspect current source, applicable rules and relevant evidence before
naming a cause. Search existing live and archived TASKs and known issue/PR ownership; reuse a matching owner
rather than creating a second repair. Do not infer hosted access or publication authority from diagnosis.

Reproduce with a safe, scoped, non-destructive diagnostic when feasible. Record exact inputs, expected versus
observed results, revision and environment. Distinguish product behavior from environment failure and a suspected
cause from a demonstrated one. If evidence is insufficient or reproduction would need unsafe effects, state the
obstacle and request only the missing evidence/authority; do not manufacture a failed test or widen the scope.
Avoid exposing credentials or private request content.

A diagnosis-only request stops after reporting findings and limits; do not edit or create a TASK. For an authorized
repair, resolve the matching approved TASK. If two fit equally well, ask which one before editing or dispatching.
Reuse a matching approved TASK without drafting it again. If no suitable approved TASK exists, prepare a
human-reviewable draft using the [TASK template](../../../planning/tasks/_TASK_TEMPLATE.md) and
[planning conventions](../../../planning/CONVENTIONS.md): standalone `kind: bug`, empty `ticket`, bounded outcome,
reproduction or obstacle, affected behavior/ownership, in/out scope, commands/queries/events/effects (or justified
N/A), validation/permissions, rejection and failure cases, observable acceptance and verification. Include known
dependencies/priority and the smallest failing regression plan for the eventual repair. Do not assign an ID until
record creation is authorized and both live/archive allocation have been checked. Do not create a parent TICKET
merely to track a small bug.

Present the draft in the response or an authorized ignored `.runs/` handoff. Drafting is not acceptance. If the
maintainer already authorized the concrete scope and record creation, preserve that decision; otherwise obtain
acceptance before writing a live record. Recheck ownership and ID availability immediately before creation,
then refresh and validate generated planning views. A rejected draft creates no record. An already-fixed report
returns the counterevidence and existing owner; unavailable reproduction remains an explicit gap, not a green check.

Report diagnosis confidence and limits, the proposed or existing TASK, and its actual approval state. Once the
scope and approved TASK are clear, follow the operator's requested effects in the same conversation:

- Repair without PR delivery: use [Work](../work/SKILL.md) within the requested local limits.
- Repair and open a PR: use [Build](../build/SKILL.md) to coordinate Work, independent Review, applicable QA
  and authorized Land. Do not start standalone Work and drop the PR request.

Work owns the failing regression and repair in either route. Carry the
[original request and its limits](../../../docs/engineering/HANDOFFS.md#carry-the-delivery-request) into the chosen
route. Diagnosis and a suggested TASK grant no authority to repair, commit or publish.
