#!/usr/bin/env bash
# Installed as /usr/local/sbin/aijtimaeia-autodeploy and run about every minute by a systemd timer, as the
# admin user. The server pulls: it asks GitHub for the head of main and deploys it once CI has published the
# image for that commit. Nothing connects to the server, and no credential is stored or sent anywhere.
#
# It does nothing (exit 0) when: another deploy holds the lock, main has not moved since the last attempt, or
# the image is not there yet. A missing image means CI is still building, or its tests failed; a commit whose
# tests failed has no image and is never deployed.
# The commit is recorded after every attempt that reached a verdict, successful or not, so a broken release is
# not retried every minute, and a manual rollback (deploy.sh with an older tag) stays until main moves again.
# Exit 75 from deploy-commit (a transient GitHub or network failure before deploy.sh ran) is not a verdict:
# nothing is recorded and the next run tries again.
set -euo pipefail
export LC_ALL=C

lib="/usr/local/lib/aijtimaeia/autodeploy-common.sh"
deploy_commit="/usr/local/sbin/aijtimaeia-deploy-commit"
git_base="https://github.com"
if [[ "${AUTODEPLOY_TEST:-}" == "1" ]]; then
    lib="${AUTODEPLOY_LIB:-$lib}"
    deploy_commit="${AUTODEPLOY_DEPLOY_COMMIT:-$deploy_commit}"
    git_base="${AUTODEPLOY_GIT_BASE:-$git_base}"
fi
# shellcheck source-path=SCRIPTDIR
# shellcheck source=autodeploy-common.sh
source "$lib"

log() {
    printf '%s %s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$*"
}

# ls-remote is not limited like the REST API, so a one minute poll never runs out of quota.
main_head() {
    local line head
    line="$(GIT_TERMINAL_PROMPT=0 GIT_ALLOW_PROTOCOL=https timeout 30 git ls-remote "$git_base/$SOURCE_REPO" refs/heads/main)" \
        || die "could not read main from GitHub" 69
    head="${line%%[[:space:]]*}"
    [[ "$head" =~ ^[0-9a-f]{40}$ ]] || die "GitHub did not answer with a commit sha" 65
    printf '%s' "$head"
}

# On the first run there is no record yet: what the server already runs counts as handled.
last_handled() {
    local sha
    sha="$(cat "$INSTALL_DIR/.autodeploy.sha" 2> /dev/null || true)"
    [[ -n "$sha" ]] || sha="$(grep -E '^IMAGE_TAG=' "$INSTALL_DIR/.deploy.env" 2> /dev/null | cut -d= -f2- || true)"
    printf '%s' "$sha"
}

# An empty Docker config guarantees the check is anonymous, whatever was logged in before.
image_exists() {
    local empty status=0
    empty="$(mktemp -d)"
    DOCKER_CONFIG="$empty" timeout 60 docker manifest inspect "$IMAGE_REPO:$1" > /dev/null 2>&1 || status=$?
    rm -rf -- "$empty"
    return "$status"
}

record_handled() {
    local tmp
    tmp="$(mktemp "$INSTALL_DIR/.autodeploy.sha.XXXXXX")"
    printf '%s\n' "$1" > "$tmp"
    mv -f -- "$tmp" "$INSTALL_DIR/.autodeploy.sha"
}

deploy_and_record() {
    local sha="$1" output="$INSTALL_DIR/.autodeploy.log" status=0
    (umask 077 && : > "$output")
    "$deploy_commit" "$sha" > "$output" 2>&1 || status=$?
    cat "$output"
    if [[ "$status" -eq 75 ]]; then
        log "sha=$sha result=retry-later (temporary failure before the deploy started)"
        return 0
    fi
    record_handled "$sha"
    log "sha=$sha result=exit-$status"
    return "$status"
}

# Said once per commit, so a build that failed or a private package shows in the journal without a line a minute.
note_waiting() {
    [[ "$(cat "$INSTALL_DIR/.autodeploy.waiting" 2> /dev/null || true)" != "$1" ]] || return 0
    printf '%s\n' "$1" > "$INSTALL_DIR/.autodeploy.waiting"
    log "sha=$1 result=waiting (no image published for it: CI still running or failed, or the package is private)"
}

main() {
    local head
    load_conf
    # fd 9 holds the lock until this script (and so the deploy it started) ends.
    exec 9> "$INSTALL_DIR/.deploy.lock"
    flock -n 9 || exit 0
    head="$(main_head)"
    [[ "$head" != "$(last_handled)" ]] || exit 0
    if ! image_exists "$head"; then
        note_waiting "$head"
        exit 0
    fi
    log "sha=$head result=started"
    deploy_and_record "$head"
}

main
