#!/usr/bin/env bash
# CI only: brings the production stack up with throw-away secrets (the pieces of ci-smoke.sh), checks the deployment
# security promises, then runs an OWASP ZAP baseline scan against it (as a guest, then signed in as two fake
# accounts created only on this stack: a super admin and a reports viewer) and fails on any High alert.
# The signed-in scans are fed the app's own page URLs, built from the route list, because the spider runs no JavaScript and
# an Inertia app has almost no plain links (#117). The script then checks from the proxy's access log that ZAP reached them.
# The scan targets only the local throw-away stack, which answers to a name that points at 127.0.0.1. Nothing here touches a real server or real data.
# Needs the image already built and tagged: IMAGE_REPO:IMAGE_TAG (default aijtimaeia:prod).
set -euo pipefail

# shellcheck source=docker/server/ci-smoke.sh
source "$(dirname "${BASH_SOURCE[0]}")/ci-smoke.sh"

zap_image="ghcr.io/zaproxy/zaproxy:2.17.0@sha256:9624669db72f54d86c4b46a7064518bd9bf79d8c61a4c31befa9923489f328af"
report_dir="${REPORT_DIR:-$PWD/zap-report}"
paths_file=""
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

# Guest scan: the baseline spider and passive rules against the login page, no session. The signed-in scans use
# run_zap_authenticated below. -I: warnings do not fail the run; the High count is checked from the JSON report.
run_zap() {
    local code=0
    mkdir -p "$report_dir"
    chmod 777 "$report_dir"
    docker run --rm --network host -v "$report_dir:/zap/wrk:rw" "$zap_image" \
        zap-baseline.py -t "https://$scan_host/" -J report.json -r report.html -I || code=$?
    [[ "$code" -le 2 ]] || fail "ZAP (guest) exited with $code (an error, not a finding)"
}

# GET routes a signed-in person can open, as paths: no downloads, no QR or letter files, no framework or
# dashboard routes. {param} becomes the fake id 1 (those show pages answer 404 on an empty database, which still
# exercises the not-found path); an optional {param?} is dropped.
excluded_routes='^(_|up$|storage|horizon|pulse|livewire|sanctum|broadcasting)|export|letter|qr-code|logout'
# shellcheck disable=SC2016  # the $ in the sed address is the last line, not a shell expansion
list_scan_paths() {
    "${compose[@]}" exec -T app php artisan route:list --json --method=GET \
        | sed -n '/^\[/,$p' \
        | jq -r '.[].uri' \
        | grep -vE "$excluded_routes" \
        | sed -E 's#\{[^}]*\?\}##g; s#\{[^}]*\}#1#g; s#/+$##; s#^#/#' \
        | sort -u
}

# A ZAP automation plan: send the cookie on every request, request every listed page, spider from there, wait for
# the passive scan, write the report. The scope stays the one local host.
write_zap_plan() {
    local dir="$1" cookie="$2" path
    {
        cat <<PLAN
env:
  contexts:
    - name: app
      urls: ["https://$scan_host/"]
      includePaths: ["https://$scan_host/.*"]
  parameters:
    failOnError: true
    progressToStdout: true
jobs:
  - type: replacer
    parameters:
      deleteAllRules: true
    rules:
      - description: session
        matchType: req_header
        matchString: Cookie
        matchRegex: false
        replacementString: "$cookie"
  - type: requestor
    requests:
PLAN
        while IFS= read -r path; do
            printf '      - url: "https://%s%s"\n        method: GET\n' "$scan_host" "$path"
        done < "$paths_file"
        cat <<PLAN
  - type: spider
    parameters:
      context: app
      maxDuration: 3
  - type: passiveScan-wait
    parameters:
      maxDuration: 5
  - type: report
    parameters:
      template: traditional-json
      reportDir: /zap/wrk
      reportFile: report
  - type: report
    parameters:
      template: traditional-html
      reportDir: /zap/wrk
      reportFile: report
PLAN
    } > "$dir/plan.yaml"
}

