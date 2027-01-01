# PostgreSQL pilot runtime

This view shows one opt-in run in the existing implementation at
`21562066acadcaa9c93d5193281f96a20c0f3c48`. The host supervisor owns the Docker socket and cleanup.
PHPUnit can reach its own PostgreSQL instance but does not get the socket or access to the baseline network.
[Run the pilot](../../../planning/tasks/archive/00687-TASK.md#run-the-pilot-again).

![Existing PostgreSQL pilot runtime: host admission, private runner and database, and cleanup](runtime-flow.png)

[Editable Python diagram](runtime-flow.py). The dotted arrows are numbered runtime calls, not static dependencies.
The pilot package owns both files. To regenerate the PNG, copy `runtime-flow.py` to a temporary directory
under `docs/`, run `./bin/diagrams render docs/<temporary-directory>/runtime-flow.py`, inspect the image,
then copy it back beside the canonical source and remove the temporary directory.
[Renderer prerequisites](../../../docs/engineering/DIAGRAMS.md#render-locally).

| Step | Source at the revision above | What the code does |
|---|---|---|
| R1a–R1b | [Shell entrypoint](../../../bin/backend-postgres-pilot), [admission in `run.php`](../run.php) | The shell runs the host PHP supervisor. The supervisor scans names, not file contents; it refuses `.env` and `.env.*` other than `.env.example` before loading dependencies or allocating resources. |
| R2 | [`run.php`: `reading the selected Compose images, limits and catalogs`](../run.php) | The supervisor reads image IDs and limits from the running baseline and copies generated catalogs into run-specific output. It does not start, reset or remove baseline services. |
| R3 | [`run.php`: `creating the private network` and `starting PostgreSQL`](../run.php); [`PilotPostgres`](../PilotPostgres.php) | The host creates an internal network and uses PHP Testcontainers to start PostgreSQL with its own tmpfs and the `postgres_test` alias. It waits for readiness. |
| R4 | [`run.php`: `creating the socket-free PHPUnit runner`](../run.php) | The host uses the matching PHP image with read-only checkout access, private writable output and no Docker socket or Compose secret mounts. It supplies a fresh test key and database password. |
| R5 | [Reset guard](../../../scripts/guarded_test_database.php), [guarded migrations](../../../scripts/test_migrations.php), [runner command in `run.php`](../run.php) | The runner checks the allowed host and the connected identity before reset, migrates under the existing guard, checks the target again, then runs `Postgres`. |
| R6 | [`run.php`: signal checkpoints and `finally`](../run.php), [`pilotInventory`](../docker.php) | After allocation, exit, an error or a handled signal leads to run-label cleanup: remove containers before the network and check that no labeled containers, networks or volumes remain. Database tmpfs dies with its container. |

The trace is limited to the opt-in local launcher. It omits dependency setup, log redaction, readiness internals
and Docker operation details. The checkout is trusted and must stay unchanged while testing; the name check
is not a general secret scan. Hosted Ubuntu and recovery after loss of the supervising process are not qualified.
The view explains the code, not independent acceptance or proof of the isolation results.
