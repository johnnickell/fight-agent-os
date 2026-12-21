# Monthly and annual delivery benchmark

Use this only for a manual delivery baseline or progress review. The pilot measures **independently accepted
user outcomes per active human hour**. A 10× gain each year is a target, not a result. Use the
[dated synthetic replay](delivery-replay.md) to practice without measuring live work.

## Agree before measuring

Propose **delivery-v1**: ten comparable outcomes per observation window, four delivered changes, three
recoveries of interrupted work and three corrected regressions. Use comparable size, starting conditions,
environment and required checks within each type. Define completion before starting: a change meets its
agreed user outcome; recovered work reaches its original agreed outcome; a regression is corrected and
passes its required regression check. Each needs independent acceptance evidence for the exact outcome and
applicable revision. Assign a stable outcome ID and one type before work starts; a recovery or correction
that contributes to another selected outcome does not make a second outcome.

Before measuring live work, ask the operator to explicitly agree to the version and case mix, completion and
accepted evidence per type, the timezone-qualified observation window and cutoff (including time to observe
escaped defects), and the quality, elapsed-time and cost limits. Define what counts as elapsed time, the cost
basis and the required checks. Fix the chosen cases before results are known. If any decision is missing,
propose it and stop before measuring; the replay values are not defaults or operator agreement. If the
benchmark changes, give it a new version and rerun a baseline under both versions in an overlapping window.
Use the new baseline for that version; do not splice the two series or claim a gain across incomparable mixes.

## Count and qualify each period

1. Use only existing authorized records and shareable projections under [Retro](../SKILL.md) and
   [Audit Runs](../../audit-runs/SKILL.md). Count each independently accepted outcome once across TASKs,
   agents and retries. Report all selected cases and attempts, including unresolved work. Charge all active
   human effort on the mix: work, review, audit, failed attempts, corrections, recovery and unfinished work.
   Use authorized time records or explicit operator estimates with uncertainty. Prompt counts and wall time
   do not establish active effort. Do not add overlapping clocks or count shared work twice.
2. In the selected run inventory, count verified terminal outcomes by outcome and count unknowns separately.
   Require an existing terminal record from the owner bound to the exact project, TASK, run and applicable
   revision. Stage-only success, unlinked publication and unresolved conflicts remain unknown. Keep stage
   outcomes, independent Review and QA, and publication separate from terminal run state and from the
   benchmark numerator. If nothing proves the association, report the gap; seek no new collection.
   The [workspace audit](../../../../planning/tasks/00744-TASK.md#validation-and-permissions) left all 332
   selected run outcomes unknown. That is context, not a benchmark sample or a success count.
3. For each window, show one row per work type and a total: selected cases (sample size), accepted outcomes,
   attempts, active human hours, accepted outcomes per hour, unresolved cases and evidence gaps. Divide total
   accepted outcomes by total hours, not by averaging rates. Alongside, show elapsed time, total cost with
   human and compute components, rework, escaped defects and whether required verification held. Identify
   which cases support each measure. Separate measured costs from estimates and state their basis. Compare
   the fixed benchmark and actual run trends separately; if they disagree, investigate mix, scope, coverage,
   conditions and missing evidence before attributing a cause.

## Compare, then decide what to try next

Compare with the same period a year earlier (month to same month, year to previous equivalent year). In the
first year, compare with the dated baseline and label **annual comparison unavailable**. Report the actual
ratio: current rate divided by the previous year's measured rate. Withhold gain credit if either period
breached a limit, lacks material evidence, has a zero denominator, lacks a positive comparison rate or used
an incomparable mix. Explain the reason and still show known measurements. If uncertainty could change
whether a limit or target was met, do not claim it was met. Never compound isolated savings or use the
original baseline to claim successive annual gains. Show comparable follow-ups and any recurrence to
separate sustained progress from a single favorable result.

Each month, compare the prior change's predicted result with follow-up evidence. Recommend **keep, revise
or reverse**, naming what would change the recommendation if evidence is thin. Say when there was no prior
change. Call out recurrence or regressions even when the rate improved. Name the largest remaining constraint
supported by evidence, a proposed experiment, its owner, expected benefit and the next measurement (window,
metric and checks). If evidence cannot rank constraints, say so and name the missing decision or evidence.

If a selected improvement moves routine work into software, use
[Retro's before-and-after comparison](../SKILL.md#if-a-selected-improvement-moves-work-into-software).
Use the same comparable cases and existing records for the effort and quality measures. Keep this comparison
alongside the benchmark rate, not as an extra saving added to it. Count a shared benefit once across projects.
Do not collect new telemetry or treat fewer calls as a gain when outcomes get worse.

Return the report in chat and follow Retro's existing selection-only Planning handoff. Keep only approved
aggregates, definitions and shareable references in the existing reporting location. Do not write a new
archive, collect transcripts, schedule a run, select work or dispatch a writer.
