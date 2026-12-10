#!/usr/bin/env bash
# Runs as the admin user (via sudo from ci-deploy, the only entry point). Installed as
# /usr/local/sbin/ci-deploy-run, owned by root. Takes the tag as $1 and "actor\ntoken" on stdin, checks that
# the commit is on main, fetches the docker/ directory of exactly that commit from GitHub, and runs deploy.sh.
# Image repository, source repository and install path come only from /etc/ci-deploy.conf.
# The token is used for `docker login` and two API calls, and is never printed.
#
# The work itself ("--perform") runs in its own session with its output in a log file, so a cancelled Actions
# job or a dropped SSH connection never kills deploy.sh halfway through `compose up`. The wrapper streams the
# log and returns the real exit code while it stays connected. The flock on fd 9 is inherited by the detached
# process, so a second deploy cannot start until the first one really ends.
set -euo pipefail
export LC_ALL=C

# Paths are fixed. Only the CI test (which sets CI_DEPLOY_TEST=1 itself) may move them.
if [[ "${CI_DEPLOY_TEST:-}" == "1" ]]; then
    conf="${CI_DEPLOY_CONF:-/etc/ci-deploy.conf}"
    lock_file="${CI_DEPLOY_LOCK:-/var/lock/ci-deploy.lock}"
    api_base="${CI_DEPLOY_API:-https://api.github.com}"
else
    conf="/etc/ci-deploy.conf"
    lock_file="/var/lock/ci-deploy.lock"
    api_base="https://api.github.com"
fi
registry="ghcr.io"
mode="run"
if [[ "${1:-}" == "--perform" ]]; then
    mode="perform"
    shift
fi
tag="${1:-}"

die() {
    echo "error: $*" >&2
    exit "${2:-1}"
}

conf_value() {
    local line
    line="$(grep -E "^$1=" "$conf" | tail -n 1 || true)"
    printf '%s' "${line#*=}"
}

load_conf() {
    install_dir="$(conf_value INSTALL_DIR)"
    image_repo="$(conf_value IMAGE_REPO)"
    source_repo="$(conf_value SOURCE_REPO)"
    [[ "$install_dir" =~ ^/[A-Za-z0-9._/-]+$ ]] || die "INSTALL_DIR is invalid in $conf" 78
    [[ "$image_repo" =~ ^ghcr\.io/[a-z0-9._-]+/[a-z0-9._/-]+$ ]] || die "IMAGE_REPO is invalid in $conf" 78
    [[ "$source_repo" =~ ^[A-Za-z0-9._-]+/[A-Za-z0-9._-]+$ ]] || die "SOURCE_REPO is invalid in $conf" 78
}

read_credentials() {
    github_actor=""
    github_token=""
    IFS= read -r -t 10 github_actor || true
    IFS= read -r -t 10 github_token || true
    [[ -n "$github_actor" && -n "$github_token" ]] || die "actor and token are required on stdin" 64
}

registry_login() {
    printf '%s' "$github_token" \
        | docker login "$registry" -u "$github_actor" --password-stdin > /dev/null
}

# The API answers for a public repository and, with the token, for a private one too. https only.
api_get() {
    curl --fail --silent --show-error --location --max-time 120 \
        --proto '=https' --proto-redir '=https' \
        --header @<(printf 'Authorization: Bearer %s\n' "$github_token") \
        --header "Accept: application/vnd.github+json" \
        --output "$2" "$1"
}

# compare/<tag>...heads/main (an explicit branch ref, never a tag named main): "ahead" (main is past the commit) or "identical" means the commit is an ancestor of
# main. "behind" and "diverged" mean it is not, for example a commit that only lives on a pull request branch.
require_commit_on_main() {
    local answer="$work/compare.json" state
    api_get "$api_base/repos/$source_repo/compare/${tag}...heads/main" "$answer"
    state="$(jq -er '.status' "$answer")" || die "unreadable answer from GitHub for the main check" 65
    case "$state" in
        ahead | identical) ;;
        *) die "commit $tag is not on main (compare status: $state): refusing to deploy it" 65 ;;
    esac
}

