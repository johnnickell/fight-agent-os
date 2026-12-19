# Shared tooling CI: select once, restore exactly

![Shared tooling CI selection and restore flow](ci-install.png)

Existing implementation at `80c8fcae8b7ab8ed7d2228625a191ea00eb1c639`. Edit [the diagram source](ci-install.py).
The action revision identifies installer code; the saved kit identifies what the installer may download.

| Step | Source and behavior |
|---|---|
| 1a | [`setup.sh`, channel resolution](../../../.github/actions/setup-fight-tooling/setup.sh) reads the [supplier record](../../../.github/tooling-kit-channels.json) at the observed `develop` revision if there is no override. |
| 1b | The same driver verifies the immutable published release, exact tag commit and recorded manifest digest before returning a selection. |
| 2–3 | The [supplier workflow](../../../.github/workflows/tooling-kit-qualification.yml) saves the selection to a run artifact, reloads it on retry and invokes `restore`. The caller owns that retention. The action does not read the channel on restore. |
| 4 | `setup.sh` binds the platform pair and proof to the manifest, verifies the setup and provider archives, and checks the required API and capabilities. |
| 5–6 | The verified kit's [`install-tooling --exact`](../../../scripts/install-tooling) installs without setting an active default. The action compares actual discovery with the recorded platform proof and returns the verified identities and job-local launcher. |

The view shows the saved-selection path. A first-attempt `install` can select and install in one step.
Refused inputs publish no installation outputs. Neither workstation settings nor project lifecycle policy
belongs to the action. The diagram does not demonstrate GitHub runner behavior, starter adoption or live
Docker protection. See the [adoption and recovery guide](../LOCAL_TOOLING.md#shared-ci-action).
