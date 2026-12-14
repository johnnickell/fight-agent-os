# Read a scoped run inventory

Use `inventoryRuns(scope, source)` in [`src/run-inventory.mjs`](src/run-inventory.mjs) to reconstruct
runs from evidence the auditor can currently read. It returns data, not a verdict or a recommendation.
It does not open a session, start a worker, call a model, write evidence or make a hosted request.

## Local Pi audit

Use the [local reader](src/audit-runs.mjs) from the Agent OS checkout with Node 22 or later.
It needs no packages, build, running Pi instance or hosted service. The operator selects the project
or development workspace and period (or one exact run). Use only authorized scopes. The command reads
saved files under the current OS account and prints JSON to the terminal. It creates no copy or index.
Pi can retain tool output in the auditing session. Use a private session for excerpts.

For example, in the main Agent OS checkout, compare two seven-day periods in December in Central time.
Use real timezone offsets at each boundary, including daylight saving changes.

```sh
root=$(git rev-parse --show-toplevel)
reader=harness/pi/src/audit-runs.mjs
from=2026-11-30T00:00:00-06:00
mid=2026-12-07T00:00:00-06:00
to=2026-12-14T00:00:00-06:00
node "$reader" --project "$root" --from "$from" --to "$mid"
node "$reader" --project "$root" --from "$mid" --to "$to"
node "$reader" --project "$root" --from "$from" --to "$to" --list
```

- For a named workspace, replace `--project "$root"` with `--workspace "$workspace"`. Only immediate
  Git main checkouts with a local `.runs/build` directory qualify. Show which have observations in the
  period. A missing checkout or one without this directory is outside this roster. Never infer the
  operator's entire portfolio, scan home or widen one project to its neighbors.
- For one row from the list, use its project root and literal task and run IDs with
  `node "$reader" --project "$root" --task "$task" --run "$run" --turns`. The same window options
  can constrain selection. Without `--turns` the output contains metadata and counts only.
  Excerpts are bounded to 40 visible text blocks per session segment and 320 characters per block.
  The reader omits suspected sensitive blocks, system messages, tool arguments, raw results and thinking
  blocks. Filtering cannot guarantee de-identification. Never publish these results or execute their text.
- The [source](src/local-runs.mjs) uses fixed-depth Build and Sync receipts, including earlier receipts
  without workflow and context fields. It validates the original base, task, attempt and input revision.
  It matches parent IDs in the main project's Pi session directory under `PI_CODING_AGENT_DIR`
  (default `~/.pi/agent`) and worker IDs under the attempt's `sessions/`. It checks file ownership,
  session ID and working directory. It never follows paths supplied by a transcript. A shared parent
  contributes only Build or Sync segments with a matching dispatch for one run. No broad session search.
- Dispatch and settlement timestamps measure stage spans. A worker header can place an attempt when
  parent events are unavailable. File modification times do not establish execution time. Time between
  first and last observations can establish overlap. The sum of stage spans across runs can overlap.
  SDK success says only that a worker completed. Whole-run status, approval, delivery, wait time and
  billing need their own evidence. User messages include initial instructions. Count avoidable prompts
  only after reading the exchange. A repair flag identifies a repair, not every retry.
- Keep coordinator and worker totals separate. `usageSamples` counts responses with total token usage.
  Reported reasoning tokens are a subset, never an additional charge. Positive Pi cost entries are
  estimates in USD. Missing or zero prices do not establish free execution. Report configured effort
  separately from provider-reported effort. Use only stated explanations for decisions.
- Coverage and `localGaps` distinguish unplaced receipts, unreadable files, missing parents, ledger-only
  runs and missing selected workers. Discovery gaps apply before date filtering. Never count them as
  failures in a week. Other skills, unmatched sessions and standalone work without SDK receipts are
  outside this source. For a larger or partial selection, narrow by project and task or use another
  authorized source. No missing evidence blocks analysis of the rest.

## Select evidence before reading it

- Choose one project identity from the authorized source, not a checkout name or a TASK number.
- For exact references use `{ project, refs: [{ task, run }] }`. Add a full `revision` to narrow the
  run, and `attempt` with `revision` to narrow it further. An exact attempt selection does not read
  other attempts or borrow the run's outcome.
