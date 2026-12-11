#!/usr/bin/env bash
# CI test of docker/server/deploy.sh against a stub `docker` on PATH (no Docker, no real server, fake secrets).
# The stub records every call as one line (arguments joined by "|") and fakes `compose pull`, `up`, `ps`,
# `exec`, `volume ls`, `volume rm`, `image ls` and `image rm`. Run by the "Deploy script" job in .github/workflows/ci.yml.
set -euo pipefail

repo_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
work="$(mktemp -d)"
trap 'rm -rf -- "$work"' EXIT
install_dir="$work/install"
stub_dir="$work/bin"
calls="$work/calls.log"
failures=0

fail() {
    echo "FAIL: $*" >&2
    failures=$((failures + 1))
}

write_stub() {
    mkdir -p "$stub_dir"
    cat > "$stub_dir/docker" <<'STUB'
#!/usr/bin/env bash
set -euo pipefail
args="$(IFS='|'; echo "$*")"
echo "$args" >> "$STUB_CALLS"
# Like the real compose, a missing --env-file is an error.
previous=""
for arg in "$@"; do
    if [[ "$previous" == "--env-file" && ! -f "$arg" ]]; then
        echo "couldn't find env file: $arg" >&2
        exit 1
    fi
    previous="$arg"
done
case "$args" in
    *"|up|"*) [[ "${STUB_FAIL_UP:-0}" != "1" ]] || exit 1 ;;
    volume\|ls*) printf '%s\n' ${STUB_VOLUMES:-} ;;
    image\|ls*) printf '%s\n' ${STUB_IMAGES:-} ;;
    image\|rm\|*) [[ "${STUB_IMAGE_IN_USE:-}" != "${args#image|rm|}" ]] || exit 1 ;;
esac
STUB
    chmod +x "$stub_dir/docker"
}

prepare_install() {
    rm -rf "$install_dir"
    mkdir -p "$install_dir/docker/server"
    cp "$repo_root"/docker/server/deploy.sh "$repo_root"/docker/server/rotate-slow-log.sh "$install_dir/docker/server/"
    touch "$install_dir/docker/compose.prod.yml"
    printf 'APP_KEY=base64:fake\nDB_PASSWORD=fake-db\nREDIS_PASSWORD=fake-redis\nINTAKE_TICKET_KEY=fake-intake-key-0123456789abcdef0123456789\nAPP_BUSINESS_TIMEZONE=Europe/Bucharest\n' > "$install_dir/.env"
    : > "$calls"
}

deploy() {
    PATH="$stub_dir:$PATH" STUB_CALLS="$calls" INSTALL_DIR="$install_dir" "$install_dir/docker/server/deploy.sh" "$@"
}

state_value() {
    grep -E "^$1=" "$install_dir/.deploy.env" | cut -d= -f2-
}

test_arguments_are_separate() {
    prepare_install
    deploy tag-a example.invalid/app > /dev/null
    local pattern="^compose\|--env-file\|$install_dir/\.env\|--env-file\|$install_dir/\.deploy\.env\.[A-Za-z0-9]+\|-f\|$install_dir/docker/compose\.prod\.yml\|"
    grep -Eq "${pattern}pull\|app\$" "$calls" || fail "pull did not get the env files and compose file as separate arguments"
    grep -Eq "${pattern}up\|-d\|--remove-orphans\|--wait\|--wait-timeout\|300\$" "$calls" || fail "up did not get them as separate arguments"
    grep -Eq "^compose\|--env-file\|$install_dir/\.env\|--env-file\|$install_dir/\.deploy\.env\|-f\|$install_dir/docker/compose\.prod\.yml\|ps\$" "$calls" \
        || fail "ps did not read the final state file"
    [[ "$(state_value IMAGE_TAG)" == "tag-a" ]] || fail "state file does not hold the new tag"
}

test_rollback_path() {
    prepare_install
    deploy tag-a example.invalid/app > /dev/null
    deploy tag-b > /dev/null
    deploy tag-a > /dev/null
    [[ "$(state_value IMAGE_TAG)" == "tag-a" ]] || fail "rollback did not pin the older tag"
    [[ "$(state_value PREVIOUS_IMAGE_TAG)" == "tag-b" ]] || fail "rollback did not record the tag it left"
    [[ "$(state_value APP_IMAGE_REPO)" == "example.invalid/app" ]] || fail "repo was not remembered between runs"
}

