#!/usr/bin/env bash
# CI only: brings the production stack up with throw-away secrets (the pieces of ci-smoke.sh), checks the deployment
# security promises, then runs an OWASP ZAP baseline scan against it and fails on any High alert.
# The scan targets only the local throw-away stack at https://localhost. Nothing here touches a real server or real data.
# Needs the image already built and tagged: IMAGE_REPO:IMAGE_TAG (default aijtimaeia:prod).
set -euo pipefail

# shellcheck source=docker/server/ci-smoke.sh
source "$(dirname "${BASH_SOURCE[0]}")/ci-smoke.sh"

zap_image="ghcr.io/zaproxy/zaproxy:2.17.0@sha256:9624669db72f54d86c4b46a7064518bd9bf79d8c61a4c31befa9923489f328af"
report_dir="${REPORT_DIR:-$PWD/zap-report}"

check_debug_off() {
    local body
    body="$(curl -sk -H 'Accept: text/html' https://localhost/this-page-does-not-exist)"
    if grep -qiE 'whoops|stack trace|vendor/laravel|APP_KEY' <<< "$body"; then
        fail "an error page shows debug detail (APP_DEBUG must be false)"
    fi
    body="$(curl -sk -H 'Accept: application/json' https://localhost/this-page-does-not-exist)"
    if grep -qE '"(trace|file|line|exception)"' <<< "$body"; then
        fail "a JSON error shows debug detail (APP_DEBUG must be false)"
    fi
}

check_security_headers() {
    local headers name
    headers="$(curl -skI https://localhost/login)"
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
        code="$(curl -sk -o /dev/null -w '%{http_code}' "https://localhost/$path")"
        [[ "$code" =~ ^(30[1278]|401|403|404)$ ]] || fail "/$path answered $code to a guest"
    done
}

run_zap() {
    local code=0
    mkdir -p "$report_dir"
    chmod 777 "$report_dir"
    # -I: warnings (medium and low alerts) do not fail the run; the High count is checked below from the JSON report.
    docker run --rm --network host -v "$report_dir:/zap/wrk:rw" "$zap_image" \
        zap-baseline.py -t https://localhost -J report.json -r report.html -I || code=$?
    [[ "$code" -le 2 ]] || fail "ZAP exited with $code (an error, not a finding)"
}

check_no_high_alerts() {
    local high
    [[ -f "$report_dir/report.json" ]] || { fail "ZAP wrote no report"; return; }
    jq -r '.site[].alerts[] | "\(.riskdesc) \(.name) (\(.instances | length) instance(s))"' "$report_dir/report.json" || true
    high="$(jq '[.site[].alerts[] | select(.riskcode == "3")] | length' "$report_dir/report.json")"
    [[ "$high" -eq 0 ]] || fail "ZAP found $high High alert(s)"
}

scan_main() {
    prepare
    trap cleanup EXIT
    "${compose[@]}" config --quiet
    "${compose[@]}" up -d --wait --wait-timeout 240
    check_debug_off
    check_security_headers
    check_dashboards_closed
    run_zap
    check_no_high_alerts
    [[ "$failures" -eq 0 ]] || { echo "$failures check(s) failed" >&2; exit 1; }
    echo "security scan passed"
}

scan_main "$@"
