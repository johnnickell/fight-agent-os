# Shared tooling CI: independent and linked setup

![The shared action installs tooling directly for independent verification and owns persistence and exact restore for linked work](ci-install.png)

Existing implementation at `bbdded6ab15ce83e05d46fd991ff2db0378a72cc`. Edit [the diagram source](ci-install.py).
The caller checks out the subject and invokes the shared action. It does not save or restore an artifact itself.

| Step | Source and behavior at the revision above |
|---|---|
| 1–2c | The [composite action](../../../.github/actions/setup-fight-tooling/action.yml) calls [`checkpoint.sh`](../../../.github/actions/setup-fight-tooling/checkpoint.sh). Independent verification does not look up or upload an artifact, even on a retry. The first attempt of linked work selects and saves; a linked retry only looks up the original job's artifact. |
| 3a | [`setup.sh`](../../../.github/actions/setup-fight-tooling/setup.sh) verifies the release, tag commit and manifest before saving. The action uploads the selection without overwrite. Install waits for a successful upload. |
| 3b–4b | The action downloads one unexpired artifact by its exact ID from the same GitHub run. The setup script checks the saved repository, run, job and subject. Failed lookup, download or validation stops linked work before installation instead of selecting again. |
| 5 | The setup script checks the required API and capabilities against the platform proof and matches the verified installation's discovery. It leaves the default unset and publishes the exact installed identity and job-local launcher only on success. |

[`github-api.sh`](../../../.github/actions/setup-fight-tooling/github-api.sh) uses the workflow token for API
reads, not public asset downloads. The diagram omits digest-validation details, manual recovery and downstream
verification. This is a source trace, not a hosted result, artifact-retention promise or proof of starter
adoption. See the [adoption and recovery guide](../LOCAL_TOOLING.md#shared-ci-action).
