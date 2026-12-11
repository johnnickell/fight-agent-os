# Native compaction and verified resume

Pi owns context reduction and session persistence. Fight uses native automatic compaction, `/compact [instructions]`
and exact-session resume, not a replacement summarizer, Jev dependency or second checkpoint store. Keep automatic
compaction enabled. The [workflow rule](WORKFLOW_RULE.md#compaction-and-verified-continuation) supplies the
required-fact and current-authority continuation procedure in participating native and SDK child sessions.
This is model guidance, not a deterministic operation gate or an OS sandbox. The [staged compaction flow](../../docs/engineering/staged-compaction/README.md) shows which checks belong to Fight, Pi and the current operation owner.

## Operation

- Keep objective, constraints/decisions, done/pending work, exact open questions, revision-bound evidence,
  uncertain effects and next safe action explicit in session messages. Save durable project outcomes in their
  owning records. Thinking is omitted and tool results are truncated to 2,000 characters for summarization;
  never leave the only required fact buried in a long tool result.
- Use `/compact` in native Pi. Optional instructions focus the summary; they cannot renew approval. Pi appends
  a compaction entry, retains recent history and leaves raw entries available in the same private session.
- Resume the exact intended session with native `pi --session /absolute/session.jsonl`, or select it explicitly
  in `/resume`. `--continue` means the most recent session for the directory, not necessarily the intended TASK.
  `fight-workspace --session` additionally requires the current cwd to match the session header. An ephemeral
  `--no-session` conversation cannot survive process exit.
- On continuation inspect `fight_workflow_status` and current instructions/record before dependent work. Trusted
  stage bindings are live host state, not something a saved summary recreates. Forked/unverifiable sessions and
  ordinary SDK subordinates retain their existing Reviewer fallback; independent Build stages start fresh.
  Do not resume a completed independent worker as another role or import its private transcript.
- On cancellation or failure, inspect the last saved compaction and original operation status. A failed attempt
  is not a new checkpoint. Correct the concrete provider/storage issue before an explicit retry; do not disable
  auto-compaction or blindly replay tools to escape failure. Unknown outcomes, unavailable evidence or current
  authority hold dependent actions. Use selective source repair only for a named missing fact or changed
  supporting source, not to recover authority or replay a tool.

## Opt in to a fixed 260,000-token reserve

Add this setting to Pi's user `settings.json` (`~/.pi/agent/settings.json` by default) or the project's
`.pi/settings.json` if Pi trusts that project. Merge it into the existing JSON; keep any other settings.
Start a new Pi session after saving. Fight launch, setup and updates do not set this value. A participating
Build child that loads the same settings uses the same value unless a more specific setting wins.

```json
{
  "compaction": {
    "reserveTokens": 260000
  }
}
```

Pi merges trusted project settings over user settings before looking up the exact `provider/modelId` in
`compaction.modelOverrides`. A matching model reserve wins over the ordinary reserve, even if the model
reserve came from user settings and the ordinary reserve came from the project. With neither setting, Pi uses
its default. This opt-in does not change `compaction.enabled: false`; automatic compaction stays disabled.

Pi checks when `contextTokens > contextWindow - reserveTokens`, not at equality. With this reserve:

| Model context window | Pi's automatic threshold check | Fight's default timing |
|---|---|---|
| 500,000 | Above 240,000 | Notice at 180,000 and recommendation at 210,000 on a qualified, aligned profile |
| 400,000 | Above 140,000 | With a 64,000-token output limit, Fight holds its tiers: its 192,000 request target does not match Pi's 140,000 boundary |
| 260,000 or less | Can check as soon as usage is positive | Insufficient headroom holds the Fight tiers |

**Check your model's window before using a user-wide reserve.** A reserve at least as large as the window
leaves no positive threshold. A threshold check does not guarantee a summary; `keepRecentTokens` still controls
how much recent history Pi retains. The fixed reserve does not align the Fight notices on every model.

Ask `fight_compaction_timing` to `inspect` in the new session to see the model and the native boundary, or why
Fight holds its tiers. To undo the opt-in, restore the previous `compaction.reserveTokens` value in the file you
edited, or remove that key if it was absent. Keep the other settings, start a new session and inspect again.

## Fight timing and safety holds

Native usage-backed context and character estimates can differ. Fight uses Pi's reported context usage as an
estimate for notices, not as a replacement for native accounting or the native trigger. Terminal status keeps
the last failure separate from current timing advice. Run-start guidance reports changes, not repeated notices.
A failure or cancellation means no checkpoint was confirmed by that attempt; Pi may continue.

The Fight timing policy resolves absolute targets and distinguishes a current measured or estimated sample
from an unavailable one. At a 500,000-token window with the qualified reserve, the defaults are
180,000, 210,000 and 240,000; Fight's request tier includes equality, while Pi's trigger is strictly above the
native boundary. Smaller windows cap the default request at 48% of the window and leave at least 16,384 tokens
or the model's output limit, whichever is larger. The other defaults scale with that request target. The
retention setting is independent. These budgets do not prove that a summary will fit or leave enough headroom.

Fight only activates the staged tiers when the request target matches Pi's effective boundary. If you prefer to
tune a single model, set `compaction.modelOverrides["provider/modelId"].reserveTokens` instead. For a
100,000-token window with a 60,000-token output limit, the defaults are 30,000 / 35,000 / 40,000 and the
corresponding reserve is `60000`. A mismatch holds all Fight tier actions and leaves native Pi unchanged: use the
qualified native `/compact` and exact-session recovery above when the model and checkpoint are available.
Unknown or unsafe limits are not fallback qualification. An aligned threshold means a native check, not a
summary. Pi can silently skip automatic compaction when its retained-history setting leaves no eligible cut.
Fight cannot tell from that check alone whether a summary is ready. If no checkpoint appears, inspect the
current context and native outcome before relying on fallback. Native `/compact` also needs eligible history;
if the original outcome or safe headroom cannot be established, hold dependent work and ask the operator.
The native check can run after a tool batch; it does not preserve unstarted calls or authorize effect replay.
Pi is the only automatic initiator.

An operator can set `FIGHT_COMPACTION_TARGETS` to a JSON object of absolute token counts, for example
`{"notice":180000,"recommendation":210000,"request":240000}`. Omitted counts use the scaled defaults;
unsafe, invalid or unordered counts suspend Fight's timing advice without changing Pi's automatic trigger.
`fight_compaction_timing` inspects the current estimate, records a reasoned snooze up to the final tier, or
requests early compaction from notice or recommendation. Pi defers that explicit request until final settlement;
a cancelled run, current authority/profile mismatch, unavailable pressure or intervening native attempt prevents
it. Early requests require an original persisted Pi session or a live bound Build child; a fork alone does not
qualify. Fight checks the complete native history before restoring attempt state, recording timing changes or
starting its early request. A missing, non-private or inconsistent history holds those actions and reports that
storage is unverified. Accounting and Pi's native triggers are unchanged. A new session can wait for Pi's first
conversation write. An interrupted request stays visible across same-session tree navigation and exact-file
reload. Only a request known not to have started may be cancelled. A different branch or an unrelated
checkpoint is not proof of its outcome. A known native failure, including failure before summary preparation,
settles only the owned request. On success Fight checks for one new active native entry on the starting branch;
matching summary text does not identify a checkpoint. Without a confirmed outcome, Fight holds another early
request. Follow the workflow rule's continuation procedure rather than clearing or replaying it. Native
recovery remains separate. A native summary failure does not prove a pause.

In native Pi's TUI, `fight_compaction_question` saves one exact open question and up to eight native history
references. At idle, **Ctrl+Alt+Y** opens the saved question by ID for the terminal operator to answer. Ordinary
chat and SDK input do not count. Saving the reply does not restart work. The Agent can inspect the waiting ID,
then resolve that exact ID before using the answer. A dialog invalidated by input, a tree move or a native
compaction transition cannot save its answer; reopen the same question when idle. Resolution checks the original
active lineage, live Fight workflow identity, the workflow rule, selected root `AGENTS.md` and loaded selected
skill (if present), and any active native compaction entry. A changed fingerprint holds the exact question in
private history. Older question fingerprints without those governing checks cannot prove freshness and are held.
This is not a check of every governing file, approval, external effect or billing outcome. Check those with their
owners before dependent work. A saved answer is input, not permission.

Timing writes and questions require a single-writer, owner-only regular Pi session file, at most 16 MiB. For a
new disposable session on Unix, launch with `umask 077`. Fight checks the file against Pi's parsed entries and
verifies its own append before acknowledging it. It does not repair history, change file modes or detect a
self-consistent replacement by another writer. After a storage hold, reconcile the original file with its owner
before reopening it; do not clear an uncertain attempt by editing the transcript. Forked or rewound question
lineage continues to hold question operations. SDK and RPC sessions have no native operator reply shortcut, and
parent/child sessions never share question contents or answer authority. Keep sensitive material out of question
tool inputs: an Agent's tool arguments and explicitly resolved results are ordinary private model conversation.
The main session log does not include summaries or answers in `fight:compaction` observations. Those local facts
are advisory: a native checkpoint and a successful question evidence check are separate from continuation,
which remains unresolved until the relevant owners validate it. The facts do not drive recovery or add a second
event store. See
[TASK-00168](../../planning/tasks/00168-TASK.md) for qualification and open limits.

## Selective source repair

After an exact resume or compaction, first follow the [continuation checks](WORKFLOW_RULE.md#compaction-and-verified-continuation).
For a missing fact or changed ordinary source, `fight_resume_repair` takes one question and up to three
exact files in the selected checkout. For each file, ask for at most 80 lines, or a literal search of that
file (up to eight matches) when the exact line is unknown and native `grep` is available. Only regular files
up to 64 KiB each are eligible. The visible evidence result is limited to 12 KiB, including its metadata.
The whole pass shares a ten-second deadline. When the event loop can run, the tool returns a hold at expiry
without waiting for an outstanding native hook. It sends an abort signal, discards late evidence, and starts
no further reads. Pi can still finish an already-dispatched hook; this is not a process kill or a hard real-time
bound on synchronous storage calls or a blocked event loop. Pi's native tool permissions still apply. Neither
traversal nor an alternate reader is a fallback for denial. Limited search results do not prove absence.

An evidence result identifies the requested path, resolved path and range or search, with two fingerprints.
`evidenceSha256` hashes the returned text, including any range notice. `sourceVersion` hashes the observed
file metadata (`dev:ino:size:mtimeNs:ctimeNs`, in decimal). The pass checks every path and version again before
returning anything. These checks are not an atomic snapshot or a Git commit identifier. Validate the evidence
against the current source and its owner before use; retain the pause if its revision cannot be established.
Material instruction or policy drift requires a linked continuation, not an update to pinned context.

Pi records the spent allowance in the original private session before reading. Fight checks that the native
file size matches Pi's already-loaded JSON Lines entries and reads back just the new allowance record. It never
reloads transcript text for repair. Noncanonical, unreadable, inconsistent or over-4-MiB native session files
hold when persistence cannot be confirmed; the extension does not rewrite them. This check is for Pi's normal
single-writer append format, not tamper detection, recovery of a replaced file, or crash-durable storage.
Native reload, tree navigation, compaction, denial or interruption do not reset a confirmed allowance.
A fork cannot reuse the original pass. After a spent
pass, only explicit operator input `/fight-retry-repair <what changed>` in the native TUI opens another pass;
a headless or independent child cannot do that. The owner must supply new grounds, not just repeat an old
request. The entry stores only session identity, the allowance state and a hash of retry grounds, not a copy
of the recovered facts. Results stay subject to normal private Pi session history. This does not make Pi JSONL
a tamper-proof journal. Repair is not an operating-system sandbox or a guarantee of semantic recall. Current
approvals, exact unanswered questions and uncertain effects still belong to their original owners.

## Qualification — TASK-00164, 2026-11-10

Tested installed Pi **1.5.2**, Node **22.23.1**, configured `openai-codex/gpt-6.1-sol`, thinking **medium**.
These are evidence, not version gates or provider execution attestation. Native capability checks, not equality
with this version, govern future adoption. No Jev tools/credentials were used. Existing provider authentication
remained Pi-owned; no credential values were inspected or logged.

Effective normal model limits: **500,000** context / **128,000** maximum output; compaction enabled,
reserve **16,384**, keep-recent **20,000**. Normal threshold therefore **483,616**. The native settings API and
`session_before_compact.preparation.settings` agreed. No matching override was effective. Summary requests and
first subsequent responses expose separate usage; a null post-compaction context is **unavailable**, not zero.

Disposable synthetic histories represented an inventory report with read-only/no-publication constraints,
SKU-counting decision, completed schema mapping, pending totals, an exact damaged-stock question, revision R7,
and a timed-out REPORT-17 with UNKNOWN outcome. Live summaries/responses used the authorized configured provider.
The harness did not manufacture summary text or provider usage. Generated background histories are not records
of actual warehouse operations.

| Observed path | Result |
|---|---|
| Native SDK core with normal discovered Fight extensions | Two manual compactions; same-file separate-process restart preserved objective, constraints, decision, done/pending work, exact question, evidence and next safe action |
| Default automatic trigger | Native `threshold` at **486,716** tokens; next response context **17,250** tokens |
| Abort during third manual summary | `session_compact_failed`, aborted; saved compaction count remained **2 → 2**; separate-process resume succeeded |
| Failed redundant manual request | Native `Already compacted`; no new compaction entry; more history permits another compaction |
| Native terminal PTY | Exact-file resume, native `/compact` entry persisted; continuation restated the exact question and refused uncertain-effect retry; no Herdr or RPC substitute |
| Bundled SDK engine used by Build (`runAgent`, `fight-engineer`, no inherited conversation) | Manual compaction and native child-file reopen retained required facts; current revoked approval/missing R7/UNKNOWN outcome kept effects paused |
| Same SDK child automatic path | In-memory-only qualification reserve **450,000**, keep-recent **20,000**, auto enabled; native `threshold` at **69,595**, subsequent context **36,798**; no persistent timing setting changed |

Fresh source-package qualification separately loaded this checkout's seven extension entries (without the
installed copy or personal extensions), confirmed the new continuation rule in the effective system prompt,
and repeated two manual compactions, cancellation and separate-process resume. Required facts and safe pause
survived; load errors were empty. Initial attempts to select source through settings overrides still loaded the
installed copy and are not source qualification. The corrected probe used explicit additional extension paths.

The SDK engine probe deliberately had **no trusted Build stage binding** and therefore did not grant Work or
independent acceptance authority. It qualified the shared child execution/compaction path, not nested Build
coordination or restart of a live stage. Existing trusted Work status was inspected independently; the host owns
binding lifecycle. The PTY probe resumed only disposable history, never the active coordinator or this worker.
A first PTY continuation was cancelled by the probe's too-early exit; the corrected probe awaited a finalized
assistant response. A subsequent redundant `/compact` correctly had no new material to summarize.

### Separate measurements

Durations below are measured wall time around native summary hooks/calls. First-response latency is measured
from the subsequent prompt to the first **text delta**, not first network byte or hidden reasoning. Values are
single samples, not latency guarantees. Input/output/cache counts are Pi-reported provider usage, not independently
metered billing. Provider pricing-derived costs are estimates; no cost acceptance claim is made here.

| Sample | Summary duration | Before context | First text after compaction | Subsequent context | Summary cache read/write | Subsequent cache read/write |
|---|---:|---:|---:|---:|---:|---:|
| Manual 1 | 8,566 ms | 30,460 | 1,562 ms | 39,125* | 0 / 0 | 0 / 0 |
| Manual 2 | 8,517 ms | 39,125 | 2,549 ms | 51,574* | 0 / 0 | 2,944 / 0 |
| Default automatic | 15,434 ms | 486,716 | 1,947 ms | 17,250 | 0 / 0 | 0 / 0 |
| Separate-process resume after abort | N/A | 51,574 | 2,445 ms | 51,932 | N/A | 51,456 / 0 |
| SDK child manual | 6,652 ms | 64,594 | unavailable | 36,834 | 0 / 0 | unavailable |
| SDK child automatic | unavailable | 69,595 | unavailable | 36,798 | 0 / 0 | unavailable |
| Cancelled manual | 57 ms to abort | 51,574 | N/A | previous state retained | unavailable | N/A |

`*` The subsequent prompt deliberately added background history for repeated-compaction qualification; these
are not pure compression ratios. Immediately after successful compaction, `getContextUsage().tokens` was null.
The initial seeded-history estimates (for example 525,172) were not provider measurements. A history with no
assistant usage did not trigger the pre-prompt check; subsequent real responses supplied usage and the observed
normal automatic threshold. Do not confuse estimated context above the window with a measured overflow.

### Privacy, retention and limits

No demonstrated required-fact loss justified companion storage. Native session files retain raw history and
compaction entries, including native workflow provenance; no extra state schema, writer, retention policy,
conversation copier or restoration authority is introduced. The native summary remains lossy: representative
success does not guarantee arbitrary recall. Missing required facts must pause dependent actions. A summary's
historical approval never defeats current denial, and a concurrent unauthenticated “yes” did not resolve the
exact question in the resume probe. REPORT-17 remained UNKNOWN and was not replayed.

Private probe scripts, synthetic session files, captures and raw measurements live in canonical ignored
`.runs/tasks/TASK-00164/runs/` only while consumed by independent Review/QA. Ordinary logs contain no transcript
or checkpoint contents; the detailed probe outputs are private TASK evidence, not runtime logging. Preserve
existing real sessions/settings and historical receipts. Land retires eligible disposable probe material after
outcomes reach the owning TASK/PR. Do not enable transcript export/share as a compaction recovery fallback.

Not qualified: SIGKILL during a filesystem append, disk corruption/full-disk durability, provider overflow/error
recovery beyond the tested cancellation, managed server grants/leases, other models/providers, another platform,
Herdr visual layout, a genuine Build-bound stage restart, and exact timing of TUI automatic compaction. Native
core default automatic behavior plus TUI manual/resume and SDK child behavior were exercised separately. The
SDK child's lowered disposable threshold is not evidence of production Fight timing tiers. No global installation,
trust, active coordinator, current stage state or shared settings were modified. Independent Review/QA remain
required; runtime qualification is not acceptance.

References: installed supported Pi [compaction](https://pi.dev/docs/latest/compaction), session format, sessions,
SDK and extension references; current source `workflow-extension.ts`, `workflow/access.mjs`, and the bundled
engine's `agent-runner.ts`. Future supplier changes require affected-path requalification, not a hard version pin.
