# Pi Audit Runs report flow

**Existing implementation:** `8ac0d12a7050400bc45be3e1aae59d9256c010f6`. This view traces the bounded team path from the operator's command to the owning session's report. See [Bounded Audit Runs](../../SUBAGENTS.md#bounded-audit-runs) for admission, budgets, and recovery instructions.

![Team audit runtime flow from operator command through workers to a saved Pi report](audit-report-flow.png)

[Editable Python source](audit-report-flow.py) (repository only). Dotted arrows show runtime interactions or returned results, not static dependencies.

| Step | Source at the implementation revision | What it shows |
|---|---|---|
| 1 | [`installAuditTeam`](../../src/audit-team-extension.ts), [`auditPacket`, `runAuditTeam`](../../src/audit-team.mjs) | The terminal command admits an approved packet and starts distinct, bounded explorer assignments through the bundled engine. |
| 2–3 | [`handoff`, `runAuditTeam`](../../src/audit-team.mjs) | Fight drops out-of-assignment labels. The reviewer reconciles explorer claims before the coordinator synthesizes the report. Each uses a fresh worker. |
| 4a–4b | [`runAuditTeam`](../../src/audit-team.mjs), [`reportContent`](../../src/audit-team-extension.ts) | On a stop after an explorer returns, no new stages start; completed observations and citation labels survive as unreconciled findings when there is no final synthesis. |
| 5–6 | [`installAuditTeam`, `showLastReport`](../../src/audit-team-extension.ts) | Pi appends and renders one session entry outside model context. The viewer reads the latest matching record on the current session branch without dispatch or another append. |

The view leaves out the matched single mode, engine internals, unsuccessful admission, and stops at later stages. It describes source flow, not provider behavior or independent acceptance. The operator's earlier report-visibility failure does not establish a rendering cause.

From the repository root, render with the image prepared by `./bin/diagrams setup`:

```sh
FIGHT_AGENT_OS_USER="$(id -u):$(id -g)" ./bin/runtime docker compose --profile diagrams run \
  --rm --no-deps --pull never -T \
  --volume "$PWD/harness/pi/docs/audit-runs:/harness-audit-runs" \
  diagrams /harness-audit-runs/audit-report-flow.py
```
