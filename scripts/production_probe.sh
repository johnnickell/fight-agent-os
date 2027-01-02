#!/usr/bin/env bash
set -euo pipefail

if [[ $# != 3 || ! $1 =~ ^sha256:[0-9a-f]{64}$ ]]; then
    printf 'Usage (from the app root): %s OCI_INDEX_DIGEST COMMIT CALVER\n' "$0" >&2
    exit 2
fi
image=$1 commit=$2 version=$3
if ! platform=$(docker image inspect --format '{{.Os}}/{{.Architecture}}' "$image" 2>/dev/null) ||
    ! labels=$(docker image inspect --platform "$platform" \
        --format '{{index .Config.Labels "org.opencontainers.image.revision"}} {{index .Config.Labels "org.opencontainers.image.version"}}' \
        "$image" 2>/dev/null); then
    echo 'Cannot inspect the candidate by OCI index. Load the build into the local containerd image store.' >&2
    exit 1
fi
if [[ $labels != "$commit $version" ]]; then
    echo 'Candidate revision or version label does not match. Check the commit and CalVer used to build it.' >&2
    exit 1
fi
if ! composer_lock=$(sha256sum 2>/dev/null < composer.lock) ||
    ! client_lock=$(sha256sum 2>/dev/null < client/package-lock.json); then
    echo 'Cannot hash the source locks. Run from the app root with sha256sum installed.' >&2
    exit 1
fi
expected_locks=$(printf '%s  composer.lock\n%s  /usr/share/fight/client/package-lock.json' \
    "${composer_lock%% *}" "${client_lock%% *}")
if ! packaged_locks=$(docker run --rm --pull never --platform "$platform" --network none \
    --read-only --cap-drop ALL --security-opt no-new-privileges --entrypoint cat \
    "$image" /usr/share/fight/locks.sha256 2>/dev/null) || [[ $packaged_locks != "$expected_locks" ]]; then
    echo 'Candidate lock hashes are unreadable or do not match. Check the build and source checkout.' >&2
    exit 1
fi

tmp=$(mktemp -d "${TMPDIR:-/tmp}/fight-package.XXXXXXXX")
network='' postgres='' fpm='' nginx=''
cleanup() {
    local status=$? container
    trap - EXIT
    for container in "$nginx" "$fpm" "$postgres"; do
        if [[ -n $container ]]; then docker rm -fv "$container" >/dev/null || status=1; fi
    done
    if [[ -n $network ]]; then docker network rm "$network" >/dev/null || status=1; fi
    rm -rf -- "$tmp" || status=1
    exit "$status"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

origin=https://candidate.test
postgres_image=postgres:17.12-bookworm@sha256:40865bc877a289da75963d97d72b59633f639fc5af7a4e856bfa3714cae5b536
password=$(openssl rand -hex 32)
(
    umask 077
    printf 'POSTGRES_DB=candidate\nPOSTGRES_USER=candidate\nPOSTGRES_PASSWORD=%s\n' "$password" > "$tmp/postgres.env"
    printf 'DATABASE_URL=postgresql://candidate:%s@db:5432/candidate\n' "$password" > "$tmp/migration.env"
    cp "$tmp/migration.env" "$tmp/fpm.env"
    printf '%s\n' \
        'APP_ENV=production' 'APP_DEBUG=false' 'APP_AUTH_TRANSPORT=direct' 'APP_AUTH_TRUSTED_PROXIES=[]' \
        "APP_BROWSER_ORIGIN=$origin" "APP_ACTIVATION_ORIGIN=$origin" 'APP_ACTIVATION_PATH=/activate' \
        "APP_PASSWORD_RESET_ORIGIN=$origin" 'APP_PASSWORD_RESET_PATH=/reset-password/complete' \
        'APP_AUTH_NETWORK_LIMIT=20' 'APP_AUTH_ENDPOINT_LIMIT=300' \
        'APP_INVITATION_RATE_WINDOW=60' 'APP_INVITATION_RATE_ISSUE_LIMIT=10' 'APP_INVITATION_RATE_STATUS_LIMIT=60' \
        'APP_INVITATION_RATE_CAPACITY=10000' 'APP_INVITATION_RATE_RETRY_LIMIT=5' \
        'APP_INVITATION_RATE_RESEND_LIMIT=3' 'APP_INVITATION_RATE_CORRECT_LIMIT=3' \
        'APP_CREDENTIAL_DELIVERY_ADAPTER=resend' 'APP_RESEND_FROM=candidate@example.invalid' \
        "APP_RESEND_API_KEY=re_$(openssl rand -hex 32)" >> "$tmp/fpm.env"
    for key in APP_CSRF_MAC_KEY APP_ACTIVATION_RATE_KEY APP_AUTH_RATE_KEY APP_CREDENTIAL_DELIVERY_KEY; do
        printf '%s=%s\n' "$key" "$(openssl rand -hex 32)" >> "$tmp/fpm.env"
    done
    printf 'APP_ACCESS_TOKEN_CONFIG={"algorithm":"HS256","issuer":"%s","audience":"candidate","active_kid":"ci","keys":[{"kid":"ci","secret_hex":"%s"}]}\n' \
        "$origin" "$(openssl rand -hex 32)" >> "$tmp/fpm.env"
)
# Keep disposable TLS material in the private directory; the unprivileged NGINX UID reads the bind mounts.
openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj '/CN=candidate.test' \
    -addext 'subjectAltName=DNS:candidate.test' -keyout "$tmp/tls.key" -out "$tmp/tls.crt" >/dev/null 2>&1
chmod 644 "$tmp/tls.key" "$tmp/tls.crt"

network=$(docker network create "${tmp##*/}")
postgres=$(docker run --detach --network "$network" --network-alias db --env-file "$tmp/postgres.env" "$postgres_image")
ready=false
for ((attempt=0; attempt<40; attempt++)); do
    if docker exec "$postgres" pg_isready -q -h 127.0.0.1 -U candidate -d candidate; then ready=true; break; fi
    sleep 1
done
if [[ $ready != true ]]; then echo 'Candidate PostgreSQL did not become ready.' >&2; exit 1; fi

runtime=(--pull never --platform "$platform" --read-only --tmpfs '/tmp:rw,nosuid,nodev,size=64m'
    --cap-drop ALL --security-opt no-new-privileges --memory 512m --cpus 2)
if ! docker run --rm "${runtime[@]}" --network "$network" --env-file "$tmp/migration.env" \
    --entrypoint php "$image" vendor/bin/doctrine-migrations migrate --no-interaction > "$tmp/migrations.log" 2>&1; then
    echo 'Packaged database migrations failed.' >&2
    exit 1
fi
fpm=$(docker run --detach "${runtime[@]}" --network "$network" --network-alias php --env-file "$tmp/fpm.env" "$image" fpm)
nginx=$(docker run --detach "${runtime[@]}" --network "$network" --publish 127.0.0.1::8443 \
    --mount "type=bind,src=$tmp/tls.crt,dst=/run/secrets/tls.crt,readonly" \
    --mount "type=bind,src=$tmp/tls.key,dst=/run/secrets/tls.key,readonly" \
    --env "APP_BROWSER_ORIGIN=$origin" "$image" nginx)
if ! listener=$(docker port "$nginx" 8443/tcp) || [[ ! $listener =~ ^127\.0\.0\.1:[0-9]+$ ]]; then
    docker logs "$nginx" >&2
    exit 1
fi
request=(curl -q --noproxy '*' --silent --show-error --fail --max-time 5 --cacert "$tmp/tls.crt"
    --connect-to "candidate.test:443:$listener")
# Retry TLS startup errors only for the readiness GET; curl resets partial output with --output.
"${request[@]}" --retry 15 --retry-delay 1 --retry-max-time 15 --retry-all-errors \
    --output "$tmp/root.html" "$origin/" || {
    printf 'Packaged HTTPS did not become ready (curl exit %s, FPM=%s, NGINX=%s).\n' "$?" \
        "$(docker inspect --format '{{.State.Status}}:{{.State.ExitCode}}' "$fpm")" \
        "$(docker inspect --format '{{.State.Status}}:{{.State.ExitCode}}' "$nginx")" >&2
    exit 1
}
grep -q 'id="runtime-config"' "$tmp/root.html"
asset=$(grep -Eo 'type="module" src="/build/[A-Za-z0-9._/-]+\.js"' "$tmp/root.html")
asset=${asset#*src=\"}
"${request[@]}" --output "$tmp/client.js" "$origin${asset%\"}"
test -s "$tmp/client.js"
"${request[@]}" --header 'Sec-Fetch-Site: same-origin' "$origin/api/v1/auth/csrf" | jq -e '.status == "success" and (.data.proof | length > 0)' >/dev/null
"${request[@]}" --header 'Sec-Fetch-Site: same-origin' "$origin/api/v1/validations/login" | jq -e '.status == "success" and .data.form_name == "login"' >/dev/null

docker run --rm "${runtime[@]}" --network none --entrypoint php "$image" -r '
    require "vendor/autoload.php";
    $corpus = new App\Adapter\Security\Password\LocalCompromisedPasswords("resources/passwords/common.sha256");
    $hashing = new App\Adapter\Security\Password\Argon2idPasswords();
    exit($corpus->isCompromised("password") && $hashing->validate("fixture", $hashing->hash("fixture")) ? 0 : 1);
'
echo 'Packaged HTTPS browser shell and bundle, CSRF, login validation, corpus and Argon2id passed.'
