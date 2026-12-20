# Local Sync role flow

## Shared SDK stages

![Sync coordinator and shared SDK stage ownership](sdk-stages.png)

Existing implementation at `7d987887ea1e51a4490066b9af2821e7efd64fe6`. [Editable Python](sdk-stages.py).
The [coordinator](../../../.pi/skills/sync/SKILL.md#delegate-integration-then-delivery) admits one accepted TASK and requests each stage separately.
[`syncScope`](../../../harness/pi/src/build/sync.mjs) checks live refs, the checkout and the publication handoff.
[`runStage`](../../../harness/pi/src/build/stages.mjs) binds the selected role before the SDK starts its fresh session.
The view omits the live Pi viewer and native cleanup. Actual delivery requires the existing PR and its remote head to agree.
