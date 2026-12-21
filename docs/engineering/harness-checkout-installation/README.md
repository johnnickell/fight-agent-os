# Harness checkout installation flow

[Managed personal installation](../../../harness/pi/README.md#managed-personal-installation) explains when to install,
check, migrate or roll back. This view shows where the bare checkout command can write selection state, and why
`--check` cannot. The flow was first captured at `8bc9d65d7f6cf1f49e3ee050200817968ed9624a`; the links below
trace the current source.

![Checkout install prepares or reuses a verified physical copy before activation; check reads the current state without activation.](checkout-flow.png)

[Editable Python](checkout-flow.py). Dotted arrows show runtime handoffs, not static dependencies.

| Edge | Source trace | What it shows |
|---|---|---|
| I1, C1 | [Wrapper](../../../bin/install-harness#L3-L7) → [`main()`](../../../harness/pi/bin/agent-os-harness#L396-L408) | The bare command and lone `--check` route to the underlying checkout command; other commands are forwarded. |
| I2 | [`checkoutInput()`](../../../harness/pi/bin/agent-os-harness#L187-L213) and [`main()`](../../../harness/pi/bin/agent-os-harness#L403-L408) | npm inventories the files that would ship. Their bytes, executable bits and the runtime lock determine the content ID. The checkout command uses that ID as the retained directory name. |
| I3a, I3b, I4 | [`select()`](../../../harness/pi/bin/agent-os-harness#L379-L394), [`prepare()`](../../../harness/pi/bin/agent-os-harness#L250-L285), [`retainedSnapshot()`](../../../harness/pi/bin/agent-os-harness#L215-L227) | A missing copy is prepared in staging. It gets locked runtime dependencies, a Pi load probe and a local receipt before publishing the physical directory. A retained copy skips preparation but must still pass receipt, file and Pi checks. |
| I5, I6 | [`select()`](../../../harness/pi/bin/agent-os-harness#L379-L394) → [`activate()`](../../../harness/pi/bin/agent-os-harness#L301-L332) | Only after validation and the load probe does activation align the owned links and the package registration. A new Pi launch uses that registration; activation does not reload existing sessions. |
| C2 | [`checkCheckout()`](../../../harness/pi/bin/agent-os-harness#L357-L377) | Reads registration and the retained receipt and files, compares the offline checkout inventory, and checks launchers. A failed check does not invoke preparation or activation. |

The view compresses locking, validation failures and activation rollback. It omits exact archives, legacy receipt
inspection and retained rollback; `snapshot.json` is checkout evidence, not release provenance. This is a source
trace, not proof of a running session or worker transition. The [exact release flow](../harness-exact-releases/README.md)
remains a separate historical view.