fetch_docker_dir() {
    local tarball="$work/source.tar.gz" staging="$install_dir/.docker.new"
    api_get "$api_base/repos/$source_repo/tarball/$tag" "$tarball"
    rm -rf -- "$staging"
    mkdir -p -- "$staging"
    # Only <top>/docker (and what is under it) is wanted: anchored, and `*` must not cross a slash.
    tar -xzf "$tarball" -C "$staging" --strip-components=1 --no-same-owner \
        --anchored --no-wildcards-match-slash --wildcards '*/docker'
    [[ -z "$(find "$staging" -type l -print -quit)" ]] || die "the archive holds symbolic links" 65
    [[ -z "$(find "$staging" -type f -links +1 -print -quit)" ]] || die "the archive holds hard links" 65
    [[ -x "$staging/docker/server/deploy.sh" ]] || die "the archive has no docker/server/deploy.sh" 65
}

restore_previous() {
    [[ -e "$install_dir/.docker.prev" ]] || return 0
    rm -rf -- "$install_dir/docker"
    mv -- "$install_dir/.docker.prev" "$install_dir/docker"
}

# The old copy stays in .docker.prev until deploy.sh has succeeded.
swap_docker_dir() {
    local staging="$install_dir/.docker.new"
    rm -rf -- "$install_dir/.docker.prev"
    [[ ! -e "$install_dir/docker" ]] || mv -- "$install_dir/docker" "$install_dir/.docker.prev"
    mv -- "$staging/docker" "$install_dir/docker" || {
        restore_previous
        die "could not put the new docker/ files in place" 73
    }
    rm -rf -- "$staging"
}

run_deploy() {
    local status=0
    INSTALL_DIR="$install_dir" "$install_dir/docker/server/deploy.sh" "$tag" "$image_repo" || status=$?
    if [[ "$status" -ne 0 ]]; then
        echo "deploy.sh failed with exit $status: putting the previous docker/ files back" >&2
        restore_previous
        return "$status"
    fi
    rm -rf -- "$install_dir/.docker.prev"
}

perform() {
    # Set only by start_detached. The CI user cannot set it: sudo drops the environment (!setenv).
    [[ "${CI_DEPLOY_DETACHED:-}" == "1" ]] || die "ci-deploy-run is started by ci-deploy only" 64
    read_credentials
    work="$(mktemp -d)"
    trap 'rm -rf -- "$work" "$install_dir/.docker.new"' EXIT
    export DOCKER_CONFIG="$work/docker-config"
    mkdir -m 700 -- "$DOCKER_CONFIG"
    # Before any login or pull: a commit that is not on main is refused outright.
    require_commit_on_main
    registry_login
    docker pull "$image_repo:$tag" > /dev/null
    fetch_docker_dir
    swap_docker_dir
    run_deploy
}

# Copies what the detached process wrote since the last call to stdout. Writing may fail when the SSH client
# is gone: that is fine, the deploy goes on.
stream_new_output() {
    local size
    size="$(stat -c %s "$1")"
    if (( size > stream_offset )); then
        dd if="$1" iflag=skip_bytes,count_bytes skip="$stream_offset" count="$((size - stream_offset))" status=none || true
        stream_offset="$size"
    fi
}

start_detached() {
    local log="$install_dir/.ci-deploy.log" pid alive status=0
    stream_offset=0
    # Only HUP is ignored, and the detached process inherits that. PIPE must stay at its default: an ignored
    # SIGPIPE would be inherited by deploy.sh, docker and compose, and bash cannot reset a signal that was
    # ignored when it started.
    trap '' HUP
    (umask 077 && : > "$log")
    # stdin (actor and token) goes straight to the detached process; fd 9 (the lock) is inherited.
    CI_DEPLOY_DETACHED=1 setsid --wait "$0" --perform "$tag" <&0 > "$log" 2>&1 &
    pid=$!
    while :; do
        # Looked at before reading, so the last lines written just before it ended are never missed.
        alive=1
        kill -0 "$pid" 2> /dev/null || alive=0
        stream_new_output "$log"
        [[ "$alive" -eq 1 ]] || break
        sleep 0.3
    done
    wait "$pid" || status=$?
    return "$status"
}

[[ "$tag" =~ ^[0-9a-f]{40}$ ]] || die "invalid tag" 64
[[ -f "$conf" ]] || die "$conf is missing" 78
load_conf

if [[ "$mode" == "perform" ]]; then
    perform
    exit 0
fi

command -v jq > /dev/null || die "jq is not installed (harden.sh installs it)" 78
exec 9> "$lock_file"
flock -n 9 || die "another deploy is running" 75
start_detached
