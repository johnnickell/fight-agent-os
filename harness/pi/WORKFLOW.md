# Native workflow and Jev retirement

TASK-00586 retires the local evaluator integration under the
[approved amendment](../../planning/epics/00006-EPIC.md#approved-native-pi-compaction-and-jev-retirement--2026-11-05).
Ordinary parents and SDK Build and Sync children use native Pi tools. Startup never loads evaluator enrollment,
connection, cache, spend, locks or pending-liability files and never resolves evaluator credentials or sends
Decisions requests. No screening-specific command, tool, flag, diagnostic relay or preflight remains.

## Surviving consumers

| Consumer | Current supplier and boundary |
|---|---|
| Interactive selection, session-wide restore, selected checkout and role status | `src/workflow-extension.ts` and `src/workflow/access.mjs`; existing `fight-workflow-role-v1/v2/v3` entries remain readable |
| SDK stage initialized admission | `src/build/authority.mjs`, `src/build/stages.mjs` and the workflow extension; actual fresh SessionManager, role/effects, model/thinking, context, canonical report scope and registered checkout remain required. [TASK-00561's staged contract](../../planning/tasks/00561-TASK.md#approved-staged-qualification--2026-11-07) requires bootstrap Review/native QA before final cutover, fresh final Review/QA before authorized Land, and actual Land as delivery evidence |
| Supported ordinary SDK subordinates | Bundled engine child context marks real child sessions; they ignore process launcher variables and cannot promote themselves through prompts |
| Fresh Build and Work checkout | For an approved Agent OS TASK, native Pi selects a registered isolated checkout before fresh Build or Work starts unless the operator passes `--checkout /absolute/registered/checkout`. The saved selection does not change the terminal's working directory. Resume and trusted stage intake retain their existing checkout. |
| Build dispatch | `fight_build_stage` is the sole SDK route for Work/independent Review/applicable QA/authorized Land. Each dispatch checks the requested run, registered checkout and engine capabilities without consulting the displayed selection. SDK workers cannot coordinate nested stages. No selector flag or process fallback |
| Explicit Sync stages | Use `fight_build_stage` for fresh accepted-work Engineer and same-PR Land under the [Sync protocol](../../.pi/skills/sync/SKILL.md#sdk-request-and-recovery). |
| Native session custody/identity and passive observation | Existing observation/custodian and Herdr modules, unchanged authority; no evaluator gate, registry or scheduler replacement |
| Grouped TUI usage/status footer | `src/status-footer.ts`, now installed by the workflow extension; historical transcript tool usage remains counted |
| Opt-in deterministic shell policy | `src/tool-policy-extension.ts` and `src/tool-policy/`; no enrollment supplier or workflow filesystem adapter; native read/write/edit stay native |
| Herdr executable startup | Exact `fight-workflow` resource-owner check replaces the retired command checks; native observer/opener ownership remains |
| Shared OpenRouter provider settings | Pi owns them. Retirement neither reads nor mutates account/provider configuration |

No live runtime caller of the evaluator event bus or file-discovery/admission services remains. Their source,
declarations, setup UI, bootstrap and owning tests are removed, not hidden behind a disabled registration.
The former `file_locate` receipt-oriented helper has no independent consumer; use native bounded reads/search.
No evaluator-only npm dependency existed: the two declared runtime dependencies belong to the bundled engine
and remain. The portable [workflow rule](WORKFLOW_RULE.md) replaces active screening instructions.

Unimplemented Jev-specific plans (typed MCP judgments, semantic assessment/ranking and memory retrieval) are
not live suppliers and are not delivered by native tools. They retain the amendment's explicit supplier-decision
hold. Historical planning approvals and usage receipts are preserved, not reinterpreted as active integration.

For current stage dispatch and recovery, see [Build outcomes and recovery](SUBAGENTS.md#outcomes-reports-and-recovery).
The [historical runtime view](../../docs/engineering/native-workflow/README.md) records the earlier SDK migration.

## Standalone project skills

Start `pi` from the project root and approve native project trust if prompted, after reviewing the project
resources Pi will load. Put each project skill in `.pi/skills/<name>/SKILL.md`, with matching `name` and a
`description` in YAML frontmatter. For nickell-jobs, start Pi from the `nickell-jobs` root and use:

| Skill file (relative to the project root) | Interactive Pi command |
|---|---|
| `.pi/skills/job-search-workspace/SKILL.md` | `/skill:job-search-workspace` |
| `.pi/skills/payroll-leads/SKILL.md` | `/skill:payroll-leads` |
| `.pi/skills/screened-opportunities/SKILL.md` | `/skill:screened-opportunities` |

No Fight settings, planning records, or special frontmatter are needed for these commands. If Pi does not
list a skill, check project trust, the file's frontmatter and Pi's resource diagnostics, then `/reload`.
Pi reports collisions and decides which resource wins; use distinct names. Fight still validates reserved
names such as `work` and `sync`, regardless of which resource Pi loads for them.

Standalone skills do not change Fight's displayed selection. Project trust lets Pi load a skill; the operator's
request and the project's rules determine what to do next. Follow the relevant engineering procedure without
requiring a second command for an already requested action.

## Retained state

Do **not** delete or rewrite `~/Library/Application Support/Fight Agent OS/jev/`. It may contain connection/file
policies, enrollment, legacy and monthly/session ledgers, reservations, pending records, locks, finite test grants,
caches and historical receipts. All are inert to this candidate; unresolved liabilities remain unresolved, not zero.
No reconciliation, refund, migration or budget reset follows from retirement. A future authorized accounting
operation needs the original evidence and an independently verified billing outcome, not startup cleanup.

Existing native/RPC session files, transcript branches, role checkpoints and recorded tool usage remain native
Pi data. Resuming history does not replay retired evaluator tools; an explicitly requested unavailable old tool
will be unavailable, not silently mapped to a paid replacement. The candidate does not mutate active sessions,
shared installed code, trust, account settings, credentials or unrelated OpenRouter configuration.

## Safe-boundary adoption

Repository acceptance is not installed rollout. Keep existing active clients and shared package copies untouched
until the operator explicitly selects an owned update at a safe boundary. Inspect the actual package declaration,
resource filters and copied executable prefix; follow [installation and recovery](README.md#install).

1. Record the actual intended session path privately and finish/exit that owned client normally. Do not guess
   with newest/continue, fork, clone, rewrite history or signal another session.
2. Explicitly update the reviewed owned copy/declaration. Select one complete Harness identity. Retired explicit
   `jev-extension.ts` paths and filters require an operator change; no compatibility stub or automatic settings
   rewrite is supplied. Ordinary package-root discovery follows the new manifest.
3. Fully restart the intended process and resume the **same actual file** from its original checkout. Inspect
   `/session` and `/fight-workflow` when diagnosing restore. Unknown legacy selection is not a reason to
   block a request; verify the facts it depends on.
4. Verify normal authorized tools and the appropriate child path. Keep evaluator state/account settings intact.
   No enrollment conversion, evaluator setup, credential or paid readiness check is needed.

The new trusted process variables are `FIGHT_WORKFLOW_PHASE`, `FIGHT_WORKFLOW_TASK` and
`FIGHT_WORKFLOW_CHECKOUT`; retired screening launcher flags/variables grant nothing. These are trusted local
launcher hints, not tool permissions. A fresh worker gets its assignment from the actual SDK binding.
The coordinator uses the request and verified run records, not a separate session selection.
Follow the [fresh-host default runbook](SUBAGENTS.md#all-role-build-default). Active hosts retain their original
loaded implementation until deliberate safe-boundary adoption; never update/reload a live journey implicitly.
Sync uses the same engine with its own admission rules. Missing capabilities and display loss cannot select a Build fallback.

To use the new [sibling allocation default](../../docs/engineering/LOCAL_TOOLING.md#worktree-layout-support),
update the installed provider and its packaged skills at the same safe boundary. Older installed providers can
still choose the legacy path, including when reopening a merged Build. Take up the new default only for fresh
allocations. Do not restart or migrate a live journey, or change its saved checkout, reports or runtime locator.

For [canonical TASK run evidence](../../docs/engineering/SCRATCH.md#execution-categories-runs), install the
matching Harness and shared skills together: the SDK supplies the TASK run directory and binds the exact Sync
handoff path. Older copies do not read the new Sync layout; let their active runs finish on the original copy.
The new Harness can read a legacy handoff only when an old Engineer verified the exact integrated commit in
that same run. If the old attempt only recorded the pre-integration commit, finish with the original compatible
copy or verify the candidate before asking the new Harness to admit Land. Never mirror, move, or rewrite past
receipts, locks, or independent reports.

## Direct qualification

Use a fresh ignored TASK evidence directory and the installed runtime's `node_modules` as `PI_SDK_MODULES`.
Prepare a private **copied** candidate package and its dependencies explicitly, never replace a shared install.
The owning probes use isolated HOME/agent directories, no evaluator credentials and no external provider calls:

```sh
node harness/pi/tests/native/module-loading.mjs "$PI_SDK_MODULES" "$task_evidence/loading"
node harness/pi/tests/native/retirement.mjs "$PI_SDK_MODULES" "$task_evidence/retirement" "$candidate_harness"
node harness/pi/tests/native/read-policy.mjs "$PI_SDK_MODULES" "$task_evidence/policy"
node harness/pi/tests/native/native-session.mjs "$PI_SDK_MODULES" "$task_evidence/session"
node harness/pi/tests/native/native-executor.mjs "$PI_SDK_MODULES" "$task_evidence/executor"
# Exercise historical single-reviewer production using a copied pre-pair package:
node harness/pi/tests/native/build-stages.mjs "$PI_SDK_MODULES" "$task_evidence/older-stages" "$older_harness" "$candidate_harness"
node harness/pi/tests/native/build-stages.mjs "$PI_SDK_MODULES" "$task_evidence/work-refusals" "$candidate_harness" --work-refusal
```

The retirement probe covers clean and previously enrolled fixtures through the actual Pi CLI and provider Build
entry, byte-preserved retained state, selection restore and native tool effects. Controlled responses qualify
only the observed local behavior, not live-provider behavior, production publication or independent acceptance. The SDK probes
exercise fresh all-role binding, subordinate non-promotion, shared repair/pin preservation, replay/refusal,
provider failure, timeout/reload uncertainty and passive observation. The installed runtime version/capabilities, exact counts, warnings, failures and retained locators
belong in the owning TASK/handoff. `--work-refusal` runs Work and QA on the current package with a historical
single-owner Review fixture. It verifies refusal recovery, not current paired Review. For changes to Review dispatch, exercise the current private package with
disposable requests as in [TASK-00781](../../planning/tasks/00781-TASK.md#verification-and-evidence).
Independent Review/QA and rollout remain separate.

On a host with the target's PHP, local Docker and Worktrunk, run the retained-closeout journey as well:

```sh
node harness/pi/tests/native/unpublished-land.mjs "$PI_SDK_MODULES" "$task_evidence" "$candidate_harness" "$PWD"
```

Run from the selected Agent OS checkout. This probe uses real Build input, SDK Land admission, planning validation,
Git and guarded finish. The model responses, prior verdicts and GitHub effects are scripted fixtures. It starts no
app services and sends no requests to GitHub. The report records fixture commits and cleanup; it is not independent acceptance.
