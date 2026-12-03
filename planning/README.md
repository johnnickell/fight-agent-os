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
close eligible parents. The command tries compatible host PHP (8.4 or newer with the required CLI functions),
then a compatible PHP tooling container already running for this checkout, then the local planning image.
Refresh and archive skip the standard running PHP container because its checkout mount is read-only.
If the running container’s checkout mount is writable, both commands use the caller’s UID and
GID. Planning checks do not start the application stack or install PHP. To prepare the fallback image, run
`./bin/planning-check --setup` explicitly
(and again when its Dockerfile changes). Build and GitHub call `php -n scripts/planning_portfolio.php` directly.
See the [entry-point diagram](../docs/engineering/planning-validation/README.md).

Archive only when explicitly requested. `./bin/archive-planning` uses the same PHP runtime selection for
dry runs and `--apply`. With compatible host PHP, neither mode needs Docker. Scratch work belongs in
ignored `.runs/` subfolders.

The future database planning system must prove import, identity preservation, history, export, and recovery
before an explicitly approved cutover retires this directory. Do not maintain two writable sources of truth.
