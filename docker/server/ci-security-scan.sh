#!/usr/bin/env bash
# CI only: brings the production stack up with throw-away secrets (the pieces of ci-smoke.sh), checks the deployment
# security promises, then runs an OWASP ZAP baseline scan against it (as a guest, then signed in as two fake
# accounts created only on this stack: a super admin and a reports viewer) and fails on any High alert.
# The scan targets only the local throw-away stack, which answers to a name that points at 127.0.0.1. Nothing here touches a real server or real data.
# Needs the image already built and tagged: IMAGE_REPO:IMAGE_TAG (default aijtimaeia:prod).
set -euo pipefail

# shellcheck source=docker/server/ci-smoke.sh
source "$(dirname "${BASH_SOURCE[0]}")/ci-smoke.sh"

zap_image="ghcr.io/zaproxy/zaproxy:2.17.0@sha256:9624669db72f54d86c4b46a7064518bd9bf79d8c61a4c31befa9923489f328af"
report_dir="${REPORT_DIR:-$PWD/zap-report}"
# A dotted name: ZAP (Java) sends no TLS server name for plain "localhost", so Caddy would have no certificate to pick.
scan_host="zap.localhost"

check_debug_off() {
    local body
    body="$(curl -sk -H 'Accept: text/html' https://$scan_host/this-page-does-not-exist)"
    if grep -qiE 'whoops|stack trace|vendor/laravel|APP_KEY' <<< "$body"; then
        fail "an error page shows debug detail (APP_DEBUG must be false)"
    fi
    body="$(curl -sk -H 'Accept: application/json' https://$scan_host/this-page-does-not-exist)"
    if grep -qE '"(trace|file|line|exception)"' <<< "$body"; then
        fail "a JSON error shows debug detail (APP_DEBUG must be false)"
    fi
}

check_security_headers() {
    local headers name
    headers="$(curl -skI https://$scan_host/login)"
    for name in Content-Security-Policy Strict-Transport-Security X-Frame-Options X-Content-Type-Options Referrer-Policy Permissions-Policy; do
        grep -qi "^${name}:" <<< "$headers" || fail "the login page sends no $name header"
    done
    if grep -qiE '^(x-powered-by|server): .*(php|[0-9]\.[0-9])' <<< "$headers"; then
        fail "a response header leaks the software or its version"
    fi
}

check_dashboards_closed() {
    local path code
    for path in horizon pulse horizon/api/stats; do
        code="$(curl -sk -o /dev/null -w '%{http_code}' "https://$scan_host/$path")"
        [[ "$code" =~ ^(30[1278]|401|403|404)$ ]] || fail "/$path answered $code to a guest"
    done
}

# run_zap <report subfolder, "." for the root> [session cookie]: with a cookie, ZAP sends it on every request to
# the scan host, so the pages behind the login are spidered and scanned. The scope stays the one local host.
run_zap() {
    local name="$1" cookie="${2:-}" code=0 dir="$report_dir/$1" extra=()
    [[ "$name" == "." ]] && dir="$report_dir"
    mkdir -p "$dir"
    chmod 777 "$dir"
    if [[ -n "$cookie" ]]; then
        extra=(-z "-config replacer.full_list(0).description=session -config replacer.full_list(0).enabled=true -config replacer.full_list(0).matchtype=REQ_HEADER -config replacer.full_list(0).matchstring=Cookie -config replacer.full_list(0).regex=false -config replacer.full_list(0).replacement=$cookie")
    fi
    # -I: warnings (medium and low alerts) do not fail the run; the High count is checked below from the JSON report.
    docker run --rm --network host -v "$dir:/zap/wrk:rw" "$zap_image" \
        zap-baseline.py -t "https://$scan_host/" -J report.json -r report.html -I "${extra[@]}" || code=$?
    [[ "$code" -le 2 ]] || fail "ZAP ($name) exited with $code (an error, not a finding)"
}

check_no_high_alerts() {
    local dir="$1" high
    [[ -f "$dir/report.json" ]] || { fail "ZAP wrote no report in $dir"; return; }
    jq -r '.site[].alerts[] | "\(.riskdesc) \(.name) (\(.instances | length) instance(s))"' "$dir/report.json" || true
    high="$(jq '[.site[].alerts[] | select(.riskcode == "3")] | length' "$dir/report.json")"
    [[ "$high" -eq 0 ]] || fail "ZAP found $high High alert(s) in $dir"
}

