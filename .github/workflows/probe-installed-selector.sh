#!/usr/bin/env bash
# Qualify the installed API against the real Agent OS policy and Planning validator.
set -euo pipefail
umask 077
launcher=$1
pair=$2
source_archive=$3
scratch=$(mktemp -d "${TMPDIR:-/tmp}/fight-selector.XXXXXXXX")
trap 'rm -rf -- "$scratch"' EXIT
scratch=$(cd "$scratch" && pwd -P)
mkdir "$scratch/project" "$scratch/bin"
export FORBIDDEN_LOG="$scratch/forbidden"
for command in curl docker docker-compose composer npm pnpm; do
    printf '%s\n' '#!/bin/sh' 'printf "%s\n" "$0" >> "$FORBIDDEN_LOG"' 'exit 99' > "$scratch/bin/$command"
    chmod +x "$scratch/bin/$command"
done
export PATH="$scratch/bin:$PATH" GIT_CONFIG_NOSYSTEM=1 GIT_CONFIG_GLOBAL=/dev/null GIT_ALLOW_PROTOCOL=
cd "$scratch/project"
tar -xf "$source_archive"
git init -q -b main
git config user.name 'Tooling qualification'
git config user.email fixture@example.invalid
git config core.hooksPath /dev/null
git add -A
git commit -qm 'Planning baseline'
base=$(git rev-parse HEAD)

cat > "$scratch/select.php" <<'PHP'
<?php
use Fight\Tooling\Provider;
use Fight\Tooling\VerificationSelection;
require 'scripts/tooling.php';
Provider::require(1, ['verification-selection']);
require 'scripts/PhpSourceInventory.php';
require 'scripts/PlanningPortfolio.php';
require 'scripts/VerificationScope.php';
$head = $argv[2] ?? null;
$result = scopeReport($argv[1], $head);
if ($result['planning_only'] && !VerificationSelection::whitespace(
    $result['comparison_base'], $result['candidate'], $head === null
)) {
    fwrite(STDERR, "Planning whitespace: failed\n");
    exit(1);
}
echo json_encode($result, JSON_THROW_ON_ERROR), "\n";
PHP
select_scope() { "$launcher" run "$pair" 1 verification-selection "$scratch/select.php" "$base" "$@"; }
planning() { "$launcher" run "$pair" 1 planning "$PWD/scripts/tooling-run.php" planning-check "$@"; }
only_planning() {
    jq -e '.planning_only and .fallback == null and .passes.planning.selected and
        ([.passes.php, .passes.frontend, .passes.frontend.browser_smoke] | all(.selected == false))' >/dev/null
}
record=$(grep -l '^status: ready-for-agent$' planning/tasks/[0-9]*-TASK.md | sed -n '1p')
test -n "$record"
perl -0pi -e 's{^order:[ \t]*(0*[1-9][0-9]*)?[ \t]*$}{"order: " . (($1 // "") =~ /\A0*1\z/ ? 2 : 1)}me
    or die "fixture priority not found"' "$record"
planning --write
select_scope | only_planning
planning
git add -- "$record" planning/tasks/BOARD.md
git commit -qm 'Change sample TASK priority'
priority=$(git rev-parse HEAD)
select_scope > "$scratch/local.json"
select_scope "$priority" > "$scratch/commit.json"
only_planning < "$scratch/commit.json"
jq -es '.[0].passes == .[1].passes and (.[0].candidate == .[1].candidate)' "$scratch/local.json" "$scratch/commit.json" >/dev/null
printf 'Planning-only: local and exact commit select only Planning; validation and whitespace passed.\n'

perl -0pi -e 's/^order: [0-9]+$/order: invalid/m or die "fixture priority not found"' "$record"
select_scope | only_planning
if planning > "$scratch/invalid.log" 2>&1; then
    printf 'Invalid priority passed validation.\n' >&2
    exit 1
fi
grep -F 'order must' "$scratch/invalid.log"
git restore -- "$record"
printf '# whitespace \n' > planning/tasks/99999-TASK.md
if select_scope > "$scratch/whitespace.log" 2>&1; then
    printf 'Invalid whitespace passed selection.\n' >&2
    exit 1
fi
grep -Fx 'Planning whitespace: failed' "$scratch/whitespace.log"
rm -- planning/tasks/99999-TASK.md

printf '<?php\n' > src/SelectorQualification.php
select_scope | jq -e '(.planning_only | not) and .fallback == null and .passes.planning.selected and
    .passes.php.selected and .passes.frontend.selected and .passes.frontend.browser_smoke.selected' >/dev/null
git add -- src/SelectorQualification.php
git commit -qm 'Add a sample application change'
select_scope HEAD | jq -e '(.planning_only | not) and .fallback == null and .passes.planning.selected and
    .passes.php.selected and .passes.frontend.selected and .passes.frontend.browser_smoke.selected' >/dev/null
printf '\n' >> bin/verify
select_scope | jq -e '(.planning_only | not) and .fallback == null and .passes.frontend.browser_smoke.selected and
    ([.passes[]] | all(.selected))' >/dev/null
[[ ! -e $FORBIDDEN_LOG && ! -e var/runtime && ! -e var/local-ingress && ! -e vendor && ! -e client/node_modules ]]
printf 'Mixed: application selects applicable checks; tooling selects all. No application or network commands invoked.\n'