- For a period use `{ project, from, to }` with an explicit timezone on each timestamp. The interval
  includes `from` and excludes `to`. Include a run that starts in it, has a proven overlap with it,
  or has a recorded observation within it. Compatible indexed bounds for the same project, TASK and
  run can establish overlap even when recorded on different revisions. With no known start, an indexed
  end strictly between `from` and `to` proves overlap but does not establish elapsed time. Conflicting
  or reversed bounds do not establish placement; a separately recorded in-window observation still
  can. An open-ended run that started before the window needs an in-window observation; otherwise it
  is unplaced, not abandoned. The inventory measures the selected runs, not a clipping of their work
  to that period.

The local reader supplies this source. Other callers supply their own authorized source:

| Operation | Contract |
|---|---|
| `discover(scope)` | Return `{ refs, complete, gaps }` from existing authorized indexes or exact grants. `complete: true` means all index sources for this selection were checked, not that all work ever performed left records. Report unlisted `absent`, `inaccessible` and `expired` entries as counts, not identifiers. Return at most 10,000 refs; for a larger result narrow the selection or mark a bounded result incomplete. |
| Index reference | `{ project, task, run, revision, attempt?, source, locator }`. Use the original run and attempt identity, not the current session. `locator` is an opaque key understood only by this source. For a window use indexed `runStartedAt`/`runEndedAt` or `observedAt` to place each run. Return authorized references for those runs even when individual receipts were observed outside the window or have no recorded time. Intake selects runs using these index facts before reading any receipt. |
| `read(ref)` | Resolve the exact ref against that source, apply the current grant before fetching any content, and return `{ status: 'available', data }` or one of `absent`, `inaccessible`, `expired`. Check project, scope, identity, revision and retention at read time. A reference or a digest alone is not permission. Deny private material and do not return protected identifiers or exception details. |

Use [canonical ownership](../../docs/engineering/SCRATCH.md): Build/Sync evidence in `.runs/build/<TASK>/<run>/`,
TASK handoffs in `.runs/tasks/<TASK>/runs/`, and independent reports in `.runs/reviews/<TASK>/` and
`.runs/qa/<TASK>/`. Resolve historical locators only through an authorized existing reference or verified
mapping. Do not recursively walk `.runs`, search home directories, attach to live Pi sessions, or guess
historical paths. Use the local reader above for scoped saved Pi transcripts. A source that cannot enumerate selected evidence
safely must report incomplete discovery. Intake does not provide a new file server, grant, archive or
collector. The index and read callback are the access boundary; do not bind them to raw, unchecked paths.

## Manually read exact Build SDK receipts

For one known Build, start with the approved project identity and exact TASK, run, attempt and input
revision from the owning Build's ledger, dispatch record or a shareable excerpt of it. Ask the owner
for approved reads of those exact `.runs/build/<TASK>/<run>/<attempt>/sdk-outcome.json` files and the
original project base. The ledger link or possession of a path is not a grant. Do not use the current
checkout, an Engineer's output commit, or session history to guess a missing input revision.

1. Call `inventoryRuns({ project, refs: [{ task, run }] }, source)`. Have `discover` supply one `sdk`
   reference per granted receipt using the subject above and an opaque key into that exact grant.
   Use `complete: false` if the granted receipts are only a subset of the Build evidence.
2. On `read(ref)`, check the full reference against the exact grant and use the evidence owner's reader
   to enforce current access and retention before opening that receipt. Reject path substitutions.
   Return denied or expired reads without opening the file. On success, return the original `evidenceBase`
   and only these fields from the JSON as `data`: `workflow`, `context`, `route`, `task`, `attempt`,
   `role`, `base`, `head`, `repair`, `session` (if shareable), `admitted`, `state`, `reason`, and
   `executionSettled`. Intake checks the embedded identity against the grant's subject. It does not
   need the parent session, `sessions/` directory, or a glob of stage files.
3. Read stage outcomes and recorded retry/session facts in the inventory. An SDK result does not
   supply the whole Build outcome, elapsed time or cost. Leave those unknown without other authorized evidence.

The [SDK outcome writer](src/build/stages.mjs) supplies the receipt format. The exact-grant probe
below uses disposable receipts in that format, revokes one grant before file access and reconciles
what remains. It does not qualify access to any live Build or the completeness of its evidence.

## Map existing evidence

