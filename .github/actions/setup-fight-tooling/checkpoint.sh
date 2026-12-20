#!/usr/bin/env bash
set -euo pipefail
umask 077

fail() { printf 'Fight tooling checkpoint: %s\n' "$*" >&2; exit 1; }
case ${FIGHT_SETUP_LINKED:?} in
    false) printf 'Independent verification: selecting for this attempt without a checkpoint.\n'; exit 0 ;;
    true) ;;
    *) fail 'linked must be true or false' ;;
esac

subject=${FIGHT_SETUP_SUBJECT:?}
repo=${GITHUB_REPOSITORY:?}
run=${GITHUB_RUN_ID:?}
job=${GITHUB_JOB:?}
attempt=${GITHUB_RUN_ATTEMPT:?}
[[ $subject =~ ^[0-9a-f]{40}$ && $(git rev-parse --verify HEAD) == "$subject" &&
   $repo =~ ^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$ && $job =~ ^[A-Za-z_][A-Za-z0-9_-]*$ &&
   $run =~ ^[1-9][0-9]*$ && $attempt =~ ^[1-9][0-9]*$ ]] ||
    fail 'cannot identify the checked-out subject and GitHub job'
case ${FIGHT_SETUP_MATRIX:-null} in
    null|'{}') ;;
    *) fail 'linked tooling supports one setup per non-matrix job; use independent verification for matrix checks' ;;
esac
source "$(dirname "$0")/github-api.sh"
[[ -n $api_token && ${GITHUB_SERVER_URL:-} == https://github.com ]] ||
    fail 'linked tooling requires GitHub.com and the workflow token with actions: read'
name="fight-tooling-selection-$job"
directory=$(mktemp -d "${RUNNER_TEMP:?}/fight-tooling-checkpoint.XXXXXXXX")
if [[ $attempt == 1 ]]; then
    printf 'New linked work: saving a selection for run %s, job %s.\n' "$run" "$job"
    printf 'kind=save\nname=%s\ndirectory=%s\n' "$name" "$directory" >> "${GITHUB_OUTPUT:?}"
    exit 0
fi

# A rerun does not prove whether the prior attempt reached dependent work. Never reselect here.
recovery='Recover the exact selection from trusted run evidence or leave the linked work stopped.'
artifacts=$(github_api 'find the original linked selection (requires actions: read)' \
    "repos/$repo/actions/runs/$run/artifacts?name=$name") ||
    fail "cannot read the original checkpoint for run $run, job $job. $recovery"
artifact_id=$(jq -ers --arg name "$name" '
    select(length == 1) | .[0] | select(.total_count == 1 and (.artifacts | length) == 1)
    | .artifacts[0] | select(.name == $name and .expired == false)
    | .id | tostring | select(test("\\A[1-9][0-9]*\\z"))
' <<< "$artifacts") || fail "missing, expired or ambiguous original checkpoint for run $run, job $job. $recovery"
printf 'Linked retry: restoring artifact %s for run %s, job %s; no new selection.\n' "$artifact_id" "$run" "$job"
printf 'kind=restore\nartifact-id=%s\ndirectory=%s\n' "$artifact_id" "$directory" >> "${GITHUB_OUTPUT:?}"
