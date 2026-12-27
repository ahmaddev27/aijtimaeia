#!/usr/bin/env bash
# CI only: brings the production stack up with throw-away secrets and checks the deployment promises
# (docs/DEPLOYMENT.md). Needs the image already built and tagged: IMAGE_REPO:IMAGE_TAG (default aijtimaeia:prod).
# Nothing here touches a real server or real data.
set -euo pipefail

repo_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
image_repo="${IMAGE_REPO:-aijtimaeia}"
image_tag="${IMAGE_TAG:-prod}"
work="$(mktemp -d)"
db_password="$(openssl rand -hex 16)"
redis_password="$(openssl rand -hex 16)"
app_key="base64:$(openssl rand -base64 32)"
failures=0
production_compose=()
compose=()
services=(caddy app horizon scheduler pulse pulse-check mysql redis)

# shellcheck source=docker/server/ci-backup-drill.sh
source "$repo_root/docker/server/ci-backup-drill.sh"

fail() {
    echo "FAIL: $*" >&2
    failures=$((failures + 1))
}

prepare() {
    mkdir -p "$work/caddy/data" "$work/caddy/config"
    cp -r "$repo_root/docker" "$work/docker"
    sudo chown -R 10001:10001 "$work/caddy"
    cat > "$work/.env" <<ENV
APP_NAME=smoke
APP_KEY=${app_key}
APP_URL=https://localhost
APP_BUSINESS_TIMEZONE=Europe/Bucharest
APP_DOMAIN=localhost
CADDY_DATA_DIR=${work}/caddy
DB_DATABASE=smoke
DB_USERNAME=smoke
DB_PASSWORD=${db_password}
REDIS_PASSWORD=${redis_password}
ENV
    printf 'APP_IMAGE_REPO=%s\nIMAGE_TAG=%s\n' "$image_repo" "$image_tag" > "$work/.deploy.env"
    production_compose=(docker compose --env-file "$work/.env" --env-file "$work/.deploy.env" -f "$work/docker/compose.prod.yml")
    compose=("${production_compose[@]}" -f "$work/docker/server/ci-ports.yml")
}

cleanup() {
    "${compose[@]}" logs --no-color --tail=60 || true
    docker rm -f "$drill_restore_container" > /dev/null 2>&1 || true
    "${compose[@]}" down -v --remove-orphans || true
    sudo rm -rf "$work"
}

# ci-ports.yml replaces the ports of caddy, so the production file is also asked on its own what it publishes.
# shellcheck disable=SC2016  # the braces are a docker template, not shell expansions
check_published_ports() {
    local declared ports
    declared="$("${production_compose[@]}" config --format json | jq -r '[.services[].ports[]?.published] | sort | join(" ")')"
    [[ "$declared" == "443 80" ]] || fail "compose.prod.yml publishes '$declared', expected only '443 80'"
    ports="$(docker ps -q --filter label=com.docker.compose.project=aijtimaeia \
        | xargs docker inspect -f '{{range $p, $b := .NetworkSettings.Ports}}{{range $b}}{{.HostPort}}{{"\n"}}{{end}}{{end}}' \
        | sort -nu | grep -v '^$' | tr '\n' ' ')"
    [[ "$ports" == "80 443 " ]] || fail "published host ports are '$ports', expected only '80 443'"
}

check_non_root() {
    local service uid
    for service in "${services[@]}"; do
        uid="$("${compose[@]}" exec -T "$service" id -u)"
        [[ "$uid" != "0" ]] || fail "$service runs as root"
    done
}

check_healthy() {
    local service status
    for service in "${services[@]}"; do
        status="$(docker inspect -f '{{.State.Health.Status}}' "$("${compose[@]}" ps -q "$service")")"
        [[ "$status" == "healthy" ]] || fail "$service health is $status"
    done
}

