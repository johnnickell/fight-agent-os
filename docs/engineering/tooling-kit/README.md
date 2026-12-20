# Shared tooling CI: select once, restore exactly

![Shared tooling CI checkpoint admission, exact restore and install flow](ci-install.png)

Existing implementation at `c645889e41d4411977feb22069de61f9c979996b`. Edit [the diagram source](ci-install.py).
The supplier qualification workflow owns checkpoint admission and retention. The shared action verifies and
installs the selected kit; the action's source revision and the kit's release identity are separate pins.

| Step | Source and behavior at the revision above |
|---|---|
| Entry, 1a–1c | [`checkpoint.sh`, `select`](../../../.github/actions/setup-fight-tooling/checkpoint.sh#L6-L54) checks the exact checkout and run inputs. A single valid, unexpired `fight-tooling-selection` artifact yields its ID. An authoritative empty artifact list permits resolution on attempt 1. On retry, **every** previous attempt must show one matching failed job for the run, attempt and checkout, with selection failed or skipped and upload skipped. Unreadable, ambiguous or invalid evidence, expiry, or a completed selection without the checkpoint stops the job; it does not resolve again. |
| 2a, 3a–3b | [`setup.sh`, resolve](../../../.github/actions/setup-fight-tooling/setup.sh#L37-L92) verifies the immutable release, tag commit and manifest digest for the workflow's exact pilot override. The [workflow](../../../.github/workflows/tooling-kit-qualification.yml#L28-L62) writes and uploads a new checkpoint, or downloads the existing artifact by ID without resolving. [`checkpoint.sh`, `save` and `load`](../../../.github/actions/setup-fight-tooling/checkpoint.sh#L56-L66) bind the selection to its repository, run ID and checkout. A download or load failure stops the workflow without a fresh selection. |
| 4 | The [workflow's refusal probe](../../../.github/workflows/tooling-kit-qualification.yml#L63-L81) calls `setup.sh` in restore mode with the saved selection and deliberately requests an unavailable capability. The [proof check](../../../.github/actions/setup-fight-tooling/setup.sh#L124-L137) refuses before installation. The workflow requires the expected diagnostic and empty installation outputs and environment changes before continuing. |
| 5–7 | The [composite action](../../../.github/actions/setup-fight-tooling/action.yml) restores the same selection with the actual requirements. [`setup.sh`, restore and install](../../../.github/actions/setup-fight-tooling/setup.sh#L27-L36) takes no override and never reads a channel in restore mode. It rechecks immutable release and tag metadata, [verifies platform proof and assets, and invokes `install-tooling --exact`](../../../.github/actions/setup-fight-tooling/setup.sh#L63-L153). It leaves the default unset and publishes the installed pair, identity and job-local launcher only after discovery matches the proof. |

The diagram shows the caller's Linux x86-64 qualification path. The workflow uses its built-in token with
`actions: read` and `contents: read`; [`github-api.sh`](../../../.github/actions/setup-fight-tooling/github-api.sh)
uses it for API requests, not public asset downloads. The view condenses metadata, digest and platform failures
and omits channel resolution for other new work, the direct `install` mode, cross-job consumer retention,
the downstream selector fixture and local recovery, runtime and mount guard behavior. It is a source trace,
not a hosted test result or proof of starter adoption. See the [adoption and recovery guide](../LOCAL_TOOLING.md#shared-ci-action).
