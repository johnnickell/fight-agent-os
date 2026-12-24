# Project TASK startup and retirement

## Disposable ingress verification

![The worker selects a guest that owns the supplier, engine, DNS and trust; no call reaches shared ingress](disposable-ingress.png)

**Existing implementation at `abda004abb5281204ae6fa6dad4fe1dd14d237bb`.**
[Editable Python](disposable-ingress.py) · [Fixture runbook](../PROJECT_ENVIRONMENTS.md#test-ingress-in-a-disposable-fixture).
Use `git show abda004abb5281204ae6fa6dad4fe1dd14d237bb:<path>` to retrieve the exact source.

| Step | Source and effect |
|---|---|
| 1 | [`bin/project`](../../../bin/project) directs `--ingress-fixture` to [`scripts/ingress-fixture`](../../../scripts/ingress-fixture). `owned` checks the machine's identity and isolation before `transfer` copies committed Git objects. It does not operate on the original checkout. |
| 2 | The guest-side command checks its supplier paths and Docker destination. It calls the candidate's `local-domain`, `ingress` and `project` commands for enrollment, startup and verification. [`IngressSupplier::root`](../../../scripts/Tooling/IngressSupplier.php) refuses a mismatched explicit supplier. |
| 3–4 | [`ProjectEnvironment::run`](../../../scripts/Runtime/ProjectEnvironment.php) returns verified URLs. The worker passes one to the separate `curl` action, which resolves it inside the guest and uses the fixture CA. |
| Retirement | The fixture command checks the original machine ID and asks OrbStack to delete that guest. It does not retire an original project assignment or use shared ingress. |

This is a source trace of the fixture boundary, not acceptance evidence. It omits package preparation,
application-specific checks and the ordinary private and established preview paths.

## Published TASK cleanup

![Selected Compose teardown, optional route retirement, Worktrunk removal and retry](published-cleanup.png)

**Existing implementation at `860e172125f0e84e22e691c5b232410b51950232`.**
[Editable Python](published-cleanup.py) · [Shared runbook](../PROJECT_ENVIRONMENTS.md).
Use `git show 860e172125f0e84e22e691c5b232410b51950232:<path>` to retrieve the exact source.
The arrows show ordered effects, including indirect calls.

| Step | Source and effect |
|---|---|
| 1 | [`ProjectEnvironment::run/task`](../../../scripts/Runtime/ProjectEnvironment.php) selects the exact TASK checkout from Git or its saved locator. [`ProjectCompose::run`](../../../scripts/Runtime/ProjectCompose.php) sends prepared Agent OS allocations to [`Teardown::down`](../../../scripts/Runtime/Teardown.php). For other Compose allocations, it calls `Teardown::remainingCompose` to check the selected resources, then skips `down` if none remain. |
| 2 | [`ProjectRetirement::finish`](../../../scripts/Runtime/ProjectRetirement.php) delegates exact pull request (PR) proof to [`WorktreeRemoval::delivery/publication`](../../../scripts/Runtime/WorktreeRemoval.php). It retires a route only for the exact binding; an unbound checkout needs no route receipt. A teardown or proof failure stops the later effects. |
| 3 | `WorktreeRemoval::remove` checks the exact local ref and revision, verifies clean source if present, and checks the effective removal hooks. Before native removal, [`Installation::initializeTeardownLocator`](../../../scripts/Runtime/Installation.php) updates the existing locator to the admitted delivery branch if it was renamed. Worktrunk removes the eligible local branch and, if present, the checkout including ignored files. It does not delete the remote branch. |
| 3a, 4 | `WorktreeRemoval::remove` verifies source, registration and eligible ref absence before `removeSettings`. If only settings remain, it skips Worktrunk. |
| 4a | `WorktreeRemoval::remove` reports a native Worktrunk failure. On repeat, `ProjectEnvironment::task` can select the surviving branch from the locator even after the checkout is gone. The same publication and local ref checks apply to branch-only removal. |

This is a source trace of published cleanup, not live Docker, ingress or GitHub evidence. It omits startup,
main, unpublished QA and cancellation, the separate prepared-runtime recovery internals, and Pi's delivery
admission. Unrelated peer activity does not hold cleanup.

## Select the installation on Build resume

![Ordinary Build resume checks allocation and passes the saved installation to the next worker](pi-build-installation-switch.png)

**Existing implementation at `2853d97ec9fb0c4820124ea28f697f5822486c5e`.**
[Editable Python](pi-build-installation-switch.py) · [Operator procedure](../PROJECT_ENVIRONMENTS.md#select-the-installation-for-isolated-builds).
Retrieve the traced source with `git show 2853d97ec9fb0c4820124ea28f697f5822486c5e:<path>`.
The allocation query checks both the exact checkout label and the Compose project label. A disagreement
holds the change without adding checks to published cleanup.

| Step | Source and effect |
|---|---|
| 1 | `selectRecovered` in [`workflow-extension.ts`](../../../harness/pi/src/workflow-extension.ts) checks the owning session and original checkpoint. [`selectBuildProject`](../../../harness/pi/src/build/repair-owner.mjs) uses the managed choice only when the saved project, checkout and Work history permit it. |
| 2 | [`project-command.mjs`](../../../harness/pi/src/workflow/project-command.mjs) resolves the managed choice and passes the original assignment to [`ProjectEnvironment`](../../../scripts/Runtime/ProjectEnvironment.php). The native allocation query validates the bound registration, then [`ProjectCompose::allocated`](../../../scripts/Runtime/ProjectCompose.php) checks runtime state, ingress and Docker without allocating resources. |
| 3a–3b | If unallocated, Pi rechecks the evidence and appends a changed choice without discarding prior decisions. An allocated or recovering Build keeps the owning command. An uncertain result holds the change. An unchanged choice does not add an entry. |
| 4 | [`prepareStage` and `runStage`](../../../harness/pi/src/build/stages.mjs) read the same saved selection at admission. Pi verifies the managed selection's registration natively and binds its command and matching guide. The worker's `fight_project` uses that binding. |
| Separate owner action | `ProjectEnvironment::run` sends `down --runtime-only` through the selected Compose teardown and removes generated runtime settings. It skips source and binding retirement. After verified absence, ordinary resume can choose again. |

This trace shows installation selection, worker binding and the separate runtime-only teardown decision. It does
not cover startup, application `exec`, Sync, published cleanup or a live runtime observation.

## Pi assignment, retirement and restoration

**Historical implementation at `9d5b7b9ca7f89a3a2cb81accf0b01c7bdd7ded6e`.**

![Pi binds a TASK action, runs the installed project command and checks the result](pi-assignment-flow.png)

[Editable Python](pi-assignment-flow.py) · [Shared runbook](../PROJECT_ENVIRONMENTS.md#use-from-pi).
Retrieve the exact sources below with `git show 9d5b7b9ca7f89a3a2cb81accf0b01c7bdd7ded6e:<path>`.
The advancing-base merges and Land closeout preserve the traced lifecycle paths. The later
TASK-00825 merge updates finding instructions, not the actions or checks shown here. The current installation
choice is described in the [resume view above](#select-the-installation-on-build-resume).

| Arrow | Source and effect |
|---|---|
| 1 → A/B/C | [`workflow-extension.ts`](../../../harness/pi/src/workflow-extension.ts) binds the selected TASK and role. [`projectLifecycle`](../../../harness/pi/src/workflow/project-command.mjs) distinguishes committed opt-in from registration. [`repair-owner.mjs`](../../../harness/pi/src/build/repair-owner.mjs) carries the original run and validates current continuation evidence. |
| 2A | [`selectTaskCheckout`](../../../harness/pi/src/workflow/task-checkout.mjs) uses the selected lifecycle to request `worktree` for isolated allocation; Pi checks the returned path. |
| 2B | `fight_project` in [`workflow-extension.ts`](../../../harness/pi/src/workflow-extension.ts) admits bound Land or a pending retirement in the original Build. `retireDelivery` and `deliveryInputs` in [`project-command.mjs`](../../../harness/pi/src/workflow/project-command.mjs) derive the OID, PR and original outside-checkout outcome from verified evidence. A missing proof can hold source removal independently of teardown. Resume uses the same path, not new Land dispatch or another push. |
| 2C | `prepareRestoration` and `projectWorktree` in [`repair-owner.mjs`](../../../harness/pi/src/build/repair-owner.mjs) recheck the original Land evidence and exact open PR, then ask the original project command to restore the published head if source is absent. [`observeSync`](../../../harness/pi/src/build/sync.mjs) requires the same open PR and live ref before Sync proceeds. |
| 3 | `runProject` in [`project-command.mjs`](../../../harness/pi/src/workflow/project-command.mjs) calls the installed command with the bound slug, action and TASK. [`ProjectEnvironment::run` and `task`](../../../scripts/Runtime/ProjectEnvironment.php) select the native action and checkout. The command owns Worktrunk placement and Docker-first guarded retirement; Pi does not duplicate those steps. |
| 4 | `ProjectEnvironment::run` emits the result. `runProject` checks its subject, action, completion list and status. `retirementComplete` in [`repair-owner.mjs`](../../../harness/pi/src/build/repair-owner.mjs) requires a matched successful result; a hold is not completion. `prepareRestoration` requires the clean registered result at the exact published head before recording it. |

This source trace omits explicit main, disposable QA retirement, unchanged service internals, and
individual reviewer handoffs. It is not runtime proof. QA-10 (bound Pi `up` followed by live
navigation to its returned URLs over enrolled HTTPS) was not run by operator direction. Controlled
URL transfer and native HTTPS were observed separately; the combined check belongs to the Slim
rollout in [TASK-00773](../../../planning/tasks/00773-TASK.md#coordination).

## Managed HTTPS routes

![Managed startup selects and withdraws routes; the supplier forwards an admitted hostname to its gateway, private relay and backend](managed-routes.png)

**Existing implementation at `045eb10c99ab93b6345e6169ffc602ece68ad6de`.**
[Editable Python](managed-routes.py) · [Project declarations](../PROJECT_ENVIRONMENTS.md#supply-selected-inputs-to-compose).
Retrieve exact source with `git show 045eb10c99ab93b6345e6169ffc602ece68ad6de:<path>`.

| Arrow | Source and effect |
|---|---|
| 1 | [`ProjectCompose::start`](../../../scripts/Runtime/ProjectCompose.php) calls [`IngressPreview::routes`](../../../scripts/Runtime/IngressPreview.php) with the exact checkout binding. Every assigned app must match a declared backend by slug. A private tool needs its own declared endpoint and a grant for this checkout. |
| 2–3 | `IngressPreview::withdraw` removes saved gateway/relay pairs no longer selected. `ProjectCompose::start` starts services and checks readiness before `IngressPreview::start` rechecks the binding. |
| 4 | `IngressPreview::deploy` offers a gateway/relay pair per route. The suffix is empty for the site, `-app-SLUG` for an app and `-tool-NAME` for a tool. The supplier's [`routes.tmpl`](../../../etc/docker/ingress/routes.tmpl) compares the offer to the exact host and binding; a managed tool also needs the checkout and Compose grant to match. |
| A–C | The supplier fronts TLS for the admitted hostname and forwards to its gateway. The gateway uses a route-specific Unix socket to reach the relay. The relay forwards to the fixed service endpoint on the declared private network. `IngressPreview::start` returns a URL only after `Ingress::live` verifies it. |

This is a source trace for managed startup and restart, not a live observation. It omits registry upgrades,
standalone legacy refresh, HTTP and WebSocket header checks, and full `stop` and `down` teardown.
It shows TASK-00840's route topology before relay records. See the [current startup trace](#managed-project-startup)
for where identity publication and invalidation fit in that same flow.

## Managed project startup

![Managed startup clears old relay records, readies the backend, and publishes the new identity before starting its HTTPS gateway](managed-startup.png)

**Existing implementation at `36e5d806863f35c07949114faedbec3f740b5133`.**
[Editable Python](managed-startup.py) · [Project runbook](../PROJECT_ENVIRONMENTS.md#recognize-https-behind-a-preview-relay).
Use `git show 36e5d806863f35c07949114faedbec3f740b5133:<path>` to read the integrated source.
The original single-app view remains in Git at `d4c26609b3c4e820c95d468832f97fb403046501`.
Dotted arrows show ordered runtime steps, including indirect calls.

| Step | Source and effect |
|---|---|
| 1 | [`ProjectEnvironment::run`](../../../scripts/Runtime/ProjectEnvironment.php) selects the checkout. After checking the Docker engine, [`ProjectCompose::run`](../../../scripts/Runtime/ProjectCompose.php) calls [`IngressPreview::clearIdentities`](../../../scripts/Runtime/IngressPreview.php) to remove all old app records for that checkout, even if an app is no longer declared. [`ProjectRetirement::lookup`](../../../scripts/Runtime/ProjectRetirement.php) checks any declared HTTPS selection. A required binding must already exist. `prepareIdentityMounts` creates empty opted-in directories under `preview-identity/primary` and `preview-identity/app-SLUG`. |
| 2 | `ProjectCompose::run` passes the selected Compose project and files to the optional `startup` hook, then rechecks the binding and file selection. Compose reads the checkout's `.env`, including one just created by the hook. `ProjectCompose::start` uses `IngressPreview::routes` and removes obsolete pairs with `withdraw`, then runs Compose `up --wait` and the optional backend `readiness` hook before deploying relays. The backend can mount an opted-in directory read-only, but initial readiness cannot depend on a record. |
| 3a–3b | With a binding, `ProjectCompose::start` passes it to `IngressPreview::start`, which rechecks it and uses the same route selection for the site, each assigned app by slug and the granted tools. [`IngressSupplier::https`](../../../scripts/Tooling/IngressSupplier.php) checks supplier readiness and the certificate for the route before calling `deploy`. Without a binding, `ProjectCompose::start` returns an empty URL list and skips preview deployment. |
| 4a–5 | For an opted-in managed route, `IngressPreview::deploy` stops its old gateway and recreates just the relay. It inspects the running relay and checks that the observed IPv4 address and Docker DNS name (the relay's short container ID) belong to the endpoint on the backend's private bridge. It writes `host`, `relay_ip` and `relay_dns` to that route's `relay.json` and makes the file read-only before starting the gateway. |
| 4b | For a site or app without opt-in, or for a tool, `IngressPreview::deploy` starts the relay and gateway together without writing a record. |
| 6–7a | After deployment, `IngressSupplier::https` calls [`Ingress::live`](../../../scripts/Runtime/Ingress.php) to verify HTTPS for the exact host. `IngressPreview::start` adds each URL only after its check succeeds; `ProjectEnvironment::run` reports the list only after all selected routes succeed. |
| 7b | If the supplier readiness, certificate, deployment or live route check throws, `IngressPreview::start` removes the attempted route's record if present and propagates the failure. The catch only targets that route's file; it does not roll back a different route that already verified or tear down containers. |

The diagram commit changes no runtime code. This trace covers managed startup, not already-prepared Agent OS
runtimes, shutdown or the backend's request-time HTTPS decision. Earlier isolated live checks cover their
original revisions; this diagram is not evidence of the integrated multi-app flow on a live preview.

## Native supplier view (historical)

![Ordered startup and retirement for one enrolled TASK checkout](task-lifecycle.png)

**Existing implementation at `bb819046f11dc32f8cfef77e7013292a2f9c1af6`.**
[Editable Python](task-lifecycle.py) · [Agent runbook](../PROJECT_ENVIRONMENTS.md).
Use `git show bb819046f11dc32f8cfef77e7013292a2f9c1af6:<path>` to read the exact source;
the links below navigate the maintained files. The arrows show order, not necessarily direct calls.

| Step | Source and effect |
|---|---|
| 1 | The installed symlink uses [`bin/project`](../../../bin/project) and [`scripts/project.php`](../../../scripts/project.php). [`ProjectEnvironment::run`, `root` and `task`](../../../scripts/Runtime/ProjectEnvironment.php) select the canonical Git root and exact TASK assignment. Only `up` and `worktree` can ask Worktrunk to allocate a vacant source slot. |
| 2a–3a | [`ProjectCompose::run`, `command` and `start`](../../../scripts/Runtime/ProjectCompose.php) pin the task Docker engine and use the selected Compose project, checkout and files. For enrolled startup, [`DomainBinding::ensure`](../../../scripts/Runtime/DomainBinding.php) establishes the exact binding before Compose starts the services and waits for readiness. |
| 4a–5a | `ProjectCompose::start` passes the supplier, selected target, binding ID and hostname to [`IngressPreview::start`](../../../scripts/Runtime/IngressPreview.php). Preview rechecks that binding, attaches to the selected Compose services and verifies HTTPS before returning URLs to `ProjectEnvironment::run` for the final JSON result. |
| 2b–3b | `ProjectEnvironment::run` looks up any binding before shutdown. `ProjectCompose::run` removes the selected Compose runtime and calls [`Teardown::requireAbsent`](../../../scripts/Runtime/Teardown.php) before `ProjectRetirement::finish` can proceed. Shared resources remain external to disposable teardown. |
| 4b–5b | [`ProjectRetirement::finish`, `guarded` and `remove`](../../../scripts/Runtime/ProjectRetirement.php) delegate retirement to [`DomainCommand::plan` and `apply`](../../../scripts/Runtime/DomainCommand.php). [`DomainRetirement::guard`](../../../scripts/Runtime/DomainRetirement.php) rechecks the proof and runs the child under the supplier lock. [`WorktreeRemoval::removeSelected`](../../../scripts/Runtime/WorktreeRemoval.php) rechecks runtime absence and qualifies the exact source, ref and removal hooks before invoking Worktrunk. Only verified delivery can pass `--force-delete` for the local branch; disposable QA uses ordinary non-force removal. A source hold can leave runtime and binding retirement complete. |

This trace covers ordinary enrolled TASK `up` and `down`. It omits main, read-only actions, stop and restart,
Git-only allocations, and the existing prepared application startup and recovery path. It follows source,
not a live execution. It does not verify separate repositories sharing one enrolled zone.
