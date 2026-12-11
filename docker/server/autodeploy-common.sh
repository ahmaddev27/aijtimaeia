# shellcheck shell=bash
# Sourced by autodeploy.sh and deploy-commit.sh, so the configuration is read and checked in one place.
# The image repository, the source repository and the install path come only from the root-owned conf file
# that harden.sh writes. Only the CI test (which sets AUTODEPLOY_TEST=1 itself) may point elsewhere.
conf="/etc/aijtimaeia-autodeploy.conf"
if [[ "${AUTODEPLOY_TEST:-}" == "1" ]]; then
    conf="${AUTODEPLOY_CONF:-$conf}"
fi

die() {
    echo "error: $*" >&2
    exit "${2:-1}"
}

conf_value() {
    local line
    line="$(grep -E "^$1=" "$conf" | tail -n 1 || true)"
    printf '%s' "${line#*=}"
}

# Exports INSTALL_DIR, IMAGE_REPO and SOURCE_REPO.
load_conf() {
    [[ -f "$conf" ]] || die "$conf is missing: run harden.sh with AUTODEPLOY_IMAGE_REPO and AUTODEPLOY_SOURCE_REPO" 78
    INSTALL_DIR="$(conf_value INSTALL_DIR)"
    IMAGE_REPO="$(conf_value IMAGE_REPO)"
    SOURCE_REPO="$(conf_value SOURCE_REPO)"
    [[ "$INSTALL_DIR" =~ ^/[A-Za-z0-9._/-]+$ ]] || die "INSTALL_DIR is invalid in $conf" 78
    [[ "$IMAGE_REPO" =~ ^ghcr\.io/[a-z0-9._-]+/[a-z0-9._/-]+$ ]] || die "IMAGE_REPO is invalid in $conf" 78
    [[ "$SOURCE_REPO" =~ ^[A-Za-z0-9._-]+/[A-Za-z0-9._-]+$ ]] || die "SOURCE_REPO is invalid in $conf" 78
    export INSTALL_DIR IMAGE_REPO SOURCE_REPO
}
