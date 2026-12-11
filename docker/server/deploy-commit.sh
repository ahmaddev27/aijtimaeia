#!/usr/bin/env bash
# Installed as /usr/local/sbin/aijtimaeia-deploy-commit. Deploys exactly one commit: checks that it is on
# main, fetches the docker/ directory of that commit from GitHub, and runs deploy.sh with it. The caller
# (autodeploy.sh) holds the deploy lock and has already checked that the image exists.
# Everything is anonymous: the repository is public, and an empty Docker config means no stored login is used.
#
# Usage: aijtimaeia-deploy-commit <full commit sha>
set -euo pipefail
export LC_ALL=C

lib="/usr/local/lib/aijtimaeia/autodeploy-common.sh"
api_base="https://api.github.com"
if [[ "${AUTODEPLOY_TEST:-}" == "1" ]]; then
    lib="${AUTODEPLOY_LIB:-$lib}"
    api_base="${AUTODEPLOY_API:-$api_base}"
fi
# shellcheck source-path=SCRIPTDIR
# shellcheck source=autodeploy-common.sh
source "$lib"
sha="${1:-}"

# A failed request (network, GitHub 5xx, the anonymous rate limit) says nothing about the commit, so it exits
# 75 (EX_TEMPFAIL): autodeploy.sh then tries the same commit again on its next run.
api_get() {
    curl --fail --silent --show-error --location --connect-timeout 15 --max-time 120 \
        --proto '=https' --proto-redir '=https' \
        --header "Accept: application/vnd.github+json" \
        --output "$2" "$1" || die "GitHub request failed (network or rate limit): $1" 75
}

# compare/<sha>...heads/main (an explicit branch ref, never a tag named main): "ahead" (main is past the commit)
# or "identical" means the commit is an ancestor of main. "behind" and "diverged" mean it is not, for example a
# commit that only lives on a pull request branch.
require_commit_on_main() {
    local answer="$work/compare.json" state
    api_get "$api_base/repos/$SOURCE_REPO/compare/${sha}...heads/main" "$answer"
    state="$(jq -er '.status' "$answer")" || die "unreadable answer from GitHub for the main check" 75
    case "$state" in
        ahead | identical) ;;
        *) die "commit $sha is not on main (compare status: $state): refusing to deploy it" 65 ;;
    esac
}

fetch_docker_dir() {
    local tarball="$work/source.tar.gz" staging="$INSTALL_DIR/.docker.new"
    api_get "$api_base/repos/$SOURCE_REPO/tarball/$sha" "$tarball"
    rm -rf -- "$staging"
    mkdir -p -- "$staging"
    # Only <top>/docker (and what is under it) is wanted: anchored, and `*` must not cross a slash.
    tar -xzf "$tarball" -C "$staging" --strip-components=1 --no-same-owner \
        --anchored --no-wildcards-match-slash --wildcards '*/docker'
    [[ -z "$(find "$staging" -type l -print -quit)" ]] || die "the archive holds symbolic links" 65
    [[ -z "$(find "$staging" -type f -links +1 -print -quit)" ]] || die "the archive holds hard links" 65
    [[ -x "$staging/docker/server/deploy.sh" ]] || die "the archive has no docker/server/deploy.sh" 65
    # The timer runs with UMask=0077, but the containers read these files as their own non-root users
    # (Caddy cannot start without its Caddyfile). Nothing under docker/ is secret: .env lives outside it.
    chmod -R u+rwX,go+rX,go-w -- "$staging/docker"
}

restore_previous() {
    [[ -e "$INSTALL_DIR/.docker.prev" ]] || return 0
    rm -rf -- "$INSTALL_DIR/docker"
    mv -- "$INSTALL_DIR/.docker.prev" "$INSTALL_DIR/docker"
}

# The old copy stays in .docker.prev until deploy.sh has succeeded.
swap_docker_dir() {
    local staging="$INSTALL_DIR/.docker.new"
    rm -rf -- "$INSTALL_DIR/.docker.prev"
    [[ ! -e "$INSTALL_DIR/docker" ]] || mv -- "$INSTALL_DIR/docker" "$INSTALL_DIR/.docker.prev"
    mv -- "$staging/docker" "$INSTALL_DIR/docker" || {
        restore_previous
        die "could not put the new docker/ files in place" 73
    }
    rm -rf -- "$staging"
}

run_deploy() {
    local status=0
    "$INSTALL_DIR/docker/server/deploy.sh" "$sha" "$IMAGE_REPO" || status=$?
    if [[ "$status" -ne 0 ]]; then
        echo "deploy.sh failed with exit $status: putting the previous docker/ files back" >&2
        restore_previous
        return "$status"
    fi
    rm -rf -- "$INSTALL_DIR/.docker.prev"
}

main() {
    [[ "$sha" =~ ^[0-9a-f]{40}$ ]] || die "usage: $0 <full 40 character commit sha>" 64
    load_conf
    command -v jq > /dev/null || die "jq is not installed (harden.sh installs it)" 78
    work="$(mktemp -d)"
    trap 'rm -rf -- "$work" "$INSTALL_DIR/.docker.new"' EXIT
    export DOCKER_CONFIG="$work/docker-config"
    mkdir -m 700 -- "$DOCKER_CONFIG"
    # Before anything is downloaded: a commit that is not on main is refused outright.
    require_commit_on_main
    fetch_docker_dir
    swap_docker_dir
    run_deploy
}

main
