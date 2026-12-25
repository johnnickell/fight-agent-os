---
name: release
description: Prepare, perform or resume an authorized release using the target’s existing commands.
---

# Release

Identify the package, version, source revision, destination and authorized stage. Read the target’s
current release procedure and commands. For Composer packages, use these [discovery notes](references/package-profiles.md)
only to locate policy. Default to a read-only readiness report.

Check existing tags, builds, artifacts and publication records. Match the exact tested contents
and digest to the intended version. Use the target’s release checks and preserve their evidence.
For example, a successful branch build alone cannot establish what an uploaded package contains.

Perform only approved steps. Leave private signing to the authorized signer. Verify each external
result before continuing or retrying. Stop on conflicting versions or artifacts.
Return version, revision, artifact identity, publication status and remaining owner action.
PR approval grants no release, deployment or merge permission.
