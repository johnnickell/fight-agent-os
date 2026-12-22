#!/usr/bin/env bash
set -euo pipefail
umask 077

fail() { printf 'Fight tooling setup: %s\n' "$*" >&2; exit 1; }
source "$(dirname "$0")/github-api.sh"
repo=johnnickell/fight-agent-os
api="repos/$repo"
web="https://github.com/$repo"
channel_file=.github/tooling-kit-channels.json
# Only validated names and exact hexadecimal identities can enter supplier URLs or outputs.
kit_schema='def kit: type == "object" and (keys == ["commit", "manifest_sha256", "tag"])
    and (.commit | test("\\A[0-9a-f]{40}\\z")) and (.manifest_sha256 | test("\\A[0-9a-f]{64}\\z"))
    and (.tag | test("\\A[A-Za-z0-9][A-Za-z0-9._-]{0,127}\\z"));'

subject=${FIGHT_SETUP_SUBJECT:?Expected checkout commit missing}
[[ $subject =~ ^[0-9a-f]{40}$ && $(git rev-parse --verify HEAD) == "$subject" ]] ||
    fail 'the checked-out commit does not match the expected subject'
: "${GITHUB_OUTPUT:?}" "${GITHUB_RUN_ATTEMPT:?}"
save=${FIGHT_SETUP_SAVE:-}
load=${FIGHT_SETUP_LOAD:-}
override=${FIGHT_SETUP_OVERRIDE:-}

