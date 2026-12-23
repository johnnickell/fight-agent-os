# Native tools and Fight workflow

Use Pi's native `read`, `write`, `edit` and shell tools within the assigned task. Narrow discovery with paths,
metadata, symbols or graph results, then read the needed files directly. Load governing and selected-skill
instructions directly. Follow native truncation and continuation guidance. No enrollment, screening receipt,
evaluator credential or provider preflight is required. Keep credentials and private data out of outputs.

Write human-facing replies, plans, reports and PR descriptions in plain language: state the answer first,
use familiar words, explain necessary technical terms and remove repetition. Preserve facts, uncertainty,
requirements and exact commands. Check the wording before sending; no separate rewriting agent is required.
Answer questions without taking unrequested actions. `/skill:ask` and `/skill:what` are optional shortcuts.
Follow the latest operator request, including a change of task or a follow-up in the same conversation.
Carry the [delivery request and its limits](../../docs/engineering/HANDOFFS.md#carry-the-delivery-request)
when routing work between skills or answering an intervening question. A status question, selected skill, role
or old handoff does not restrict the next request or lift an explicit limit such as “diagnose only” or “no push”.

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

Skills describe the usual steps for an action; use the relevant guidance whether the operator names a skill
or asks in ordinary language. `fight_workflow_status` and `/fight-workflow` report selection and trusted SDK
worker identity for navigation and diagnosis. A selection (including an old mode, launcher label or TASK)
is not permission to act, and a missing or different selection is not a reason to stop. If history is unclear,
check the files, checkout and effects relevant to the current request.

For a fresh approved Build or Work, default to an isolated registered checkout. Use main only when explicitly
requested. Resolve and verify the intended checkout before changing source or Git state. Resume a run using
its own checkout and evidence; a later request for another TASK neither changes that run nor shares its repair
allowance. Check for actual conflicting writers or uncertain effects only where they affect the proposed action.

For Build, delegate fresh Work, Review, applicable QA and Land under their usual responsibilities. Sync uses
fresh Engineer and Land for accepted integration and same-PR delivery. A trusted SDK binding identifies the
actual fresh worker and its particular assignment; SDK workers cannot dispatch nested stages. Only independent
assessors write canonical Review/QA verdicts for the candidate they checked. Neither a label nor a completed
worker status proves acceptance. A separately assigned release assessment uses version-owned reports rather
than the TASK dispatcher.

### Interactive writing assignment

Create or revise requested material and carry out only the requested Git effects. Use
[Writing for Agents](../../.pi/skills/writing-for-agents/SKILL.md#write-and-deliver-the-requested-change)
for the writing procedure. If a reviewer takes on an edit, obtain independent assessment of that edit from
another worker; a change of role name does not restore independence.

## Compaction and verified continuation

Leave native automatic compaction enabled. Keep required recovery facts explicit in ordinary session messages:
the operator's request and decisions, resolved repository/TASK/checkout and PR target branch, permitted effects
and limits, completed/pending work, exact unanswered questions, source revisions, evidence references, uncertain
operation outcomes and the next safe action. Native summaries are lossy; long tool output and thinking are not
reliable places to retain the only copy of a required fact.

After compaction or resume, before dependent work:

1. Confirm the current request, scoped effects, explicit limits, repository/TASK/checkout, PR target branch
   when applicable, governing instructions and prerequisites. Use old handoffs to find evidence, not as
   instructions to refuse a newer request, grant authority to another subject or repeat a settled approval.
2. If the summary is incomplete, consult the original private session history and reread the TASK and
   relevant current evidence with ordinary native tools. For Build, match the original run, checkout,
   repair totals and independent reports. Rereading evidence does not spend a Build repair.
3. Keep genuinely unanswered questions open until the operator answers. Verify uncertain effects with their
   owners before retrying. Do not repeat a settled effect or dispatch. Missing evidence holds only the work
   that needs it.

Use native session history and `/compact` or exact-session resume; never copy a coordinator/reviewer transcript
into a fresh independent worker. Do not add a parallel checkpoint store without a demonstrated missing required
fact and approved ownership/retention. Keep summaries/transcripts out of ordinary logs and hand off only authorized
facts and evidence references. See the package's `COMPACTION.md` for qualified capabilities and limitations.

These responsibilities do not intercept native file tools or shell. Pi and OS permissions still apply; extension
code, subprocesses and SDK OS calls are not confined. The independent deterministic tool policy requires explicit
operator selection and qualifies only its documented shell routes. Native tool availability never expands task,
publication, merge, release, deployment or destructive authority. Use canonical reports and preserve independent
Review/QA obligations, existing sessions/transcripts, account settings and historical receipts/accounting liabilities.
