# HTTPS browser smoke runtime flow

GitHub's Frontend job uses native processes. Ordinary isolated TASK verification uses the private Docker gateway.
Shared preview exercises the separately prepared front door and ingress. All three routes use disposable FPM
for PHP requests and serve checked client output.

![Native, private Docker and shared-preview browser smoke routes](runtime-flow.png)

**Existing implementation** at `ee109aca8d7d072e702bc8208ad3d34b5b1eef07`.

[Editable Python](runtime-flow.py) · [Browser smoke runbook](../BROWSER_SMOKE.md)

To retrieve a file in the source trace, use `git show ee109aca8d7d072e702bc8208ad3d34b5b1eef07:<path>`
with its repository-relative path.

| Arrow | Source at that revision | Meaning |
|---|---|---|
| N1 | [`scripts/browser_smoke_setup.php`](../../../scripts/browser_smoke_setup.php), native setup; [`client/scripts`](../../../client/scripts), browser journey runner | Native setup starts the loopback HTTPS gateway. Chromium uses a private trust store rather than workstation or runner-wide trust changes. |
| N2, L2 | [`scripts/browser_smoke_setup.php`](../../../scripts/browser_smoke_setup.php), `$smokeGateway`; [`scripts/browser_smoke.php`](../../../scripts/browser_smoke.php), FPM configuration; [`etc/docker/https/default.conf`](../../../etc/docker/https/default.conf), FastCGI binding | Nginx passes dynamic requests to port 19087, on loopback natively or at `web` in Docker. The front controller is `public/index.php`. |
| N3, L3 | [`scripts/browser_smoke.php`](../../../scripts/browser_smoke.php), database identity and reset checks; [Frontend workflow](../../../.github/workflows/client-checks.yml), job teardown | Fixture operations and FPM use the guarded test database. The GitHub job drops only its own database and role. |
| N4, L4 | [`config/application/credential_delivery.php`](../../../config/application/credential_delivery.php), test SMTP composition; [`scripts/browser_smoke_setup.php`](../../../scripts/browser_smoke_setup.php), native Mailpit process | The test application sends to the route's disposable catcher; an initially nonempty catcher is refused rather than emptied. |
| P1 | [Private verification setup](../RESOURCE_LIFECYCLE.md#prepare-an-isolated-task-for-private-verification), [`RuntimeCommand`](../../../scripts/Runtime/RuntimeCommand.php), [`Startup`](../../../scripts/Runtime/Startup.php), [`scripts/browser_smoke_setup.sh`](../../../scripts/browser_smoke_setup.sh) | Runtime setup and tooling build retain the linked checkout and skip the registry. The browser's localhost mapping reaches only the separately prepared private Nginx on the project bridge. No host port, shared network or workstation trust is used. |
| L1a, L1b | [Local ingress runbook](../LOCAL_INGRESS.md), worktree supplier and route; [`scripts/browser_smoke_setup.sh`](../../../scripts/browser_smoke_setup.sh), task gateway setup | The existing external front door and shared ingress route the selected HTTPS origin to task Nginx. The task does not own the shared ingress or trust material. |

This is a source trace, not measured traffic. It omits fixture readiness, response paths, setup and teardown ordering, and individual journeys. It does not depict production or deployment topology.

Render with `./bin/diagrams render docs/engineering/browser-smoke/runtime-flow.py`.
