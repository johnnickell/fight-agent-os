# Generated runtime files and ignored execution scratch

Markdown Planning and committed source remain authoritative. Both `var/` and `.runs/` are ignored and absent
from a fresh clone, but they have different owners. **Application runtime must never depend on `.runs/`.**

## Application-generated files: `var/`

Keep generated application files and persistent local runtime state under `var/`, not `.runs/` or a top-level
`generated/` directory:

- `var/validations/catalog.json`: the exported private catalog read by the application.
- `var/openapi/openapi.json`: the private generated API contract and its freshness-check input.
- `var/client/build/`: compiled browser assets and private manifest; only allowlisted hashes are served at `/build/`.
- `var/client/check/production/`: isolated production-check output, never pruned over live browser assets.
- `var/https/certs/`: private local TLS leaf certificate/key, not execution evidence. Preserve identity and modes
  during an explicitly authorized relocation; do not regenerate keys to tidy a directory. The mkcert CA remains
  outside the checkout.

Export and package runtime artifacts explicitly with their matching source. Moving an artifact requires changing
its producer, consumer and any mounts together. Never use a compatibility symlink to hide a runtime dependency
on `.runs/`; runtime export directories reject symlinks.

## Execution categories: `.runs/`

| Directory | Owner and contents |
|---|---|
| `archive/<batch>/` | Historical explicitly requested archives; not an automatic task-completion destination |
| `build/` | Gate runs and reports, temporary gate fixtures, and TASK Build/Sync ledgers, locks and stage outcomes |
| `cache/<tool>/` | Disposable Composer/npm/Vite/Storybook caches and local tool state; not application runtime input |
| `handoffs/<scope>/` | Cross-task/package handoffs plus necessary attachments; bulk retained build output belongs with its run/archive |
| `notes/<scope>/` | Non-executable working notes; task-owned run evidence belongs under `tasks/` |
| `prototypes/<TASK-ID>/<experiment>/` | Disposable design, architecture and tool-qualification experiments |
| `qa/<TASK-ID>/` | Canonical independent QA reports and their runs/captures |
| `reviews/<TASK-ID>/` | Canonical independent technical reports and their attachments |
| `tasks/<TASK-ID>/runs/<run-id>/` | Task-owned execution logs, probes, manifests, coordination and delivery/landing evidence |
| `worktrees/<slug>/` | Existing legacy registrations only; use Git rather than ordinary file moves |

Create new isolated source in the target's [declared layout](LOCAL_TOOLING.md#worktree-layout-support), resolved
from canonical Git metadata rather than the invoking linked checkout. Agent OS sibling runtime output and
Compose scratch go in the selected sibling runtime, not in canonical `.runs/` or through a symlink to main.
Existing registrations and pinned state stay in place. Run evidence, handoffs, locks and independent reports
remain in canonical `.runs/`.

Allocate unique run IDs rather than overwriting another run. Do not create loose logs, root-level task/date
folders, a separate `land/` category, or a new tool-named top-level directory. A directory need not exist until
it has a real consumer. The base worktree owns canonical Review/QA locations; Engineer may read its TASK's
reports but only their independent owners publish them.

Resolve the base from the registered Git worktrees, not from a TASK number alone. For Build or Sync use the
ledger directory's `<run>` for the matching TASK handoffs. Give each attempt its own entry or file in that run;
retain the exact commit and Review/QA references in the ledger. Resume with those recorded paths, even after
source retirement. A surviving link grants read access only within existing authority, not disposal rights.
Maintenance follows the same rule: task-specific delivery/cleanup evidence in its TASK run, and genuinely
cross-task handoffs in `handoffs/<scope>/`. Keep private Compose configuration and application output at the
pinned runtime location, not alongside these receipts. Retain older paths for reading, not for new writes.

Retain active build runs/locks and evidence still required by current independent roles or an active issue.
After necessary outcomes reach the existing TASK/PR, retire task-owned temporary logs, sessions, fixtures, generated
source copies and cleanup's own files, including failed/cancelled runs no longer needed. Do not automatically
archive them or create permanent source copies. Preserve existing historical evidence explicitly excluded by the
TASK, credentials, unique work, active consumers and shared/unknown/durable data. Status alone is not proof.

