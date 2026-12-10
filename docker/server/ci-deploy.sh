#!/usr/bin/env bash
# The ONLY thing the `ci-deploy` SSH user can run (sshd ForceCommand + the key's command= option, set up by
# harden.sh). Installed as /usr/local/sbin/ci-deploy, owned by root. The client may only ask for
# `deploy <full commit sha>`; the image repository and the install path never come from the client.
#
# stdin: line 1 = GitHub actor, line 2 = the job's short-lived GITHUB_TOKEN. Neither is printed or logged.
# Exit codes: 2 = request refused, otherwise whatever ci-deploy-run returns.
set -euo pipefail
export LC_ALL=C
# A dropped connection must not interrupt the hand-off: the detached deploy finishes either way.
# Only HUP: an ignored SIGPIPE would be inherited by everything started below.
trap '' HUP

# Paths are fixed. Only the CI test (which sets CI_DEPLOY_TEST=1 itself) may move them.
if [[ "${CI_DEPLOY_TEST:-}" == "1" ]]; then
    conf="${CI_DEPLOY_CONF:-/etc/ci-deploy.conf}"
    run_script="${CI_DEPLOY_RUN:-/usr/local/sbin/ci-deploy-run}"
else
    conf="/etc/ci-deploy.conf"
    run_script="/usr/local/sbin/ci-deploy-run"
fi
tag_pattern='^[0-9a-f]{40}$'

log() {
    logger -t ci-deploy -- "$*" || true
}

refuse() {
    echo "refused: $1" >&2
    log "tag=${tag:-none} result=refused reason=$1"
    exit 2
}

conf_value() {
    local line
    line="$(grep -E "^$1=" "$conf" | tail -n 1 || true)"
    printf '%s' "${line#*=}"
}

parse_request() {
    local request="${SSH_ORIGINAL_COMMAND:-}" verb extra
    [[ -n "$request" ]] || refuse "empty command"
    [[ "$request" =~ ^[a-z]+\ [0-9a-f]+$ ]] || refuse "malformed command"
    read -r verb tag extra <<< "$request"
    [[ "$verb" == "deploy" && -z "$extra" ]] || refuse "unknown command"
    [[ "$tag" =~ $tag_pattern ]] || refuse "invalid tag"
}

read_credentials() {
    local actor="" token=""
    IFS= read -r -t 10 actor || true
    IFS= read -r -t 10 token || true
    [[ "$actor" =~ ^[A-Za-z0-9][A-Za-z0-9-]{0,38}(\[bot\])?$ ]] || refuse "missing or invalid actor"
    # GitHub job tokens are opaque and their length changes (about 520 characters since 2026), so only the
    # bounds and the absence of spaces and control characters are checked. LC_ALL=C keeps [:graph:] to ASCII.
    if (( ${#token} < 20 || ${#token} > 4096 )) || [[ ! "$token" =~ ^[[:graph:]]+$ ]]; then
        refuse "missing or invalid token"
    fi
    github_actor="$actor"
    github_token="$token"
}

tag=""
github_actor=""
github_token=""
parse_request
read_credentials

admin_user="$(conf_value ADMIN_USER)"
[[ "$admin_user" =~ ^[a-z_][a-z0-9_-]*$ ]] || refuse "server configuration is incomplete"

log "tag=$tag result=started"
status=0
printf '%s\n%s\n' "$github_actor" "$github_token" \
    | sudo -n -u "$admin_user" "$run_script" "$tag" || status=$?
log "tag=$tag result=exit-$status"
exit "$status"