# The shared public volume is filled once by public-init, then mounted read-only everywhere else.
# shellcheck disable=SC2016  # the braces are a docker template, not shell expansions
check_public_read_only() {
    local service id writable init_id init_state
    for service in app caddy; do
        id="$("${compose[@]}" ps -q "$service")"
        writable="$(docker inspect -f '{{range .Mounts}}{{if eq .Destination "/var/www/html/public"}}{{.RW}}{{end}}{{end}}' "$id")"
        [[ "$writable" == "false" ]] || fail "$service mounts public as writable ($writable)"
    done
    "${compose[@]}" exec -T app sh -c 'touch /var/www/html/public/probe.php' 2> /dev/null && fail "app could write a file into public"
    "${compose[@]}" exec -T app test -f /var/www/html/public/index.php || fail "public volume was not filled from the image"
    "${compose[@]}" exec -T app test -d /var/www/html/public/build || fail "public volume has no build assets"
    init_id="$("${compose[@]}" ps -q -a public-init)"
    init_state="$(docker inspect -f '{{.State.Status}}/{{.State.ExitCode}}' "$init_id")"
    [[ "$init_state" == "exited/0" ]] || fail "public-init is $init_state, expected exited/0"
    return 0
}

# The PWA needs the service worker at the site root, next to the offline page it precaches (issue 311).
check_service_worker() {
    local headers code
    local path
    for path in /sw.js /sw-offline.js /offline.html; do
        code="$(curl -sk -o /dev/null -w '%{http_code}' "https://localhost$path")"
        [[ "$code" == "200" ]] || fail "https $path answered $code, expected 200"
    done
    headers="$(curl -sk -D - -o /dev/null https://localhost/sw.js)"
    grep -qiE '^content-type:.*javascript' <<< "$headers" || fail "/sw.js is not served as JavaScript"
    grep -qiE '^cache-control:.*no-cache' <<< "$headers" || fail "/sw.js may be cached: browsers would miss service worker updates"
    return 0
}

check_redis_password_not_in_argv() {
    local cmdline
    cmdline="$("${compose[@]}" exec -T redis sh -c 'cat /proc/1/cmdline | tr "\0" " "')"
    [[ "$cmdline" != *"$redis_password"* ]] || fail "the redis password is visible in the process arguments"
    "${compose[@]}" exec -T redis sh -c 'redis-cli ping' | grep -q PONG || fail "redis-cli with REDISCLI_AUTH cannot ping"
    "${compose[@]}" exec -T -e REDISCLI_AUTH= redis redis-cli ping 2>&1 | grep -qi 'NOAUTH\|Authentication' || fail "redis answered without a password"
    return 0
}

check_memory_limits() {
    local service limit
    for service in "${services[@]}"; do
        limit="$(docker inspect -f '{{.HostConfig.Memory}}' "$("${compose[@]}" ps -q "$service")")"
        [[ "$limit" -gt 0 ]] || fail "$service has no memory limit"
    done
}

# One line per network the service joined: "<name> <true|false>" (true = internal-only).
service_networks() {
    local service="$1" id network
    id="$("${compose[@]}" ps -q "$service")"
    # shellcheck disable=SC2016  # the braces are a docker template, not shell expansions
    for network in $(docker inspect -f '{{range $name, $_ := .NetworkSettings.Networks}}{{$name}} {{end}}' "$id"); do
        printf '%s %s\n' "$network" "$(docker network inspect -f '{{.Internal}}' "$network")"
    done
}

# mysql and redis have no route out; horizon runs the backup job and needs one (#326).
check_network_isolation() {
    local service networks
    for service in mysql redis; do
        networks="$(service_networks "$service")"
        [[ "$networks" != *" false"* ]] || fail "$service is on a network with a route to the outside"
        [[ "$networks" == *" true"* ]] || fail "$service is not on an internal network"
    done
    networks="$(service_networks horizon)"
    [[ "$networks" == *" false"* ]] || fail "horizon runs the backup job but has no network with outbound access"
}

# shellcheck disable=SC2016  # the braces are a docker template, not shell expansions
check_pids_and_logging() {
    local service id
    for service in "${services[@]}"; do
        id="$("${compose[@]}" ps -q "$service")"
        [[ "$(docker inspect -f '{{.HostConfig.PidsLimit}}' "$id")" -gt 0 ]] || fail "$service has no pids limit"
        [[ "$(docker inspect -f '{{.HostConfig.LogConfig.Type}}' "$id")" == "journald" ]] || fail "$service does not log to journald"
    done
}

