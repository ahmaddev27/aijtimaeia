#!/usr/bin/env bash
# Runs as the admin user (via sudo from ci-deploy, the only entry point). Installed as
# /usr/local/sbin/ci-deploy-run, owned by root. Takes the tag as $1 and "actor\ntoken" on stdin, fetches the
# docker/ directory of exactly that commit from GitHub, and runs deploy.sh with it.
# Image repository, source repository and install path come only from /etc/ci-deploy.conf.
# The token is used for `docker login` and one API download, and is never printed.
set -euo pipefail

conf="${CI_DEPLOY_CONF:-/etc/ci-deploy.conf}"
lock_file="${CI_DEPLOY_LOCK:-/var/lock/ci-deploy.lock}"
api_base="${CI_DEPLOY_API:-https://api.github.com}"
registry="ghcr.io"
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
    admin_user="$(conf_value ADMIN_USER)"
    install_dir="$(conf_value INSTALL_DIR)"
    image_repo="$(conf_value IMAGE_REPO)"
    source_repo="$(conf_value SOURCE_REPO)"
    [[ "$install_dir" =~ ^/[A-Za-z0-9._/-]+$ ]] || die "INSTALL_DIR is invalid in $conf" 78
    [[ "$image_repo" =~ ^ghcr\.io/[a-z0-9._-]+/[a-z0-9._/-]+$ ]] || die "IMAGE_REPO is invalid in $conf" 78
    [[ "$source_repo" =~ ^[A-Za-z0-9._-]+/[A-Za-z0-9._-]+$ ]] || die "SOURCE_REPO is invalid in $conf" 78
}

read_credentials() {
    IFS= read -r github_actor || true
    IFS= read -r github_token || true
    [[ -n "$github_actor" && -n "$github_token" ]] || die "actor and token are required on stdin" 64
}

registry_login() {
    printf '%s' "$github_token" \
        | docker login "$registry" -u "$github_actor" --password-stdin > /dev/null
}

# The tarball API answers for a public repository and, with the token, for a private one too.
fetch_docker_dir() {
    local tarball="$work/source.tar.gz" staging="$install_dir/.docker.new"
    curl --fail --silent --show-error --location --max-time 120 \
        --header @<(printf 'Authorization: Bearer %s\n' "$github_token") \
        --header "Accept: application/vnd.github+json" \
        --output "$tarball" "$api_base/repos/$source_repo/tarball/$tag"
    rm -rf -- "$staging"
    mkdir -p -- "$staging"
    tar -xzf "$tarball" -C "$staging" --strip-components=1 --no-same-owner \
        --wildcards '*/docker' '*/docker/*'
    [[ -z "$(find "$staging" -type l -print -quit)" ]] || die "the archive holds symbolic links" 65
    [[ -x "$staging/docker/server/deploy.sh" ]] || die "the archive has no docker/server/deploy.sh" 65
}

# The old copy is kept under .docker.prev until the new one is in place.
swap_docker_dir() {
    local staging="$install_dir/.docker.new"
    rm -rf -- "$install_dir/.docker.prev"
    [[ ! -e "$install_dir/docker" ]] || mv -- "$install_dir/docker" "$install_dir/.docker.prev"
    mv -- "$staging/docker" "$install_dir/docker"
    rm -rf -- "$staging" "$install_dir/.docker.prev"
}

[[ "$tag" =~ ^[0-9a-f]{40}$ ]] || die "invalid tag" 64
[[ -f "$conf" ]] || die "$conf is missing" 78
load_conf
read_credentials

exec 9> "$lock_file"
flock -n 9 || die "another deploy is running" 75

work="$(mktemp -d)"
trap 'rm -rf -- "$work" "$install_dir/.docker.new"' EXIT
export DOCKER_CONFIG="$work/docker-config"
mkdir -m 700 -- "$DOCKER_CONFIG"

registry_login
docker pull "$image_repo:$tag" > /dev/null
fetch_docker_dir
swap_docker_dir

INSTALL_DIR="$install_dir" "$install_dir/docker/server/deploy.sh" "$tag" "$image_repo"