run_zap_authenticated() {
    local name="$1" cookie="$2" code=0 dir="$report_dir/$1"
    mkdir -p "$dir"
    chmod 777 "$dir"
    write_zap_plan "$dir" "$cookie"
    docker run --rm --network host -v "$dir:/zap/wrk:rw" "$zap_image" \
        zap.sh -cmd -autorun /zap/wrk/plan.yaml || code=$?
    rm -f "$dir/plan.yaml"
    cp "$paths_file" "$dir/urls.txt"
    [[ "$code" -eq 0 ]] || fail "ZAP ($name) exited with $code (an error, not a finding)"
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

# Prints "<status> <path>" for every GET the proxy answered since the given time (its access log is JSON).
served_requests() {
    "${compose[@]}" logs --no-color --no-log-prefix --since "$1" caddy \
        | jq -Rr 'fromjson? | select(.request.method == "GET") | "\(.status) \(.request.uri)"'
}

# A signed-in page answers 200 with the Inertia payload, not a redirect to the login page.
check_page_is_signed_in() {
    local cookie="$1" path="$2" out code
    out="$(mktemp)"
    code="$(curl -sk -o "$out" -w '%{http_code}' -H "Cookie: $cookie" "https://$scan_host$path")"
    if [[ "$code" != "200" ]] || ! grep -q 'data-page' "$out"; then
        fail "$path did not open as a signed-in page (status $code)"
    fi
    rm -f "$out"
}

# Fails unless ZAP requested at least 90 percent of the listed pages and got 200 for at least $3 percent.
check_zap_coverage() {
    local name="$1" since="$2" served total=0 attempted=0 ok=0 path
    served="$(served_requests "$since")"
    while IFS= read -r path; do
        total=$((total + 1))
        grep -qE "^[0-9]{3} ${path}\$" <<< "$served" && attempted=$((attempted + 1))
        grep -qxF "200 $path" <<< "$served" && ok=$((ok + 1))
        grep -qE "^[0-9]{3} ${path}\$" <<< "$served" || echo "not requested ($name): $path"
    done < "$paths_file"
    echo "ZAP coverage ($name): $attempted of $total listed pages requested, $ok answered 200"
    [[ $((attempted * 100)) -ge $((total * 90)) ]] || fail "ZAP ($name) requested only $attempted of $total listed pages"
    [[ $((ok * 100)) -ge $((total * ${3:-0})) ]] || fail "ZAP ($name) got 200 for only $ok of $total listed pages"
}

# run_authenticated_scan <label> <username> <password> <min percent of pages that answer 200>
run_authenticated_scan() {
    local name="$1" username="$2" password="$3" min_ok="$4" cookie since
    cookie="$(login_cookie "$username" "$password")"
    if [[ -z "$cookie" ]] || ! check_page_is_signed_in "$cookie" /dashboard; then
        fail "could not sign in as the fake $name account"
        return
    fi
    check_page_is_signed_in "$cookie" /settings/profile
    sleep 1
    since="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
    run_zap_authenticated "$name" "$cookie"
    check_no_high_alerts "$report_dir/$name"
    check_zap_coverage "$name" "$since" "$min_ok"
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
    run_zap
    check_no_high_alerts "$report_dir"
    local fake_password
    fake_password="$(openssl rand -hex 16)"
    create_fake_accounts "$fake_password"
    paths_file="$work/zap-paths.txt"
    list_scan_paths > "$paths_file"
    [[ "$(wc -l < "$paths_file")" -ge 20 ]] || fail "the route list gave only $(wc -l < "$paths_file") page URLs"
    run_authenticated_scan admin zap-admin "$fake_password" 50
    run_authenticated_scan viewer zap-viewer "$fake_password" 0
    [[ "$failures" -eq 0 ]] || { echo "$failures check(s) failed" >&2; exit 1; }
    echo "security scan passed"
}

scan_main "$@"