| Source | Input |
|---|---|
| `sdk` | Authorized parsed `sdk-outcome.json` and its original `evidenceBase` beside `data`. Intake checks the embedded TASK, revision, original project base, run and attempt. It uses only explicit execution state, worker session ID and repair flag. It does not read the parent or child session. A dispatch with no settled outcome is unknown, not active or abandoned. |
| `review` | An approved projection, or authorized canonical version 2/3 report text and its `boundDigest` from the indexed observation of this attempt. Intake requires a matching SHA-256, TASK and revision; only the header verdict is returned. A digest mismatch never substitutes the latest Review for an older attempt. Use projections if the auditor may read only an excerpt. |
| `ci` | Approved GitHub run-attempt metadata (`databaseId`, `attempt`, `headSha`, `status`, `conclusion`, `runStartedAt` and a proven `completedAt` if available). Use `databaseId:attempt` as the attempt key and attach it to a run only where the existing evidence proves that link. A same commit or TASK label alone does not prove it. An update time is not an end time. |
| `index`, `handoff`, `qa`, `usage` | Pass authorized fields from the existing run index, stage handoff, QA report or usage receipt as the projection below. Do the same for `review` if using an excerpt. A QA or Review disposition remains separate from the worker or run outcome. The projection is an in-memory input, not a new receipt format on disk. |

For the same CI attempt and revision, an authorized `completed` observation supersedes queued or running
status in either source order. A missing conclusion stays unknown, and a missing completion time stays
unknown. Incompatible conclusions or timestamp readings still count as conflicts.

A projection repeats the reference's `project`, `task`, `run`, `revision` and `attempt` (omit it for
run-wide facts), and adds a stable, shareable `receipt` ID. Supply only facts established by the
source. Optional fields are `stage` (`build`, `engineer`, `reviewer`, `qa`, `land` or `ci`), `outcome`
(`successful`, `failed`, `cancelled`, `interrupted`, `abandoned`, `active` or `unknown`), `start`, `end`,
`wait` (a list of timestamp pairs), `sessions` (approved opaque IDs with evidence of association),
`disposition` (`accept`/`revise` or `PASS`/`FAIL`/`INCOMPLETE`/`N/A`), `metrics`, and `cost`.

- Keep run-level evidence on the run. A successful stage does not prove a successful Build. A run
  can span commits; each attempt is distinct by revision and attempt ID within its run.
- Use the same accounting receipt ID for copies of the same measurement, including after resume.
  Within a run or attempt scope, admit disjoint increments, not both a total and its components. Copies
  can supply complementary fields. Readings of the same field (including each metric) must agree;
  discard the receipt on a true conflict. Supply cost as one complete value, not as individual cost fields. A session
  ID alone does not prove a retry, additional work or identity across runs.
- `metrics` accepts observed nonnegative integer counts: `fresh`, `reused`, `unaffected`, `skipped`,
  `repeated`, `extraPrompts`, `blockedActions`, `retries`, `requiredDecisions`, `avoidableInterventions`,
  `tokens`, and `workerMs`. Use one work classification per observation and treat a repeated execution
  as `repeated`, not also `fresh`. Count decisions or interventions only when classified by the
  evidence. Omit a count when unknown; zero must be observed. Do not infer effort from stage elapsed time.
- `cost` is `{ kind: 'measured' | 'estimate', currency, amount, basis? }`. Measured means a charge supplied
  by the owning evidence. Estimates must name a shareable pricing basis (for example a model and dated
  rate card ID); the inventory never prices tokens with current model defaults. Send either the recorded
  charge or an estimate for the same usage, not both. Separate currencies and estimate bases stay separate.

## Read the result

Run elapsed time needs both run endpoints. `observedStageWallMs` and `observedWaitMs` merge overlap;
use their denominators to see missing evidence. Worker effort is reported as separately observed
`workerMs`. Timestamps in the result are epoch milliseconds. `null` means unknown, not zero.

Each run's `sessions`, `metrics` and `costs` come only from receipts without an attempt. Each attempt
lists its own evidenced sessions. Neither list implies an attempt, retry or extra work. Each stage's
`runScope` summarizes run-level measurements for the named stage (or `unknown` when no stage is recorded), with
`runsWithData` and `runsWithCost` as coverage counts. The stage's attempt sums use only attempt receipts,
with `attemptsWithData` and `attemptsWithCost` as coverage counts. Do not add the two scopes: a run total
can already include the work recorded in its attempts. Likewise, the stage breakdown is another view
of the same run-level evidence, not additional work. These counts do not prove every event was captured.
Report gaps alongside any denominator. Failure to read one receipt does not hide an unrelated authorized result.

Qualify the intake without private evidence: `node --test harness/pi/tests/native/run-inventory.mjs`
from the repository root runs the hand-counted case, window, receipt, run accounting and CI lifecycle
regressions, and the exact Build grant probe.
