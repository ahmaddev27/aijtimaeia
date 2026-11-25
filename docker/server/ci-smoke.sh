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
compose=()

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
APP_DOMAIN=localhost
CADDY_DATA_DIR=${work}/caddy
DB_DATABASE=smoke
DB_USERNAME=smoke
DB_PASSWORD=${db_password}
REDIS_PASSWORD=${redis_password}
ENV
    printf 'APP_IMAGE_REPO=%s\nIMAGE_TAG=%s\n' "$image_repo" "$image_tag" > "$work/.deploy.env"
    compose=(docker compose --env-file "$work/.env" --env-file "$work/.deploy.env" -f "$work/docker/compose.prod.yml")
}

cleanup() {
    "${compose[@]}" logs --no-color --tail=60 || true
    docker rm -f "$drill_restore_container" > /dev/null 2>&1 || true
    "${compose[@]}" down -v --remove-orphans || true
    sudo rm -rf "$work"
}

# shellcheck disable=SC2016  # the braces are a docker template, not shell expansions
check_published_ports() {
    local ports
    ports="$(docker ps -q --filter label=com.docker.compose.project=aijtimaeia \
        | xargs docker inspect -f '{{range $p, $b := .NetworkSettings.Ports}}{{range $b}}{{.HostPort}}{{"\n"}}{{end}}{{end}}' \
        | sort -nu | grep -v '^$' | tr '\n' ' ')"
    [[ "$ports" == "80 443 " ]] || fail "published host ports are '$ports', expected only '80 443'"
}

check_non_root() {
    local service uid
    for service in caddy app horizon scheduler mysql redis; do
        uid="$("${compose[@]}" exec -T "$service" id -u)"
        [[ "$uid" != "0" ]] || fail "$service runs as root"
    done
}

check_healthy() {
    local service status
    for service in caddy app horizon scheduler mysql redis; do
        status="$(docker inspect -f '{{.State.Health.Status}}' "$("${compose[@]}" ps -q "$service")")"
        [[ "$status" == "healthy" ]] || fail "$service health is $status"
    done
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