if [[ -n $load ]]; then
    # Validate the original JSON before it is compacted; duplicate keys are not a valid checkpoint.
    jq --stream -es '[.[] | select(length == 2) | .[0]] | sort == [
        ["job"],["repository"],["run_id"],["selection","kit","commit"],
        ["selection","kit","manifest_sha256"],["selection","kit","tag"],
        ["selection","source"],["selection","supplier_revision"],["subject"]]' \
        "$load" >/dev/null || fail 'invalid linked checkpoint; recover the original selection from trusted run evidence, do not select another kit'
    saved=$(jq -ces --arg repo "${GITHUB_REPOSITORY:?}" --arg run "${GITHUB_RUN_ID:?}" \
        --arg job "${GITHUB_JOB:?}" --arg subject "$subject" '
        select(length == 1) | .[0]
        | select(keys == ["job", "repository", "run_id", "selection", "subject"]
          and .repository == $repo and .run_id == $run and .job == $job and .subject == $subject)
        | .selection | select(type == "object")
    ' "$load") || fail 'invalid linked checkpoint; recover the original selection from trusted run evidence, do not select another kit'
    selection=$(jq -ces "$kit_schema"'
        select(length == 1) | .[0] | select(type == "object" and (keys == ["kit", "source", "supplier_revision"]))
        | select((.kit | kit) and (if .source == "override" then .supplier_revision == null
          else (.source == "stable" or .source == "preview") and (.supplier_revision | test("\\A[0-9a-f]{40}\\z")) end))
    ' <<< "$saved") || fail 'invalid saved selection; restore the original selection record'
else
    channel=${FIGHT_SETUP_CHANNEL:-stable}
    case "$channel" in stable|preview) ;; *) fail 'channel must be stable or preview';; esac
    revision=null
    if [[ -n $override ]]; then
        source=override
        jq --stream -es '[.[] | select(length == 2) | .[0]] | sort == [["commit"],["manifest_sha256"],["tag"]]' \
            <<< "$override" >/dev/null || fail 'FIGHT_TOOLING_KIT must contain each of tag, commit and manifest_sha256 exactly once'
        kit=$(jq -ces "$kit_schema select(length == 1) | .[0] | select(kit)" <<< "$override") ||
            fail 'invalid FIGHT_TOOLING_KIT; expected exact tag, commit and manifest_sha256'
    else
        source=$channel
        ref=$(github_api 'read selector revision' "$api/git/ref/heads/develop") || fail 'cannot read the official Agent OS selector revision'
        revision=$(jq -cer 'select(.ref == "refs/heads/develop" and .object.type == "commit")
            | .object.sha | select(test("\\A[0-9a-f]{40}\\z"))' <<< "$ref") || fail 'invalid Agent OS selector revision'
        record=$(github_api 'read selector record' "$api/contents/$channel_file?ref=$revision") || fail 'cannot read the selector at the observed revision'
        kit=$(jq -er --arg path "$channel_file" 'select(.type == "file" and .path == $path and .encoding == "base64") | .content' <<< "$record" |
            base64 --decode | jq -ces --arg channel "$channel" "$kit_schema"'
                select(length == 1) | .[0] | select(type == "object" and (keys == ["preview", "stable"]))
                | .[$channel] | select(kit)
            ') || fail "Agent OS $channel is not promoted or is invalid at $revision; no fallback was used"
    fi
    selection=$(jq -cn --argjson kit "$kit" --arg source "$source" --arg rev "$revision" \
        '{kit: $kit, source: $source, supplier_revision: (if $rev == "null" then null else $rev end)}')
fi

IFS=$'\t' read -r tag commit manifest_sha <<< "$(jq -r '.kit | [.tag, .commit, .manifest_sha256] | @tsv' <<< "$selection")"
release=$(github_api 'read release metadata' "$api/releases/tags/$tag") || fail 'cannot read the selected Agent OS release'
jq -e --arg tag "$tag" --arg url "$web/releases/tag/$tag" '
    .tag_name == $tag and .html_url == $url and .immutable == true and .draft == false
' <<< "$release" >/dev/null || fail 'selected tag is not an immutable published Agent OS release'
ref=$(github_api 'read tag ref' "$api/git/ref/tags/$tag") || fail 'cannot read the selected Agent OS tag'
object=$(jq -cer --arg ref "refs/tags/$tag" 'select(.ref == $ref) | .object' <<< "$ref") || fail 'invalid Agent OS tag ref'
if [[ $(jq -r .type <<< "$object") == tag ]]; then
    oid=$(jq -er '.sha | select(test("\\A[0-9a-f]{40}\\z"))' <<< "$object") || fail 'invalid annotated tag identity'
    annotation=$(github_api 'read tag annotation' "$api/git/tags/$oid") || fail 'cannot peel the selected Agent OS tag'
    object=$(jq -cer --arg oid "$oid" --arg tag "$tag" 'select(.sha == $oid and .tag == $tag) | .object' <<< "$annotation") ||
        fail 'invalid Agent OS tag annotation'
fi
jq -e --arg commit "$commit" '.type == "commit" and .sha == $commit' <<< "$object" >/dev/null ||
    fail 'the selected Agent OS tag does not resolve to the recorded commit'

asset_digest() {
    jq -er --arg name "$1" --arg url "$web/releases/download/$tag/$1" '
        [.assets[] | select(.name == $name and .browser_download_url == $url and .state == "uploaded")]
        | select(length == 1) | .[0].digest | select(test("\\Asha256:[0-9a-f]{64}\\z")) | sub("^sha256:"; "")
    ' <<< "$release"
}
[[ $(asset_digest VERIFY-SHA256SUMS) == "$manifest_sha" ]] || fail 'the immutable release manifest digest does not match the selection'
if [[ -n $save ]]; then
    jq -cn --arg repo "${GITHUB_REPOSITORY:?}" --arg run "${GITHUB_RUN_ID:?}" \
        --arg job "${GITHUB_JOB:?}" --arg subject "$subject" --argjson selection "$selection" \
        '{repository: $repo, run_id: $run, job: $job, subject: $subject, selection: $selection}' > "$save"
    printf 'New checkpoint selection (not an installation): %s\n' "$selection"
    exit 0
fi
printf 'Subject: %s@%s\nAction: %s\n' "${GITHUB_REPOSITORY:?}" "$subject" \
    "${FIGHT_SETUP_ACTION_REPO:+$FIGHT_SETUP_ACTION_REPO@}${FIGHT_SETUP_ACTION_REF:-local checkout $subject}"

[[ $(uname -s):$(uname -m) == Linux:x86_64 && ${RUNNER_ARCH:-} == X64 ]] ||
    fail 'this action is qualified only for Linux x86-64 runners'
: "${ImageOS:?Runner image missing}" "${ImageVersion:?Runner image version missing}" "${GITHUB_ENV:?}"
required_api=${FIGHT_SETUP_API:-1}
caps=${FIGHT_SETUP_CAPS:--}
[[ $required_api =~ ^[1-9][0-9]{0,8}$ && ( $caps == - || $caps =~ ^[a-z][a-z0-9-]*(,[a-z][a-z0-9-]*)*$ ) ]] ||
    fail 'expected an API major and comma-separated capability names (or -)'

home=$(cd "${HOME:?}" && pwd -P)
[[ $home != *$'\n'* && $home != *$'\r'* ]] || fail 'invalid runner home path'
work=$(mktemp -d "$home/fight-tooling.XXXXXXXX")
keep=no
cleanup() {
    if [[ $keep == yes ]]; then rm -rf -- "$work/kit" "$work/setup"; else rm -rf -- "$work"; fi
}
trap cleanup EXIT
mkdir -p "$work/kit" "$work/setup/scripts"
cd "$work/kit"
verify_asset() {
    local asset=$1 sha=$2
    # Release assets and their HTTPS redirects are public; do not reuse the GitHub API credential.
    curl -q --fail --silent --show-error --proto '=https' --proto-redir '=https' --connect-timeout 10 \
        --max-time 120 --location --output "$asset" "$web/releases/download/$tag/$asset" || fail "cannot download $asset"
    printf '%s  %s\n' "$sha" "$asset" | sha256sum --strict --check || fail "digest mismatch for $asset"
}
verify_asset VERIFY-SHA256SUMS "$manifest_sha"
platform=linux-x86_64
for asset in "$platform.pair" "$platform.json"; do
    sha=$(asset_digest "$asset") || fail "missing authenticated digest for $asset"
    grep -Fxq -- "$sha  $asset" VERIFY-SHA256SUMS || fail "proof manifest does not bind $asset"
    verify_asset "$asset" "$sha"
done
pair=$(< "$platform.pair")
[[ $pair =~ ^[0-9a-f]{64}$ ]] || fail 'invalid platform pair'
provider_sha=$(asset_digest provider.tar) || fail 'missing authenticated provider digest'
setup_sha=$(asset_digest setup.tar) || fail 'missing authenticated setup digest'
jq -es --arg pair "$pair" --arg platform "$platform" --arg provider "$provider_sha" '
    length == 1 and (.[0] | .pair == $pair and .platform == $platform and .provider_sha256 == $provider)
' "$platform.json" >/dev/null || fail 'release proof does not match the platform pair and provider'
jq -e --arg api "$required_api" --arg caps "$caps" '
    .capabilities as $available | .api == ($api | tonumber)
    and ($caps == "-" or ($caps | split(",") | all(. as $cap | $available | index($cap) != null)))
' "$platform.json" >/dev/null || fail "the $platform proof lacks required API $required_api or capabilities: $caps"
verify_asset setup.tar "$setup_sha"
verify_asset provider.tar "$provider_sha"
tar -xf setup.tar --strip-components=1 -C "$work/setup/scripts"
store="$work/store"
sh "$work/setup/scripts/install-tooling" --exact "$pair" "$work/kit/provider.tar" "$provider_sha" "$store"
[[ ! -e $store/active && ! -L $store/active ]] || fail 'exact install unexpectedly set a default'
launcher="$store/fight-tooling"
identity=$("$launcher" discover "$pair" "$required_api" "$caps") || fail 'installed pair did not pass discovery'
printf '%s\n' "$identity" | cmp -s - "$platform.json" || fail 'verified installed identity does not match the immutable proof'
identity=$(jq -c . <<< "$identity")
printf 'Release: %s/releases/tag/%s\nSelection: %s\nSetup SHA-256: %s\n' "$web" "$tag" "$selection" "$setup_sha"
printf 'Runner: %s %s %s (%s)\nRun: %s/%s/actions/runs/%s (attempt %s)\nIdentity: %s\n' \
    "$ImageOS" "$ImageVersion" "$RUNNER_ARCH" "$(uname -m)" "${GITHUB_SERVER_URL:?}" "$GITHUB_REPOSITORY" \
    "${GITHUB_RUN_ID:?}" "$GITHUB_RUN_ATTEMPT" "$identity"
printf 'FIGHT_TOOLING_LAUNCHER=%s\nFIGHT_TOOLING_PAIR=%s\n' "$launcher" "$pair" >> "$GITHUB_ENV"
printf 'selection=%s\npair=%s\nidentity=%s\nlauncher=%s\n' "$selection" "$pair" "$identity" "$launcher" >> "$GITHUB_OUTPUT"
keep=yes
