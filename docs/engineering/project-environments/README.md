# Project TASK startup and retirement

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