# CI only, on this throw-away stack: the accounts are made by a plain PHP snippet run inside the container,
# so nothing in the application code creates users or skips two-factor. Fake credentials, random per run.
create_fake_accounts() {
    local password="$1"
    "${compose[@]}" exec -T app php artisan migrate --force > /dev/null
    "${compose[@]}" exec -T -e ZAP_FAKE_PASSWORD="$password" app php <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
// The production image has no seeders (only migrations), so make the roles here from the app's own enums.
foreach (App\Enums\Permission::cases() as $permission) {
    Spatie\Permission\Models\Permission::findOrCreate($permission->value, 'web');
}
foreach (App\Enums\RoleName::cases() as $roleName) {
    Spatie\Permission\Models\Role::findOrCreate($roleName->value, 'web')->syncPermissions($roleName->defaultPermissions());
}
app(Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
foreach (['zap-admin' => 'super_admin', 'zap-viewer' => 'reports_viewer'] as $username => $role) {
    $user = App\Models\User::query()->create([
        'name' => 'حساب فحص '.$username,
        'username' => $username,
        'password' => getenv('ZAP_FAKE_PASSWORD'),
        'is_active' => true,
        'two_factor_exempt' => true,
        'must_change_password' => false,
    ]);
    $user->assignRole($role);
}
PHP
}

# Prints "<session cookie name>=<value>" for a signed-in session of the given fake account.
login_cookie() {
    local username="$1" password="$2" jar xsrf
    jar="$(mktemp)"
    curl -sk -c "$jar" -o /dev/null "https://$scan_host/login"
    xsrf="$(awk '$6 == "XSRF-TOKEN" {print $7}' "$jar" | sed 's/%3D/=/g')"
    curl -sk -b "$jar" -c "$jar" -o /dev/null -H "X-XSRF-TOKEN: $xsrf" -H 'Accept: application/json' \
        -H 'Content-Type: application/json' \
        --data "{\"username\":\"$username\",\"password\":\"$password\"}" "https://$scan_host/login"
    awk '$6 ~ /[-_]session$/ {print $6 "=" $7}' "$jar" | tail -n 1
    rm -f "$jar"
}

# Confirms the cookie really opens a page behind the login before ZAP spends minutes on it.
cookie_opens_dashboard() {
    local code
    code="$(curl -sk -o /dev/null -w '%{http_code}' -H "Cookie: $1" "https://$scan_host/dashboard")"
    [[ "$code" == "200" ]]
}

run_authenticated_scan() {
    local name="$1" username="$2" password="$3" cookie
    cookie="$(login_cookie "$username" "$password")"
    if [[ -z "$cookie" ]] || ! cookie_opens_dashboard "$cookie"; then
        fail "could not sign in as the fake $name account"
        return
    fi
    run_zap "$name" "$cookie"
    check_no_high_alerts "$report_dir/$name"
}

use_scan_host() {
    sed -i "s|^APP_URL=.*|APP_URL=https://$scan_host|;s|^APP_DOMAIN=.*|APP_DOMAIN=$scan_host|" "$work/.env"
    echo "127.0.0.1 $scan_host" | sudo tee -a /etc/hosts > /dev/null
}

scan_main() {
    prepare
    use_scan_host
    trap cleanup EXIT
    "${compose[@]}" config --quiet
    "${compose[@]}" up -d --wait --wait-timeout 240
    check_debug_off
    check_security_headers
    check_dashboards_closed
    run_zap .
    check_no_high_alerts "$report_dir"
    local fake_password
    fake_password="$(openssl rand -hex 16)"
    create_fake_accounts "$fake_password"
    run_authenticated_scan admin zap-admin "$fake_password"
    run_authenticated_scan viewer zap-viewer "$fake_password"
    [[ "$failures" -eq 0 ]] || { echo "$failures check(s) failed" >&2; exit 1; }
    echo "security scan passed"
}

scan_main "$@"