check_default_headers() {
    local headers name
    headers="$(curl -sk -D - -o /dev/null https://localhost/robots.txt)"
    for name in x-content-type-options x-frame-options referrer-policy permissions-policy strict-transport-security; do
        grep -qi "^$name:" <<< "$headers" || fail "static response lacks $name"
    done
    headers="$(curl -sk -D - -o /dev/null https://localhost/.env)"
    grep -qi '^x-content-type-options:' <<< "$headers" || fail "a 404 lacks the default headers"
}

check_https_redirect() {
    local code location
    code="$(curl -s -o /dev/null -w '%{http_code}' http://localhost/)"
    location="$(curl -s -o /dev/null -w '%{redirect_url}' http://localhost/)"
    [[ "$code" =~ ^30[1278]$ && "$location" == https://* ]] || fail "http answered $code to '$location', expected a redirect to https"
    code="$(curl -sk -o /dev/null -w '%{http_code}' https://localhost/up)"
    [[ "$code" == "200" ]] || fail "https /up answered $code"
}

# shellcheck disable=SC2016  # the braces are a docker template, not shell expansions
check_restart_after_kill() {
    local service id status=""
    for service in app redis; do
        id="$("${compose[@]}" ps -q "$service")"
        # docker kill counts as a manual stop and disables the restart policy, so crash the process instead.
        sudo kill -9 "$(docker inspect -f '{{.State.Pid}}' "$id")"
        for _ in $(seq 1 40); do
            status="$(docker inspect -f '{{.State.Status}}/{{.State.Health.Status}}' "$id" 2> /dev/null || true)"
            [[ "$status" == "running/healthy" ]] && break
            sleep 3
        done
        [[ "$status" == "running/healthy" ]] || fail "$service did not come back after a kill (state $status)"
    done
}

check_slow_log_private() {
    local state
    INSTALL_DIR="$work" "$repo_root/docker/server/rotate-slow-log.sh" || fail "slow log rotation failed"
    state="$("${compose[@]}" exec -T mysql stat -c '%a %U' /var/lib/mysql/slow.log 2> /dev/null || true)"
    [[ "$state" == "600 mysql" ]] || fail "slow.log is '$state', expected mode 600 owned by mysql"
    "${compose[@]}" exec -T mysql test -f /var/lib/mysql/slow.log.1 || fail "rotation left no slow.log.1"
}

check_image_has_no_secrets() {
    local image="$image_repo:$image_tag" haystack secret
    haystack="$(docker history --no-trunc "$image"; docker inspect "$image")"
    for secret in "$app_key" "$db_password" "$redis_password"; do
        if grep -qF -- "$secret" <<< "$haystack"; then
            fail "the image metadata holds a secret value"
        fi
    done
    docker run --rm --entrypoint sh "$image" -c 'test ! -e /var/www/html/.env' || fail "the image holds a .env file"
    if docker run --rm --entrypoint sh "$image" -c 'env' | grep -qE '^(APP_KEY|DB_PASSWORD|REDIS_PASSWORD)='; then
        fail "the image sets a secret in its environment"
    fi
}

main() {
    prepare
    trap cleanup EXIT
    "${compose[@]}" config --quiet
    backup_drill_prepare
    "${compose[@]}" up -d --wait --wait-timeout 240
    check_published_ports
    check_non_root
    check_healthy
    check_https_redirect
    check_public_read_only
    check_service_worker
    check_redis_password_not_in_argv
    check_memory_limits
    check_network_isolation
    check_pids_and_logging
    check_default_headers
    check_slow_log_private
    check_image_has_no_secrets
    check_backup_roundtrip
    check_restart_after_kill
    [[ "$failures" -eq 0 ]] || { echo "$failures check(s) failed" >&2; exit 1; }
    echo "all smoke checks passed"
}

# Sourced by docker/server/ci-security-scan.sh, which reuses prepare, cleanup and the checks above.
if [[ "${BASH_SOURCE[0]}" == "$0" ]]; then
    main "$@"
fi
