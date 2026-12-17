# Planning

Markdown is the current source of truth for Fight Agent OS planning.

- [CONVENTIONS](CONVENTIONS.md): Fight Common's EPIC → TICKET → TASK structure
- [Foundation brief](FOUNDATION.md): starting decisions and unfinished integrations
- [TASK Board](tasks/BOARD.md): execution priority and blockers
- [Roadmap](ROADMAP.md): strategic direction and live EPIC status
- [EPICs](epics/README.md), [TICKETs](tickets/README.md), [TASKs](tasks/README.md)
- [Wayfinder](wayfinder/README.md), [research](wayfinder/research/README.md), [ADRs](adr/README.md)

Grill an EPIC before decomposing it into TICKETs and TASKs. Existing planning skills may help conduct the
conversation, but repository terminology and templates govern the saved artifacts.

Run `./bin/planning-check` to validate offline, or `./bin/planning-check --write` to refresh views and
close eligible parents. `./bin/planning-check --setup` prepares the pinned host PHP CLI and reports the
installed capabilities; subsequent checks work offline without Docker. Build and GitHub call the same
validator with `php -n scripts/planning_portfolio.php`. See the
[entry-point diagram](../docs/engineering/planning-validation/README.md).

Archive only when explicitly requested. `./bin/archive-planning` previews the named records by default;
`--apply` performs those moves and refreshes the views. Neither mode needs Docker. Scratch work belongs
in ignored `.runs/` subfolders.

The future database planning system must prove import, identity preservation, history, export, and recovery
before an explicitly approved cutover retires this directory. Do not maintain two writable sources of truth.