test_failed_up_keeps_state() {
    prepare_install
    deploy tag-a example.invalid/app > /dev/null
    if STUB_FAIL_UP=1 deploy tag-b > /dev/null 2>&1; then
        fail "deploy succeeded although compose up failed"
    fi
    [[ "$(state_value IMAGE_TAG)" == "tag-a" ]] || fail "a failed deploy replaced the state file"
    compgen -G "$install_dir/.deploy.env.*" > /dev/null && fail "a failed deploy left a temp state file"
    return 0
}

test_empty_secrets_refused() {
    local bad
    for bad in 'APP_KEY=' 'DB_PASSWORD=null' 'REDIS_PASSWORD="NULL"' 'REDIS_PASSWORD=  ' 'INTAKE_TICKET_KEY=' 'INTAKE_TICKET_KEY=null' 'INTAKE_TICKET_KEY=too-short-key' 'APP_BUSINESS_TIMEZONE='; do
        prepare_install
        printf '%s\n' "$bad" >> "$install_dir/.env"
        if deploy tag-a example.invalid/app > "$work/out.log" 2>&1; then
            fail "deploy accepted '${bad%%=*}' with a blank or null value"
        fi
        [[ -s "$calls" ]] && fail "docker ran although a secret was blank"
        grep -q 'fake' "$work/out.log" && fail "the output printed a secret value"
    done
    return 0
}

test_old_public_volumes_pruned() {
    prepare_install
    deploy tag-a example.invalid/app > /dev/null
    : > "$calls"
    STUB_VOLUMES="aijtimaeia_public_tag-a aijtimaeia_public_tag-old aijtimaeia_public_tag-b aijtimaeia_mysql_data" deploy tag-b > /dev/null
    grep -Fxq "volume|rm|aijtimaeia_public_tag-old" "$calls" || fail "the old public volume was not removed"
    grep -Eq "^volume\|rm\|aijtimaeia_public_tag-(a|b)\$" "$calls" && fail "the current or previous public volume was removed"
    grep -Fq "mysql_data" <(grep '^volume|rm' "$calls") && fail "a non-public volume was removed"
    return 0
}

test_old_images_pruned() {
    prepare_install
    deploy tag-a example.invalid/app > /dev/null
    : > "$calls"
    STUB_IMAGES="tag-a tag-old tag-b tag-older <none>" deploy tag-b > /dev/null
    grep -Fxq "image|rm|example.invalid/app:tag-old" "$calls" || fail "the old image was not removed"
    grep -Fxq "image|rm|example.invalid/app:tag-older" "$calls" || fail "the oldest image was not removed"
    grep -Eq "^image\|rm\|example\.invalid/app:tag-(a|b)\$" "$calls" && fail "the current or previous image was removed"
    grep -Fq "<none>" <(grep '^image|rm' "$calls") && fail "an untagged image was removed"
    grep -Fxq "image|ls|example.invalid/app|--format|{{.Tag}}" "$calls" || fail "images were not listed by repository"
    return 0
}

test_image_in_use_does_not_fail_deploy() {
    prepare_install
    deploy tag-a example.invalid/app > /dev/null
    STUB_IMAGES="tag-a tag-old tag-b" STUB_IMAGE_IN_USE="example.invalid/app:tag-old" deploy tag-b > "$work/out.log" 2>&1 \
        || fail "a busy old image failed the deploy"
    grep -q "could not remove old image example.invalid/app:tag-old" "$work/out.log" || fail "a busy image was not reported"
}

test_redeploy_keeps_rollback_target() {
    prepare_install
    deploy tag-a example.invalid/app > /dev/null
    deploy tag-b > /dev/null
    : > "$calls"
    STUB_IMAGES="tag-a tag-b" deploy tag-b > /dev/null
    [[ "$(state_value PREVIOUS_IMAGE_TAG)" == "tag-a" ]] || fail "a redeploy of the running tag lost the rollback target"
    grep -Fxq "image|rm|example.invalid/app:tag-a" "$calls" && fail "the rollback image was removed by a redeploy"
    return 0
}

main() {
    write_stub
    test_arguments_are_separate
    test_rollback_path
    test_failed_up_keeps_state
    test_empty_secrets_refused
    test_old_public_volumes_pruned
    test_old_images_pruned
    test_image_in_use_does_not_fail_deploy
    test_redeploy_keeps_rollback_target
    [[ "$failures" -eq 0 ]] || { echo "$failures check(s) failed" >&2; exit 1; }
    echo "deploy script checks passed"
}

main "$@"
