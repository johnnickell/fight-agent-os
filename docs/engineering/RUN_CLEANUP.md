# Inspect and recover historical run cleanup

Use `fight-run-cleanup` from the [shared project tools](PROJECT_ENVIRONMENTS.md). It
requires Python 3.11+, Git, and a normal user account. Inventory and `--help` work without Docker or `lsof`.
This is local maintenance, not part of Land. The command never deletes data, moves registered source,
opens transcript bodies for analysis, changes Git, or touches another repository. Keep its output and
recovery files private.

Before running the command, unset `GIT_LITERAL_PATHSPECS`, `GIT_GLOB_PATHSPECS`,
`GIT_NOGLOB_PATHSPECS` and `GIT_ICASE_PATHSPECS` if present, even if set to `0`.
The command refuses these overrides so Git can check both the index and commit for tracked paths,
including names that differ only in case.

## Start with inventory

```sh
fight-run-cleanup -C /absolute/registered/checkout
```

From main or a linked checkout, Git identifies the same canonical main and its `.runs/`. Inventory
lists only immediate entries, their types, the project owner's disposition and reason, and any declared
lock and historical-reference paths. No rule means `unresolved`; no `.runs/` means an empty list. A
rule is not a live consumer result or approval. The command looks for live consumers at move time,
not during this read-only inventory. An unresolved entry needs the responsible maintainer, not an age
cutoff, branch state, or TASK status. Shared roots such as `build`, `tasks`, `reviews`, `qa`, `archive`,
`worktrees` and `handoffs` stay in place even if someone proposes a rule for the whole root.

## Adopt project rules before selecting effects

A maintainer can commit `.config/fight-run-cleanup.json` in the consuming repository. The command
requires the file in canonical main to match `HEAD`. No provider-wide rules grant effects. Each key
names one exact top-level entry, not a pattern or a nested run. Example for a disposable fixture:

```json
{
  "old-demo": {
    "owner": "Demo maintainer",
    "reason": "Disposable demo, exclusively owned; the guide lookup below is its only retained reference",
    "action": "relocate",
    "locks": [".runs/build/demo.lock"],
    "references": ["notes.txt"]
  }
}
```

Use `keep`, `unresolved`, `relocate` or `retire`. `locks` are exact, main-relative owner lock paths;
`references` are exact paths inside the entry (`.` means the entry itself). Use empty lists only when
the owner has established that none exist. Use portable names made of ASCII letters, digits, dots,
underscores and hyphens for rule paths, with no `.` or `..` components. Keep secrets and
private historical paths out of tracked rules. If documenting the references would expose them, or an
old reader cannot use the verified mapping, keep the original entry where it is. Audit the relevant
writer and reader documentation first, including historical citations. Do not sweep transcript bodies
for references. A selected entry must be exclusively owned non-transcript data. The snapshot hashes
regular file bytes without interpreting them and refuses common session/transcript paths. Do not select
private or opaque material when you cannot qualify its contents and custody.

## Preview and review an exact selection

The owner must stop writers, confirm exclusive control of the paths, and account for other OS users,
Docker engines/VMs, mount namespaces and remote or offline consumers. A missing handle is not proof of
inactivity. Use a local filesystem with a private mode `0700` `.runs/` and a new, private mode `0700`
batch directory under `.runs/handoffs/`. Both must be ignored by Git. Do not relax ownership, ACLs or
filesystem protections to pass a check. Do not use the following batch name for unrelated work.

```sh
main=/absolute/canonical/main
batch=demo-cleanup
home_for_batch="$main/.runs/handoffs/$batch"
# In a disposable repository with a private .runs/ and an existing handoffs directory:
mkdir -m 700 "$home_for_batch"
(umask 077; fight-run-cleanup -C "$main" plan "$batch" relocate old-demo > "$home_for_batch/plan.json")
```

Read `plan.json` privately. It includes both paths, the operation and owner, exact references, excluded
entries, and the selected data's identity, modes, hashes and empty directories. Copy the SHA-256
printed separately to standard error **after reviewing the bytes**. A failed preview does not produce
an approved plan. Relocation and retirement use the same exclusive, reversible rename to the exact
private `parked-<name>` path in the batch. Relocation uses that destination as the new locator;
retirement keeps a reversible copy out of the working path, not a purge. Review the intended use and
mapping before either operation. The digest confirms these exact plan bytes; it does not confer
permission or validate the owner's assertions.

