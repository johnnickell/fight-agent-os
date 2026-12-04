# Installation diagnostics request flow

![Installed diagnostics request flow, with HTTP admission, registered query and bounded read-only probes](runtime-flow.png)

Existing implementation at [`9db8d062b5c3737f4815bf3b8ec09091ba250121`](https://github.com/johnnickell/fight-agent-os/tree/9db8d062b5c3737f4815bf3b8ec09091ba250121).
The [editable diagram](runtime-flow.py) shows a permitted request through the registered query. Its dotted arrows
are runtime calls or data, not static dependencies. The Application handler depends on `InstallationProbe`;
composition injects `PlanningInstallationProbe`.

| Step | Source trace |
| --- | --- |
| 1 | [Route](../../../config/routes/01-api-v1.php), [ApiActionSecurity](../../../src/Adapter/Http/Middleware/Api/Auth/ApiActionSecurity.php) and [Action](../../../src/Adapter/Http/Action/Api/V1/Installation/GetInstallationCapabilitiesAction.php): only current `READ_INSTALLATION_INFORMATION` authority admits dispatch. |
| 2–3 | [Registration](../../../config/application/installation_capabilities.php) and [handler](../../../src/Application/Installation/QueryHandler/GetInstallationCapabilitiesHandler.php): the configured bus resolves the handler; it observes each declared capability through the injected interface. |
| 4a | [`workerProcess`](../../../src/Adapter/Installation/PlanningInstallationProbe.php), [worker](../../../scripts/installation_capability_probe.php) and [Compose](../../../compose.yaml): the worker reads release/migration, approved-root and HTTP facts. Each attempt has a 1.5-second process limit. FPM mounts the worker script and shipped migrations read-only. The worker shares the [PostgreSQL URL mapping](../../../src/Adapter/Persistence/PostgresConnection.php) with the application. The [root supplier](../../engineering/APPROVED_ROOTS.md#runtime-flow) owns the separate root and snapshot binds. |
| 4b | The [worker](../../../scripts/installation_capability_probe.php) uses PHP cURL to check the configured HTTPS origin, Mailpit readiness and the fixed private S3 boundary from the FPM runtime. [`BoundedHttpBody::write`](../../../src/Adapter/Installation/BoundedHttpBody.php) stops a response before retaining a chunk that would cross 32 KiB, even when the length is unknown. Only the S3 check retains body bytes; an anonymous refusal does not prove readiness or signed access. |
| 5 | The [Action](../../../src/Adapter/Http/Action/Api/V1/Installation/GetInstallationCapabilitiesAction.php) passes the query's safe View to the [Responder](../../../src/Adapter/Http/Responder/Api/V1/Installation/InstallationCapabilitiesResponder.php). Both formats use the same safe projection. |

The diagram omits denial/error paths and the in-process PHP version and persistence observations. It traces
source, not network reachability, storage durability or independent acceptance. See the [API contract](../INSTALLATION_CAPABILITIES.md).
