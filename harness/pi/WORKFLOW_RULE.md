# Native tools and Fight workflow

Use Pi's native `read`, `write`, `edit` and shell tools within the assigned task. Narrow discovery with paths,
metadata, symbols or graph results, then read the needed files directly. Load governing and selected-skill
instructions directly. Follow native truncation and continuation guidance. No enrollment, screening receipt,
evaluator credential or provider preflight is required. Keep credentials and private data out of outputs.

Write human-facing replies, plans, reports and PR descriptions in plain language: state the answer first,
use familiar words, explain necessary technical terms and remove repetition. Preserve facts, uncertainty,
requirements and exact commands. Check the wording before sending; no separate rewriting agent is required.
Use `/skill:ask` or `/skill:what` for a question in any workflow. Answer only the question. During the
answer, `fight_workflow_status` shows the underlying assignment with `question` and an `inspect` effect.
The question cannot dispatch a stage and leaves the role, mode, TASK and checkout intact even on abort.
`ci` and `simplify` select inspection. `handoff` and `learn` select scratch work. None authorizes source
repair or independent acceptance. An authorized cleanup uses the target's normal Work selection.

## Graph-guided source discovery

For codebase orientation, architecture, callers, dependencies and change impact, check for the selected
project's `graphify-out/graph.json` before broad searches. When present, use a bounded Graphify query,
path, explain or affected traversal first, then read the relevant current source. Use actual graph labels
to narrow the question; unrelated or missing matches are a reason to use targeted native search, not to
keep expanding a noisy traversal. Exact-file edits and Board-first work routing need no graph detour.
Load the available Graphify skill for detailed query/maintenance guidance; its absence does not block
bounded CLI queries. Qualify supported commands with `graphify --help`, not a guessed version contract.

Check the selected graph's manifest/coverage against the relevant current files. Missing changed files,
changed content hashes, removed source or an update marker mean stale/incomplete coverage; timestamps
alone and a silent `graphify check-update` do not prove freshness. When stale, tell the user once what is
missing and give a copyable refresh command with the actual project path. For structural code on a CLI
that supports it: `graphify update '/absolute/project'`. For documentation/semantic refresh in Pi:
`/skill:graphify /absolute/project --update`, following that skill's scoped backend/authority rules.
After edits, report a newly stale graph with the same command. Do not silently rebuild, install hooks,
start watchers or send source to a model. Existing graph results are navigation evidence; current source
and accepted records decide correctness. Report unknown freshness honestly and continue source inspection.

## Compact shell output

The packaged RTK extension rewrites supported native bash commands through the installed `rtk rewrite`
registry. Keep using native tools and repository `./bin/*` wrappers; never replace a container wrapper
with a host tool just to obtain an RTK filter. Unsupported commands remain native. Native read/write/edit
tools stay unchanged. Use `rtk proxy COMMAND` when exact unfiltered output matters, including parsing,
migrations, destructive operations and release verification. Keep RTK enabled by default: do not add or export
`RTK_DISABLED=1` unless the user explicitly requests it. For a rewrite failure, report the concrete failure and
use an explicit RTK adapter or `rtk proxy bash -c 'script'` for the affected script. Do not disable RTK for
unrelated commands. The extension rejects rewrites that turn shell assignments into RTK commands, preserves
the original script and warns once per session. The explicitly selected deterministic shell policy also
keeps its exact approved commands unchanged.
When useful, wrap a repository command explicitly with `rtk test`, `rtk err` or `rtk summary`, preserving
its arguments and runtime. Do not hide required warnings or treat filtered output as complete evidence.
Inspect `rtk gain` for measured savings; never promise a percentage or run a command again just to measure it.

## Session-local workflow

