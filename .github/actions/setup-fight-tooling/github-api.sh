# Sourced by the setup and checkpoint commands. The credential is not exported to child commands.
api_token=${FIGHT_SETUP_TOKEN:-}
unset FIGHT_SETUP_TOKEN
[[ $api_token =~ ^[A-Za-z0-9_.-]*$ ]] || fail 'invalid GitHub API token format'

# Only callers' fixed GitHub API operations use this helper. Never follow a redirect with a token.
github_api() (
    local operation=$1 path=$2 tmp status result=0
    tmp=$(mktemp -d) || return 1
    trap 'rm -rf -- "$tmp"' EXIT
    set --
    if [[ -n $api_token ]]; then set -- --config -; fi
    status=$(curl -q --silent --proto '=https' --connect-timeout 10 --max-time 120 \
        --header 'Accept: application/vnd.github+json' --header 'X-GitHub-Api-Version: 2022-11-28' \
        "$@" --dump-header "$tmp/headers" --output "$tmp/body" --write-out '%{http_code}' \
        "https://api.github.com/$path" <<< "header = \"Authorization: Bearer $api_token\"") || result=$?
    if [[ $result != 0 || $status != 200 ]]; then
        [[ $status =~ ^[0-9]{3}$ ]] || status=unknown
        printf 'GitHub API: %s: HTTP %s (curl exit %s)\n' "$operation" "$status" "$result" >&2
        if [[ -f $tmp/headers ]]; then
            LC_ALL=C grep -aiE '^(x-github-request-id: [A-Fa-f0-9:]{1,80}|(x-ratelimit-(limit|remaining|reset)|retry-after): [0-9]{1,16})[[:space:]]*$' \
                "$tmp/headers" >&2 || true
        fi
        return 1
    fi
    cat "$tmp/body"
)
