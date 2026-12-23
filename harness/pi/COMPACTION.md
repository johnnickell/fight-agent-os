# Native compaction and verified resume

Pi owns context reduction and session history. Leave automatic compaction enabled. Run `/compact [instructions]`
when you need to summarize earlier messages without waiting for the automatic threshold. Instructions can focus
what Pi summarizes; the summary cannot give permission, answer a question or prove that an effect happened.
Fight adds no timing controls, question store or evidence allowance.

## Continue the same work

- Keep the exact open question, operator limits, completed effects, evidence references and next safe action
  in ordinary session messages. A summary can omit facts, particularly details in long tool output or thinking.
- Reopen the exact session with `pi --session /absolute/session.jsonl` from the original environment, or select
  it explicitly in `/resume`. Use `/session` to check the file and ID. `--continue` picks the most recent
  session for the directory, which may not be the original. A `--no-session` conversation cannot be reopened.
- Pi's native history keeps the original messages after compaction. If needed, consult that history to recover
  the exact question or limits, and use ordinary tools to reread the TASK and relevant evidence. Keep the
  history private; do not export or share it, or copy it into a fresh independent worker. Do not move the
  active branch in `/tree` just to inspect older messages.
- Follow the [continuation checks](WORKFLOW_RULE.md#compaction-and-verified-continuation). For Build, use the
  [existing run evidence and recovery procedure](SUBAGENTS.md#outcomes-reports-and-recovery) to confirm the
  original checkout, repair totals, independent reports and what has already settled. A missing observation
  stays unknown. Leave dependent work on hold, continue independently authorized work, and do not replay a
  settled dispatch or effect. Rereading evidence is separate from `/fight-repair-limit`.
- A failed or cancelled compaction is not a new checkpoint. Check the last saved native result and resolve
  the actual failure before retrying compaction. Neither retry nor resuming a session retries external work.

The procedure is guidance, not an operation gate or a guarantee of recall. A saved conversation cannot restore
an expired live worker binding. Follow the [safe-boundary rules](../../docs/engineering/PROJECT_ENVIRONMENTS.md#cut-over-at-a-safe-boundary)
for in-flight Builds; do not migrate old installations, settings or transcripts.

## Opt in to a fixed 260,000-token reserve

Pi owns this optional setting. Merge it into Pi user `settings.json` or trusted project `.pi/settings.json`
only if it fits your models. Restart the session's client after editing it. Fight does not set or remove it.

```json
{
  "compaction": {
    "reserveTokens": 260000
  }
}
```

Pi checks when context tokens exceed the model window minus the reserve (above 240,000 for a 500,000-token
window). A reserve at least as large as the model window leaves no positive threshold. A matching
`compaction.modelOverrides["provider/modelId"].reserveTokens` takes precedence over the ordinary reserve.
`keepRecentTokens` is independent and controls how much history stays in context; a threshold check does not
promise a summary. The reserve does not change `compaction.enabled`. To undo the opt-in, restore the prior
reserve or remove the key if it was absent. See Pi's [compaction reference](https://pi.dev/docs/latest/compaction).

## Historical qualification

[TASK-00164](../../planning/tasks/00164-TASK.md) qualified native Pi compaction and resume before this removal.
Its [original observations and measurements](https://github.com/johnnickell/fight-agent-os/blob/51f524d28211fc6f42467add3550978c11a46095/harness/pi/COMPACTION.md#qualification--task-00164-2026-11-10)
remain historical evidence, not a version pin or proof for a new installation. [TASK-00830](../../planning/tasks/00830-TASK.md)
records verification of the removal.