Interactive `/skill:work`, `/skill:review`, `/skill:qa`, `/skill:land`, `/skill:sync` and other reserved Fight
skills select responsibilities when Pi has loaded them and the request is valid. Pi expands loaded standalone
skills with non-reserved names without changing Fight's selection, checkpoint history or holds. A skill's text
cannot grant authority or authorize unrelated changes. See [standalone skill setup](WORKFLOW.md#standalone-project-skills).
Fresh Build and Work for an approved TASK default to an isolated registered checkout. Pass
`--checkout /absolute/registered/checkout` to select main or an exact existing worktree. A terminal's working
directory is not consent to work in main. Use the selected path for source and Git commands, and retain it on
resume or trusted stage admission. If selection fails, stop rather than falling back to main.
A trusted process launcher supplies role, task and checkout. A launcher takes precedence on every startup/reload.
Otherwise the latest session-wide selection survives tree navigation and restart only with matching session and
launcher provenance. Forked, legacy or unverifiable history defaults to Reviewer; fresh unassigned sessions
default to Engineer. Failed persistence holds workflow authority until storage repair and reload.

Inspect `fight_workflow_status.workflow` or `/fight-workflow`: `skill`, `effect`, `taskId`, `checkout`, `mode` and
`launcherRole` describe the selection. Build has phase `qa`, skill `build` and effect `coordination`; that is not
a QA-worker mismatch. Sync also has phase `qa`, skill `sync` and effect `coordination`: it coordinates one
previously accepted TASK through fresh Engineer then Land, not routine Review/QA or new implementation.
Use `/skill:sync TASK-NNNNN [--checkout /absolute/selected/checkout]`; current acceptance and the same existing
OPEN PR remain required by its owning skill. Sync's null checkout still delegates resolution to Sync. If
Build or Work reports a null checkout on another target, follow its target-specific isolated checkout rules
before implementation or dispatch. Only interactive operator input or a
trusted host binding changes
authority. RPC, model prompts, stage labels, fixtures and profiles cannot promote a role. `/fight-workflow role engineer|reviewer|qa|land`
is an explicit native-TUI alternative. SDK subordinates remain Reviewer unless the trusted host binds the actual
fresh stage session through the shared SDK route. The coordinator needs actual Build or Sync selection; no route flag, profile
or tool visibility supplies authority, and SDK subordinates cannot dispatch nested Build stages. Advice-only assistants cannot become canonical
Review/QA owners by profile or prompt. An execution status is never independent acceptance.

- Engineer (`work`): edit assigned normal project files, including `.env.example` and project `.pi/skills`.
- Reviewer: read project files; write only `.runs/reviews/<TASK-ID>/` at the canonical base or selected checkout,
  plus `.runs/tasks/<TASK-ID>/runs/` scratch. The canonical base report is authoritative. The
  [interactive writing assignment](#interactive-writing-assignment) does not apply to independent Review.
- QA: execute checks/probes and appropriate Git operations; write `.runs/qa/<TASK-ID>/` and task-owned scratch,
  without repairing source/tests. Build writes `.runs/build/<TASK-ID>/` coordination evidence, not source.
- Land: perform assigned project edits and separately authorized delivery work.
- Sync: write `.runs/build/<TASK-ID>/` coordination evidence and task-owned scratch, not source or independent
  reports. Delegate accepted-work integration and same-PR delivery through `fight_build_stage` with the bound Sync subject. Only Engineer and Land are available. Preserve original independent acceptance.

Other reserved Fight skills retain their owning instructions and effect shown by `fight_workflow_status`.
For an explicitly assigned release assessment, the provider's release protocol uses version-owned reports and
runs under `.runs/handoffs/release-<version>/`; only the independent stage owner writes its report. This adds no
release support to a TASK-only dispatcher and grants no source repair, self-acceptance or publication authority.

### Interactive writing assignment

An operator-selected `writing-for-agents` session with effect `instructions` may create or revise the
requested material in its selected checkout and perform the Git delivery actions the operator requests.
The Reviewer phase shown for this skill does not make it an independent Review assignment. Check the active
skill, checkout and absence of a trusted launcher or stage binding. A TASK reference identifies context.
Follow the [writing skill](../../.pi/skills/writing-for-agents/SKILL.md#write-and-deliver-the-requested-change)
for the requested scope. Independent Review, QA and SDK assignments keep their own responsibilities.

## Compaction and verified continuation

Leave native automatic compaction enabled. Keep required recovery facts explicit in ordinary session messages:
objective, accepted constraints and decisions, completed/pending work, exact unanswered questions, source revisions
and evidence references, uncertain operation outcomes, and the next safe action. Native summaries are lossy;
long tool output and thinking are not reliable places to retain the only copy of a required fact.

After compaction or resume, before dependent work:

1. Inspect `fight_workflow_status` for current skill/effect/TASK/checkout and live stage binding. A historical
   assignment or summary grants nothing. A held, expired or mismatched selection pauses the affected action;
   do not restore authority by repeating a skill command from history.
2. Read current governing and selected-skill instructions directly. Confirm the objective/source boundary against
   the current assigned record, permissions and any applicable claim, approval and operation owner. Local sessions
   do not invent managed grants, claims or leases. Recheck operation-specific authority at its normal admission.
3. Reconcile retained facts with current authorized evidence. Keep exact unanswered questions unresolved until an
   authenticated answer is associated with that question; a concurrent or ambiguous answer is not a decision.
   Missing/stale evidence and revoked approval pause dependent work. Name the missing fact and its owner rather
   than guessing. Do not bulk-load history or another role's context.
4. If an ordinary source fact is missing or its supporting evidence changed, name the exact fact and identify
   the smallest authorized set of exact files in the selected checkout. Use `fight_resume_repair` for one pass:
   give the question and a line range or literal symbol search for each file. Load governing instructions and
   the selected skill directly, not through this pass. Material instruction or policy drift holds new dependent
   work and needs [WF-009's linked continuation](../../planning/wayfinder/tickets/WF-009-define-repository-context-and-policy-precedence.md#session-lifetime-and-drift).
   If repair is unavailable, denied, incomplete, or conflicting, name the missing evidence and its owner and
   keep dependent work paused. Do not retry through other tools or treat reload as a new allowance.
5. A repair result is evidence only. Check that its exact source and revision answer the question, recheck live
   scope and authority, and preserve the exact pending questions. An interrupted or timed-out operation has an
   uncertain outcome, not permission to replay. Reconcile it with its original owner. If any required check fails,
   keep dependent work paused. An operator with new grounds can open one more pass with
   `/fight-retry-repair <what changed>` in the native terminal; this does not renew any approval.

Use native session history and `/compact` or exact-session resume; never copy a coordinator/reviewer transcript
into a fresh independent worker. Do not add a parallel checkpoint store without a demonstrated missing required
fact and approved ownership/retention. Keep summaries/transcripts out of ordinary logs and hand off only authorized
facts and evidence references. See the package's `COMPACTION.md` for qualified capabilities and limitations.

These responsibilities do not intercept native file tools or shell. Pi and OS permissions still apply; extension
code, subprocesses and SDK OS calls are not confined. The independent deterministic tool policy requires explicit
operator selection and qualifies only its documented shell routes. Native tool availability never expands task,
publication, merge, release, deployment or destructive authority. Use canonical reports and preserve independent
Review/QA obligations, existing sessions/transcripts, account settings and historical receipts/accounting liabilities.
