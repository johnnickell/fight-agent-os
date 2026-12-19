#!/usr/bin/env bash
set -euo pipefail
umask 077

fail() { printf 'Fight tooling checkpoint: %s\n' "$*" >&2; exit 1; }
subject=${FIGHT_SETUP_SUBJECT:?}
repo=${GITHUB_REPOSITORY:?}
run=${GITHUB_RUN_ID:?}
attempt=${GITHUB_RUN_ATTEMPT:?}
[[ $subject =~ ^[0-9a-f]{40}$ && $(git rev-parse --verify HEAD) == "$subject" &&
   $repo =~ ^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$ && $run =~ ^[1-9][0-9]*$ && $attempt =~ ^[1-9][0-9]{0,2}$ ]] ||
    fail 'cannot identify the checked-out subject and GitHub run'

case ${1:-} in
    select)
        supplier_token=${FIGHT_SETUP_TOKEN:-}
        FIGHT_SETUP_TOKEN=${FIGHT_CHECKPOINT_TOKEN:-}
        unset FIGHT_CHECKPOINT_TOKEN
        source "$(dirname "$0")/github-api.sh"
        [[ -n $api_token && ${GITHUB_SERVER_URL:-} == https://github.com ]] ||
            fail 'GitHub.com checkpoint discovery requires an Actions read token'
        api="repos/$repo/actions/runs/$run"
        artifacts=$(github_api 'find the original selection artifact' "$api/artifacts?name=fight-tooling-selection") ||
            fail 'cannot establish checkpoint state; do not resolve again'
        artifact_id=$(jq -ers '
            select(length == 1) | .[0] | select(.artifacts | type == "array")
            | if .total_count == 0 and .artifacts == [] then "absent"
              elif .total_count == 1 and (.artifacts | length) == 1 then .artifacts[0]
                | select(.name == "fight-tooling-selection" and .expired == false)
                | .id | tostring | select(test("\\A[1-9][0-9]*\\z"))
              else empty end
        ' <<< "$artifacts") || fail 'ambiguous, expired or invalid checkpoint; restore the original selection'
        if [[ $artifact_id != absent ]]; then
            printf 'artifact-id=%s\n' "$artifact_id" >> "$GITHUB_OUTPUT"
            exit 0
        fi
        # A failed or cancelled upload can have finalized remotely. Only a known failure before
        # successful selection, with upload explicitly skipped, permits another selection.
        for (( previous=1; previous<attempt; previous++ )); do
            history=$(github_api 'read prior checkpoint job' "$api/attempts/$previous/jobs?per_page=100") ||
                fail 'cannot read original run history; do not resolve again'
            jq -es --argjson run "$run" --argjson attempt "$previous" --arg subject "$subject" \
                --arg job "${FIGHT_CHECKPOINT_JOB:?}" '
                def step($name): [.steps[] | select(.name == $name and .status == "completed")];
                length == 1 and (.[0] | .total_count == (.jobs | length) and
                  ([.jobs[] | select(.name == $job)] | length == 1 and (.[0] |
                    .run_id == $run and .run_attempt == $attempt and .head_sha == $subject and
                    .status == "completed" and .conclusion == "failure" and
                    (step("Select the Fight tooling checkpoint") | length == 1 and
                      (.[0].conclusion == "failure" or .[0].conclusion == "skipped")) and
                    (step("Upload the Fight tooling checkpoint") | length == 1 and .[0].conclusion == "skipped"))))
            ' <<< "$history" >/dev/null || fail 'original selection may have completed; restore it, do not resolve again'
        done
        FIGHT_SETUP_CHECKPOINT_NEW=yes FIGHT_SETUP_MODE=resolve FIGHT_SETUP_TOKEN=$supplier_token \
            exec bash "$(dirname "$0")/setup.sh"
        ;;
    save)
        jq -cne --arg repo "$repo" --arg run "$run" --arg subject "$subject" --argjson selection "${SELECTION:?}" \
            '{repository: $repo, run_id: $run, subject: $subject, selection: $selection}' > "${2:?}"
        ;;
    load)
        jq -cers --arg repo "$repo" --arg run "$run" --arg subject "$subject" '
            select(length == 1) | .[0] | select(keys == ["repository", "run_id", "selection", "subject"] and
              .repository == $repo and .run_id == $run and .subject == $subject and (.selection | type == "object"))
            | "selection=\(.selection)"
        ' "${2:?}" >> "${GITHUB_OUTPUT:?}" || fail 'checkpoint does not match this run and subject; restore the original'
        ;;
    *) fail 'expected select, save or load' ;;
esac