## Apply, inspect and undo

```sh
# Set sha to the exact reviewed SHA-256 first.
fight-run-cleanup -C "$main" apply "$batch" "$sha"
fight-run-cleanup -C "$main" inspect "$batch" "$sha"
fight-run-cleanup -C "$main" resolve "$batch" "$sha" "$main/.runs/old-demo/notes.txt"
fight-run-cleanup -C "$main" undo "$batch" "$sha"
```

Apply and undo serialize this command per repository and recheck ownership, owner locks, Git
registrations, Docker binds (including stopped containers), visible host open handles, current
bytes/permissions and destination vacancy for each move. On a trusted local Unix-socket Docker engine
on Linux or local OrbStack on macOS, the command checks each bind's configured path and current
filesystem relationships against both the original and parked locations. A resolvable alias is allowed
only when both paths are demonstrably separate. A mount into or over either location holds the move.
Unreadable or ambiguous paths and unresolved running binds hold it too. A stopped missing bind may
pass only when its readable, unaliased ancestry proves separation. Docker cannot reveal an old mount
retained after a hidden host path change. Stop affected containers before relocating their mounts;
the command does not stop peers. This is not a policy for hosted or multi-tenant engines.

Effects need native `lsof`, readable views, and an exclusive no-replace rename. Linux also needs
`lsattr` for filesystem-flag checks. Incomplete checks, unknown volume backing, a consumer, aliased
evidence, hard links in evidence, unresolved locks, special files or a collision hold the affected
evidence. Both directions check consumers again after
refreshing project state, hashing the selection and saving the manifest if needed. After that scan,
they recheck the committed rules, whether Git tracks either endpoint, and any overlap with a Git
registration. They also check for late file changes and owner locks without rehashing. These are
separate point-in-time observations, not an atomic check or a freeze. A Git change, consumer or
writer can still arrive after its last check. Do not apply or undo if the owner cannot keep the
selection quiescent.

Before the first rename, the command saves the reviewed bytes as `manifest.json` in the batch. Leave
it there. After an interruption, `inspect` compares both endpoints: `pending` means the exact original
is still in place, `parked` means the exact destination matches, and `held` means the command cannot
qualify progress. Repeat `apply` with the original digest to resume; already parked entries are not
moved again. `undo` checks and restores parked entries and is also repeatable. Neither direction
overwrites or repairs a mismatch. If interrupted before `manifest.json` appears, no move started;
leave any unpublished `manifest.new` in place for the owner and preview in a new batch after checking
the original endpoints. If both or neither endpoint exists, or ownership rules have changed, stop and
reconcile the evidence with the original owner. Do not edit the manifest to force recovery.

`resolve` takes the exact original absolute reference and returns the current path only if the manifest
names it and its endpoint still matches. It creates no symlink and does not change the old citation.
Readers must use this lookup or a separately reviewed locator with the verified mapping; otherwise the
source should not move. Keep the manifest as long as the mapping or recovery is needed. Separate
milliseconds for inventory, snapshots, host checks, Docker checks and renames are printed to standard
error when measured; a held or interrupted attempt is not a completed timing sample.

See the [pilot procedure](https://github.com/johnnickell/fight-agent-os/blob/develop/planning/tasks/00725-TASK.md#pilot-procedure),
[scratch ownership rules](https://github.com/johnnickell/fight-agent-os/blob/develop/docs/engineering/SCRATCH.md#relocation-and-verification), and
[local resource lifecycle](https://github.com/johnnickell/fight-agent-os/blob/develop/docs/engineering/RESOURCE_LIFECYCLE.md)
in the canonical Agent OS repository for the wider boundary.

The [native bind probe](../../scripts/qualify-run-cleanup-bind-alias.py) takes the installed command path,
private scratch and a locally available image. Run it only with authorization for its live and simulated
Docker bind cases.
