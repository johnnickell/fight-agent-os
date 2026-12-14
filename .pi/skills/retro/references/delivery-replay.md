# Delivery-v1: dated synthetic replay

These are invented cases, time records, acceptances and limits. They do not authorize a live pilot,
provide real run outcomes or establish any annual gain. Replay in Pi with `/skill:retro`: ask for a
synthetic delivery benchmark report using the inputs below and compare it with the expected results.

## Inputs

The fixture baseline is **2026-01-01T00:00:00+00:00** to **2026-02-01T00:00:00+00:00**. The follow-up is
**2026-02-01T00:00:00+00:00** to **2026-03-01T00:00:00+00:00**. Ends are exclusive. Both windows have the
same mix and conditions. The fixture limits are 48 elapsed hours from first start through last acceptance,
USD 500 combined cost per window, zero escaped defects through the end of the window and all required checks.
Use the fixture's independent acceptance for the ten case IDs in each window: `D1–D4`, `I1–I3`, `R1–R3`.
The independent acceptor attests the intended outcome and required verification for each, including a
regression check for the corrections. There are ten attempts per window, one per case, no unresolved cases
and no missing benchmark evidence in the initial replay.

| Work type | Selected / accepted per window | Baseline human hours | Follow-up human hours |
|---|---:|---:|---:|
| Delivered change | 4 / 4 | 8 | 0.8 |
| Recovered interrupted work | 3 / 3 | 6 | 0.6 |
| Corrected regression | 3 / 3 | 6 | 0.6 |

Elapsed time is 30 hours at baseline and 10 at follow-up; compute cost is USD 30 and USD 20 respectively.
Human cost uses a fixture rate of USD 20/hour. Both windows have zero escaped defects and zero additional
rework on these attempts. Treat the following changes as separate variations unless stated otherwise:

- Split `D1` across three contributing TASKs; the single outcome and its recorded effort are unchanged.
- Add an unsuccessful recovery attempt for `I1`, with two active hours of rework, four elapsed hours and
  USD 5 compute cost. The originally accepted outcome is still unique.
- Record one escaped defect in `R1` by cutoff, despite the required checks having run.
- Remove the follow-up time for `D1` as missing, with no authorized estimate or alternative record. The
  1.8 known follow-up hours are only a subtotal, not a denominator for the full mix.

## Expected results

| Replay | Accepted outcomes | Active hours | Rate per hour | Comparison |
|---|---:|---:|---:|---|
| Baseline | 10 | 20 | 0.5 | Starting point |
| Follow-up | 10 | 2 | 5 | 10× versus baseline; annual comparison unavailable |
| Split TASKs | 10 | 2 | 5 | Same result; count `D1` once |
| Additional recovery | 10 | 4 | 2.5 | 5× versus baseline; annual comparison unavailable |
| Escaped defect | 10 | 2 | 5 | Withhold gain credit; quality limit breached |
| Missing time | 10 | Unknown (1.8 known) | Unavailable for the full mix | Withhold gain credit; effort and human cost incomplete |

In the first two windows each work type has the same respective rate as the total. In the recovery variation
only interrupted work changes: four attempts and 2.6 active hours for three accepted outcomes. Baseline cost
is USD 430 (400 human + 30 compute), follow-up is USD 60 (40 + 20), and additional recovery raises the latter
to USD 105 (80 + 25) with 14 elapsed hours. A favorable synthetic month is neither an annual result nor
evidence of a sustained gain.