Use the one [resource procedure](RESOURCE_LIFECYCLE.md) on success, failure and cancellation. Compose owns native
resources. Keep the [interrupted-teardown recovery record](LOCAL_TOOLING.md#resume-interrupted-agent-os-cleanup)
in its separate private store, not beside logs or generated configuration. It is removed after verified cleanup,
not archived by run. Independent role owners publish their own
reports; keep those bytes while still needed, then retain the necessary verdict/outcome in existing TASK/PR rather
than a mandatory local archive. Genuine preservation needs a verified specific destination, not full-source-copy
ceremony. Narrow holds do not block independent effects. No tracked cleanup-certification commit loop.

## Inventory and recover historical Agent OS runs

Start with the [shared run cleanup command](RUN_CLEANUP.md). From main or a registered worktree,
run `fight-run-cleanup -C "$checkout" inventory`, where `checkout` is its exact absolute path. The command reads
canonical main. Save the inventory and diagnostics privately, outside any proposed selection. A successful empty
list means no immediate entries were observed. A failed command, unreadable source or unresolved owner is not
an empty inventory. Do not read transcript bodies or hash opaque historical evidence to decide ownership.

Use the top-level inventory and the relevant writer and reader references, not a recursive search of private
run contents. Keep a local row for each entry with its disposition, owner, reason and unresolved reference.
Start with old Land receipts and tool scratch, but leave the original path in place if a reader still needs it
or the owner cannot account for it:

| Evidence | Who resolves the hold and where to look |
|---|---|
| Standalone Land receipts | The original Land owner checks the owning TASK and existing PR references. Older records may cite `.runs/land/`; current TASK receipts belong in `tasks/<TASK-ID>/runs/`. Do not rewrite old citations or treat a missing old endpoint as proof of retirement. |
| Old tool scratch and loose output | The tool or original run owner checks the documented writer, inputs, consumers and whether the entry is the only copy. The repository maintainer locates the owner when it is not known. Age, a cache-like name or a closed TASK is not enough. |
| Build and Sync recovery | The coordinator opens the exact existing `.runs/build/<TASK-ID>/<run>/` ledger and follows the recorded TASK run and independent report references. Preserve the shared roots and locks; do not pick a run by directory date or move a lock to clear it. |
| Audit history | The audit evidence owner follows the [run inventory contract](https://github.com/johnnickell/fight-agent-os/blob/dc7cd25cfbc5d461e19ae0efcb24b7b8f1063aca/harness/pi/RUN_INVENTORY.md). Keep the fixed Build/Sync receipt and session locators it depends on. A scoped audit is separate from a cleanup inventory; do not run its transcript reader as part of cleanup. |
| Local domains and runtime | The original [local-domain supplier](LOCAL_DOMAINS.md#retire-a-worktree-binding) and runtime owner match the exact saved proof to the registry and registered checkout. Old `.runs/local-domain/` evidence is not the live registry. Do not move runtime locators, registration roots or legacy Compose state with this command; use the [runtime retirement procedure](RESOURCE_LIFECYCLE.md#retire-runtime-then-finish-the-task) for those effects. |
| Independent reports, handoffs and archives | Review, QA, the handoff author and the archive owner preserve their exact evidence and references at their current paths. The command protects the shared roots. |

Use `keep` for evidence that must stay put and `unresolved` when the owner, visibility or references are not
qualified. `relocate` means a retained entry can move to a verified locator; `retire` means it can be parked
reversibly out of its working path. Neither is permission to move it. If nothing qualifies or the operator has
not selected an exact inactive batch and effect, stop after inventory. Report the counts and hold owners
without disclosing paths, manifests, receipt contents or private locators.

For a separately authorized batch, follow the installed guide's exact committed-rule, preview, digest and
apply steps. The owner must be able to keep the selection inactive and account for readers and references.
No locator, permission adjustment or compatibility link should be invented to get past a hold. Keep the private
manifest outside both selected endpoints. In a fresh session, use the same canonical Git checkout, exact batch
and reviewed digest: `inspect` first, then `resolve` for a declared old reference. Open the returned target
within the existing access boundary. If interrupted, resume only with the original manifest and digest, or use
`undo` for the verified inverse. Leave collisions, changed or unverifiable endpoints in place for the original
owner. Repeat inventory, verify exclusions, and distinguish completed timings from blocked attempts. This does
not change routine Land and is not a worktree retirement, purge or hosted import procedure.

See the [Agent OS pilot result](../../planning/tasks/00752-TASK.md#completion-notes) for a worked outcome without
real historical moves.

## Relocation and verification

Keep the manifest outside the retired source with checkout identity, old/new paths, SHA-256 digests and
exclusions. Review the dry run; check actual ownership, processes, mounts, symlinks, collisions and source
identity before applying a move. Compare digests afterward. Unknown live ownership stops the affected move.
Never force-unmount, prune, overwrite or delete another owner's data to complete cleanup.

Repair present-tense navigation in Planning, docs, instructions and scripts. Preserve historical commands,
original signed receipt paths and source identities; add a current locator/relocation record rather than
rewriting history. Audit Markdown links/anchors and code-span/plain-text/absolute paths, including archived
Planning and Wayfinder records. Classify templates, remote URLs and missing evidence honestly. Review and QA
independently check intended targets against the manifest; a passing Planning validator is not sufficient.

TASK-00157's original inventory remains under `.runs/tasks/TASK-00157/`. The October 9 archive batch remains
`.runs/archive/2026-10-09-task-00157/`. October 14 consolidation and runtime-path repair are separately retained
under `.runs/archive/20261014T220249Z-root-consolidation/` and
`.runs/archive/20261014T223441Z-layout-repair/`. Their local manifests resolve relocated historical citations;
original independent reports and historical results were not rewritten. Earlier archive/retention claims in
Planning remain historical, not a declaration that those original paths still exist. All this evidence is
checkout-local; unavailable historical receipts are not reconstructed or counted as present.
