# Installation diagnostics request flow

![Installed diagnostics request flow, with HTTP admission, registered query and bounded read-only probes](runtime-flow.png)

Existing implementation at [`2db7d6b72288b685d40105a9f2eae5d63b761c29`](https://github.com/johnnickell/fight-agent-os/tree/2db7d6b72288b685d40105a9f2eae5d63b761c29).
The [editable diagram](runtime-flow.py) shows a permitted request through the registered query. Its dotted arrows
are runtime calls or data, not static dependencies. The Application handler depends on `InstallationProbe`;
composition injects `PlanningInstallationProbe`.

| Step | Source trace |
| --- | --- |
| 1 | [Route](../../../config/routes/01-api-v1.php), [ApiActionSecurity](../../../src/Adapter/Http/Middleware/Api/Auth/ApiActionSecurity.php) and [Action](../../../src/Adapter/Http/Action/Api/V1/Installation/GetInstallationCapabilitiesAction.php): only current `READ_INSTALLATION_INFORMATION` authority admits dispatch. |
| 2–3 | [Registration](../../../config/application/installation_capabilities.php) and [handler](../../../src/Application/Installation/QueryHandler/GetInstallationCapabilitiesHandler.php): the configured bus resolves the handler; it observes each declared capability through the injected interface. |
| 4a | [`runWorker`](../../../src/Adapter/Installation/PlanningInstallationProbe.php), [worker](../../../scripts/installation_capability_probe.php) and [Compose](../../../compose.yaml): the worker reads release/migration and approved-root facts. FPM mounts the worker script and shipped migrations read-only. The worker shares the [PostgreSQL URL mapping](../../../src/Adapter/Persistence/PostgresConnection.php) with the application. The [root supplier](../../engineering/APPROVED_ROOTS.md#runtime-flow) owns the separate root and snapshot binds. |
| 4b | [`http`](../../../src/Adapter/Installation/PlanningInstallationProbe.php): curl checks the configured HTTPS origin from FPM, Mailpit readiness and the fixed private S3 boundary. An anonymous refusal does not prove readiness or signed access. |
| 5 | The [Action](../../../src/Adapter/Http/Action/Api/V1/Installation/GetInstallationCapabilitiesAction.php) passes the query's safe View to the [Responder](../../../src/Adapter/Http/Responder/Api/V1/Installation/InstallationCapabilitiesResponder.php). Both formats use the same safe projection. |

The diagram omits denial/error paths and the in-process PHP version and persistence observations. It traces
source, not network reachability, storage durability or independent acceptance. See the [API contract](../INSTALLATION_CAPABILITIES.md).
