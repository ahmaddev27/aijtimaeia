#!/usr/bin/env bash
# CI test of the server-side deploy path: docker/server/autodeploy.sh (the timer job) and deploy-commit.sh,
# against stub git, docker and curl on PATH (no root, no Docker, no network). Also checks the input rules and
# the retire step of docker/server/harden.sh by sourcing it. Run by the "Deploy script" job in
# .github/workflows/ci.yml.
# The stubs are written with quoted heredocs and printf on purpose: nothing may expand while writing them.
# shellcheck disable=SC2016
set -euo pipefail

repo_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
server_dir="$repo_root/docker/server"
work="$(mktemp -d)"
trap 'rm -rf -- "$work"' EXIT
stub_dir="$work/bin"
install_dir="$work/install"
calls="$work/calls.log"
conf="$work/autodeploy.conf"
sha="0123456789abcdef0123456789abcdef01234567"
old_sha="89abcdef0123456789abcdef0123456789abcdef"
failures=0
tarball="$work/source.tar.gz"
out=""
code=0

fail() {
    echo "FAIL: $*" >&2
    failures=$((failures + 1))
}

write_stubs() {
    mkdir -p "$stub_dir"
    # git ls-remote: answers with $STUB_HEAD as main's head ("none" = print nothing, "down" = fail).
    cat > "$stub_dir/git" <<'STUB'
#!/usr/bin/env bash
echo "git|$*" >> "$STUB_CALLS"
[[ "${STUB_HEAD:-}" != "down" ]] || exit 128
[[ "${STUB_HEAD:-}" == "none" ]] || printf '%s\trefs/heads/main\n' "$STUB_HEAD"
STUB
    # docker: "manifest inspect" fails when the image is not published; the rest is recorded.
    cat > "$stub_dir/docker" <<'STUB'
#!/usr/bin/env bash
echo "docker|DOCKER_CONFIG_set=$([[ -d "${DOCKER_CONFIG:-}" ]] && echo yes || echo no)|$*" >> "$STUB_CALLS"
[[ "$1 $2" != "manifest inspect" || "${STUB_NO_IMAGE:-0}" != "1" ]] || { echo "manifest unknown" >&2; exit 1; }
STUB
    # curl: serves the fake tarball, and notes any Authorization header (there must be none).
    cat > "$stub_dir/curl" <<'STUB'
#!/usr/bin/env bash
output="" url="" auth="no"
while [[ $# -gt 0 ]]; do
    case "$1" in
        --output) output="$2"; shift 2 ;;
        --header) [[ "$2" != Authorization* ]] || auth="yes"; shift 2 ;;
        --max-time | --connect-timeout | --proto | --proto-redir) shift 2 ;;
        --*) shift ;;
        *) url="$1"; shift ;;
    esac
done
echo "curl|auth_header=$auth|$url" >> "$STUB_CALLS"
[[ "${STUB_CURL_FAIL:-0}" != "1" ]] || exit 22
if [[ "$url" == */compare/* ]]; then
    printf '{"status":"%s"}\n' "${STUB_COMPARE_STATUS:-ahead}" > "$output"
else
    cp "$STUB_TARBALL" "$output"
fi
STUB
    chmod +x "$stub_dir"/*
}

write_tarball() {
    local top="$work/tar-src/owner-repo-${sha:0:7}"
    rm -rf "$work/tar-src"
    mkdir -p "$top/docker/server" "$top/app"
    printf '#!/usr/bin/env bash\necho "deploy.sh|INSTALL_DIR=$INSTALL_DIR|DOCKER_CONFIG_set=$([[ -d "${DOCKER_CONFIG:-}" ]] && echo yes || echo no)|$*" >> "$STUB_CALLS"\nexit "${STUB_DEPLOY_EXIT:-0}"\n' > "$top/docker/server/deploy.sh"
    chmod +x "$top/docker/server/deploy.sh"
    # A config file a container reads as its own non-root user (like the Caddyfile and the php ini files).
    mkdir -p "$top/docker/php"
    echo ':80' > "$top/docker/Caddyfile"
    echo 'memory_limit=128M' > "$top/docker/php/zz-test.ini"
    echo "not part of docker/" > "$top/app/secret.txt"
    # Like GitHub: one top-level directory named owner-repo-sha, no "./" prefix.
    tar -czf "$work/source.tar.gz" -C "$work/tar-src" "owner-repo-${sha:0:7}"
}

reset_state() {
    rm -rf "$install_dir" "$calls"
    mkdir -p "$install_dir/docker/server"
    echo old > "$install_dir/docker/OLD_MARKER"
    : > "$calls"
    printf 'INSTALL_DIR=%s\nIMAGE_REPO=ghcr.io/example-owner/example-repo\nSOURCE_REPO=example-owner/example-repo\n' "$install_dir" > "$conf"
}

# run_auto <STUB_HEAD>: one timer run. Other STUB_* settings come from the caller's environment.
run_auto() {
    set +e
    out="$(env -i PATH="$stub_dir:$PATH" HOME="$work" \
        AUTODEPLOY_TEST=1 AUTODEPLOY_CONF="$conf" AUTODEPLOY_LIB="$server_dir/autodeploy-common.sh" \
        AUTODEPLOY_DEPLOY_COMMIT="$server_dir/deploy-commit.sh" AUTODEPLOY_API="https://api.example.invalid" \
        AUTODEPLOY_GIT_BASE="https://git.example.invalid" \
        STUB_CALLS="$calls" STUB_TARBALL="$tarball" STUB_HEAD="$1" \
        STUB_NO_IMAGE="${STUB_NO_IMAGE:-0}" STUB_COMPARE_STATUS="${STUB_COMPARE_STATUS:-ahead}" \
        STUB_DEPLOY_EXIT="${STUB_DEPLOY_EXIT:-0}" STUB_CURL_FAIL="${STUB_CURL_FAIL:-0}" \
        bash "$server_dir/autodeploy.sh" 2>&1)"
    code=$?
    set -e
}

state_file="$install_dir/.autodeploy.sha"
state_before=""

expect_idle() {
    local label="$1"
    [[ "$code" -eq 0 ]] || fail "$label: expected exit 0, got $code ($out)"
    ! grep -q '^curl\|^deploy.sh' "$calls" || fail "$label: it downloaded or deployed"
    # The anonymous image check is the only docker call an idle run may make.
    if grep '^docker' "$calls" | grep -qv 'manifest inspect'; then fail "$label: it ran docker beyond the image check"; fi
    [[ "$(cat "$state_file" 2> /dev/null || true)" == "$state_before" ]] || fail "$label: the handled sha changed"
}

test_unchanged_sha_is_a_noop() {
    reset_state
    echo "$sha" > "$state_file"
    state_before="$sha"
    run_auto "$sha"
    expect_idle "unchanged sha"
    [[ ! -s "$calls" || "$(cat "$calls")" == git\|* ]] || fail "unchanged sha: more than the git check ran"
    [[ ! -e "$install_dir/.autodeploy.waiting" ]] || fail "unchanged sha: it touched the waiting file"
    grep -q "^git|ls-remote https://git.example.invalid/example-owner/example-repo refs/heads/main$" "$calls" \
        || fail "main's head was not read with git ls-remote"
}

test_first_run_counts_the_running_tag() {
    reset_state
    printf 'APP_IMAGE_REPO=x\nIMAGE_TAG=%s\n' "$sha" > "$install_dir/.deploy.env"
    state_before=""
    run_auto "$sha"
    expect_idle "first run on the tag that already runs"
}

test_missing_image_is_a_noop() {
    reset_state
    echo "$old_sha" > "$state_file"
    STUB_NO_IMAGE=1 run_auto "$sha"
    state_before="$old_sha"
    expect_idle "missing image"
    [[ "$(cat "$state_file")" == "$old_sha" ]] || fail "missing image: the sha was recorded, so it would never be retried"
    grep -q "^docker|DOCKER_CONFIG_set=yes|manifest inspect ghcr.io/example-owner/example-repo:$sha$" "$calls" \
        || fail "missing image: no anonymous manifest check"
}

test_new_sha_deploys() {
    reset_state
    echo "$old_sha" > "$state_file"
    run_auto "$sha"
    [[ "$code" -eq 0 ]] || fail "new sha: exit $code ($out)"
    grep -q "^curl|auth_header=no|https://api.example.invalid/repos/example-owner/example-repo/compare/${sha}...heads/main$" "$calls" \
        || fail "new sha: the main check is missing or has the wrong direction"
    grep -q "^curl|auth_header=no|https://api.example.invalid/repos/example-owner/example-repo/tarball/$sha$" "$calls" \
        || fail "new sha: the archive was not fetched anonymously"
    grep -q "^deploy.sh|INSTALL_DIR=$install_dir|DOCKER_CONFIG_set=yes|$sha ghcr.io/example-owner/example-repo$" "$calls" \
        || fail "new sha: deploy.sh not run with the sha and the image repo from the conf"
    ! grep -q 'login' "$calls" || fail "new sha: something logged in to a registry"
    ! grep -q 'auth_header=yes' "$calls" || fail "new sha: a request carried credentials"
    [[ "$(cat "$state_file")" == "$sha" ]] || fail "new sha: not recorded"
    [[ "$out" == *"sha=$sha result=exit-0"* ]] || fail "new sha: no result line ($out)"
    [[ ! -e "$install_dir/docker/OLD_MARKER" ]] || fail "new sha: the old docker/ directory was not replaced"
    [[ ! -e "$install_dir/app" && ! -e "$install_dir/docker/app" ]] || fail "new sha: files outside docker/ were extracted"
    [[ ! -e "$install_dir/.docker.new" && ! -e "$install_dir/.docker.prev" ]] || fail "new sha: staging or previous copy left behind"
    : > "$calls"
    state_before="$sha"
    run_auto "$sha"
    expect_idle "the same sha a minute later"
    [[ "$(cat "$calls")" == git\|* ]] || fail "the same sha a minute later: more than the git check ran"
}

# The timer unit runs with UMask=0077. The containers read docker/ files as their own non-root users
# (Caddy could not open a 0600 Caddyfile and crashed), so the deployed tree must stay world-readable.
test_docker_files_readable_under_strict_umask() {
    reset_state
    echo "$old_sha" > "$state_file"
    local saved_umask
    saved_umask="$(umask)"
    umask 077
    run_auto "$sha"
    umask "$saved_umask"
    [[ "$code" -eq 0 ]] || fail "strict umask: exit $code ($out)"
    [[ -f "$install_dir/docker/Caddyfile" ]] || fail "strict umask: the Caddyfile was not deployed"
    local unreadable
    unreadable="$(find "$install_dir/docker" \( -type f ! -perm -o=r \) -o \( -type d ! -perm -o=rx \) | head -3)"
    [[ -z "$unreadable" ]] || fail "strict umask: docker/ entries other users cannot read: $unreadable"
    [[ -z "$(find "$install_dir/docker" -perm -o=w | head -1)" ]] || fail "strict umask: docker/ entries writable by others"
    [[ -x "$install_dir/docker/server/deploy.sh" ]] || fail "strict umask: deploy.sh lost its execute bit"
}

test_failed_deploy_is_recorded_and_restored() {
    reset_state
    echo "$old_sha" > "$state_file"
    STUB_DEPLOY_EXIT=3 run_auto "$sha"
    [[ "$code" -eq 3 ]] || fail "failed deploy: the exit code must reach systemd (got $code)"
    [[ "$(cat "$state_file")" == "$sha" ]] || fail "failed deploy: the sha was not recorded, so it would be retried every minute"
    [[ "$out" == *"sha=$sha result=exit-3"* ]] || fail "failed deploy: no result line"
    [[ -e "$install_dir/docker/OLD_MARKER" ]] || fail "failed deploy: the previous docker/ directory was not restored"
    [[ ! -e "$install_dir/.docker.prev" ]] || fail "failed deploy: .docker.prev left behind"
    : > "$calls"
    STUB_DEPLOY_EXIT=3 run_auto "$sha"
    state_before="$sha"
    expect_idle "retry of a failed sha"
}

test_transient_failure_is_not_recorded() {
    reset_state
    echo "$old_sha" > "$state_file"
    STUB_CURL_FAIL=1 run_auto "$sha"
    [[ "$code" -eq 0 ]] || fail "transient failure: expected exit 0, got $code ($out)"
    [[ "$(cat "$state_file")" == "$old_sha" ]] || fail "transient failure: the sha was recorded, so the release would never be retried"
    [[ "$out" == *"result=retry-later"* ]] || fail "transient failure: not logged ($out)"
    ! grep -q '^deploy.sh' "$calls" || fail "transient failure: deploy.sh ran"
    run_auto "$sha"
    grep -q '^deploy.sh' "$calls" || fail "transient failure: the next run did not retry"
    [[ "$(cat "$state_file")" == "$sha" ]] || fail "transient failure: the retry was not recorded"
}

test_waiting_is_logged_once() {
    reset_state
    echo "$old_sha" > "$state_file"
    STUB_NO_IMAGE=1 run_auto "$sha"
    [[ "$out" == *"sha=$sha result=waiting"* ]] || fail "waiting: not logged the first time ($out)"
    STUB_NO_IMAGE=1 run_auto "$sha"
    [[ "$out" != *"result=waiting"* ]] || fail "waiting: logged again for the same sha"
}

test_manual_rollback_is_left_alone() {
    reset_state
    echo "$sha" > "$state_file"
    printf 'APP_IMAGE_REPO=x\nIMAGE_TAG=%s\n' "$old_sha" > "$install_dir/.deploy.env"
    run_auto "$sha"
    state_before="$sha"
    expect_idle "manual rollback"
}

test_malformed_sha_is_refused() {
    local bad
    for bad in "zzzz" "${sha^^}" "${sha:0:39}" "${sha}0" "down" "none"; do
        reset_state
        echo "$old_sha" > "$state_file"
        run_auto "$bad"
        [[ "$code" -ne 0 ]] || fail "malformed head '$bad' was accepted"
        ! grep -q '^docker\|^curl\|^deploy.sh' "$calls" || fail "malformed head '$bad': it went on"
        [[ "$(cat "$state_file")" == "$old_sha" ]] || fail "malformed head '$bad': the record changed"
    done
}

test_busy_lock_exits_quietly() {
    reset_state
    echo "$old_sha" > "$state_file"
    exec 8> "$install_dir/.deploy.lock"
    flock -n 8
    run_auto "$sha"
    exec 8>&-
    state_before="$old_sha"
    expect_idle "busy lock"
    ! grep -q '^git' "$calls" || fail "busy lock: it still asked GitHub"
}

test_not_on_main_is_refused() {
    local state
    for state in diverged behind; do
        reset_state
        echo "$old_sha" > "$state_file"
        STUB_COMPARE_STATUS="$state" run_auto "$sha"
        [[ "$code" -ne 0 ]] || fail "compare status $state: the deploy must be refused"
        [[ "$out" == *"not on main"* ]] || fail "compare status $state: no clear message ($out)"
        ! grep -q '/tarball/' "$calls" || fail "compare status $state: the archive was downloaded"
        ! grep -q '^deploy.sh' "$calls" || fail "compare status $state: deploy.sh ran"
    done
    reset_state
    STUB_COMPARE_STATUS=identical run_auto "$sha"
    [[ "$code" -eq 0 ]] || fail "compare status identical must be accepted"
}

# Builds a tarball like GitHub's: one top-level directory, no "./" prefix. $1 = variant, $2 = output file.
make_tarball() {
    local variant="$1" target="$2" top="$work/tar-$1/owner-repo-${sha:0:7}" extra=()
    rm -rf "$work/tar-$variant"
    mkdir -p "$top/docker/server"
    printf '#!/usr/bin/env bash\necho "deploy.sh|INSTALL_DIR=$INSTALL_DIR|$*" >> "$STUB_CALLS"\n' > "$top/docker/server/deploy.sh"
    chmod +x "$top/docker/server/deploy.sh"
    case "$variant" in
        symlink) ln -s /etc/passwd "$top/docker/link" ;;
        hardlink) ln "$top/docker/server/deploy.sh" "$top/docker/hard" ;;
        nested) rm -rf "$top/docker"; mkdir -p "$top/a/b/docker/server"; echo x > "$top/a/b/docker/server/deploy.sh" ;;
        dotdot) echo evil > "$top/docker/zz-evil"; extra=(--transform 's,/docker/zz-evil$,/docker/../../escape-marker,') ;;
    esac
    tar -czf "$target" "${extra[@]}" -C "$work/tar-$variant" "owner-repo-${sha:0:7}"
}

expect_bad_archive() {
    local variant="$1"
    tarball="$work/$variant.tar.gz"
    make_tarball "$variant" "$tarball"
    reset_state
    run_auto "$sha"
    tarball="$work/source.tar.gz"
    [[ "$code" -ne 0 ]] || fail "$variant archive: the deploy must fail"
    ! grep -q '^deploy.sh' "$calls" || fail "$variant archive: deploy.sh ran"
    [[ -e "$install_dir/docker/OLD_MARKER" ]] || fail "$variant archive: the old docker/ directory was touched"
    [[ ! -e "$install_dir/escape-marker" && ! -e "$work/escape-marker" ]] || fail "$variant archive: a file escaped the staging directory"
}

test_bad_archives() {
    local variant
    for variant in symlink hardlink nested dotdot; do
        expect_bad_archive "$variant"
    done
}

test_overrides_need_the_flag() {
    reset_state
    set +e
    out="$(env -i PATH="$stub_dir:$PATH" HOME="$work" AUTODEPLOY_CONF="$conf" AUTODEPLOY_LIB="$server_dir/autodeploy-common.sh" \
        STUB_CALLS="$calls" STUB_HEAD="$sha" bash "$server_dir/autodeploy.sh" 2>&1)"
    code=$?
    set -e
    [[ "$code" -ne 0 ]] || fail "AUTODEPLOY_CONF was honoured without AUTODEPLOY_TEST=1"
    ! grep -q '^git\|^docker\|^curl' "$calls" || fail "something ran with a client-chosen configuration"
}

test_deploy_commit_refuses_bad_sha_directly() {
    reset_state
    set +e
    out="$(env -i PATH="$stub_dir:$PATH" AUTODEPLOY_TEST=1 AUTODEPLOY_CONF="$conf" AUTODEPLOY_LIB="$server_dir/autodeploy-common.sh" \
        STUB_CALLS="$calls" bash "$server_dir/deploy-commit.sh" 'latest' 2>&1)"
    code=$?
    set -e
    [[ "$code" -eq 64 ]] || fail "deploy-commit must refuse a non-sha itself (got $code)"
    [[ ! -s "$calls" ]] || fail "deploy-commit touched docker or curl before validating"
}

test_conf_is_validated() {
    local bad
    for bad in "IMAGE_REPO=docker.io/example/repo" "IMAGE_REPO=ghcr.io/Example/Repo" "SOURCE_REPO=a/b/c" "INSTALL_DIR=relative"; do
        reset_state
        sed -i "/^${bad%%=*}=/d" "$conf"
        echo "$bad" >> "$conf"
        run_auto "$sha"
        [[ "$code" -eq 78 ]] || fail "conf with $bad was accepted (exit $code)"
    done
}

# Runs a harden.sh function in a clean environment. $1 = function, the rest = environment assignments.
harden_run() {
    local func="$1"
    shift
    env -i PATH="$PATH" ADMIN_USER=deploy "$@" bash -c 'source "$0"; "$1"' "$server_dir/harden.sh" "$func" 2> /dev/null
}

test_harden_inputs() {
    local base=(AUTODEPLOY_IMAGE_REPO=ghcr.io/example-owner/example-repo AUTODEPLOY_SOURCE_REPO=example-owner/example-repo)
    harden_run validate_autodeploy_inputs > /dev/null || fail "harden: no autodeploy variables must stay valid"
    harden_run validate_autodeploy_inputs "${base[@]}" > /dev/null || fail "harden: a valid set was refused"
    local replaced name args item
    for replaced in "AUTODEPLOY_IMAGE_REPO=ghcr.io/Example/Repo" "AUTODEPLOY_IMAGE_REPO=docker.io/example/repo" \
        "AUTODEPLOY_IMAGE_REPO=ghcr.io/example/repo;id" "AUTODEPLOY_SOURCE_REPO=example" \
        "AUTODEPLOY_SOURCE_REPO=a/b/c" "AUTODEPLOY_SOURCE_REPO=a/b c"; do
        name="${replaced%%=*}"
        args=()
        for item in "${base[@]}"; do [[ "$item" == "$name="* ]] || args+=("$item"); done
        if harden_run validate_autodeploy_inputs "${args[@]}" "$replaced" > /dev/null; then
            fail "harden: accepted $name=${replaced#*=}"
        fi
    done
    if harden_run validate_autodeploy_inputs AUTODEPLOY_IMAGE_REPO=ghcr.io/example-owner/example-repo > /dev/null; then
        fail "harden: a partial set was accepted"
    fi
}

test_harden_admin_ips() {
    local line
    harden_run validate_admin_ips ADMIN_IPS="203.0.113.10 2001:db8::/64" > /dev/null || fail "harden: valid admin addresses were refused"
    harden_run validate_admin_ips ADMIN_IPS="0.0.0.0/0 ::/0" > /dev/null || fail "harden: the any-address entries were refused"
    if harden_run validate_admin_ips ADMIN_IPS="" > /dev/null; then fail "harden: an empty ADMIN_IPS was accepted"; fi
    if harden_run validate_admin_ips ADMIN_IPS="203.0.113.10;id" > /dev/null; then fail "harden: a bad address was accepted"; fi
    line="$(harden_run allow_users_line ADMIN_IPS="203.0.113.10 203.0.113.11")"
    [[ "$line" == "deploy@203.0.113.10 deploy@203.0.113.11" ]] || fail "harden: AllowUsers for fixed addresses is '$line'"
    line="$(harden_run allow_users_line ADMIN_IPS="0.0.0.0/0 ::/0")"
    [[ "$line" == "deploy" ]] || fail "harden: AllowUsers for any address is '$line'"
    harden_run ssh_open_to_world ADMIN_IPS="203.0.113.10 ::/0" > /dev/null || fail "harden: ::/0 was not seen as open to the world"
    if harden_run ssh_open_to_world ADMIN_IPS="203.0.113.10" > /dev/null; then fail "harden: a fixed address was seen as open"; fi
    local err
    err="$(env -i PATH="$PATH" ADMIN_USER=deploy ADMIN_IPS="" bash -c 'source "$0"; validate_admin_ips' "$server_dir/harden.sh" 2>&1 || true)"
    [[ "$err" != *"never be open"* ]] || fail "harden: the error text still says the admin must never be open"
}

# apply_ssh_config against a stub sshd. $1 = "fail-t" (sshd -t fails), "leak" (sshd -T shows a forced command
# for the admin) or "ok". Prints nothing; the result is the exit code, and the files are left for the caller.
apply_ssh_run() {
    local root="$1" mode="$2" sshd_dir="$work/sshd-apply"
    mkdir -p "$sshd_dir"
    cat > "$sshd_dir/sshd" <<'STUB'
#!/usr/bin/env bash
if [[ "$1" == "-t" ]]; then [[ "$SSHD_MODE" != "fail-t" ]]; exit; fi
printf '%s\n' "passwordauthentication no" "permitrootlogin no" "kbdinteractiveauthentication no"
[[ "$SSHD_MODE" != "leak" ]] || echo "forcecommand /bin/evil"
STUB
    chmod +x "$sshd_dir/sshd"
    env -i PATH="$sshd_dir:$PATH" SSHD_MODE="$mode" ADMIN_USER=deploy ADMIN_IPS="203.0.113.10" HARDEN_FS_ROOT="$root" \
        bash -c 'source "$0"; apply_ssh_config' "$server_dir/harden.sh" > /dev/null 2>&1
}

test_harden_never_leaves_a_broken_sshd_config() {
    local root="$work/ssh-root" dir mode
    dir="$root/etc/ssh/sshd_config.d"
    for mode in fail-t leak; do
        rm -rf "$root"
        mkdir -p "$dir"
        printf 'OLD00\n' > "$dir/00-hardening.conf"
        printf 'OLD99\n' > "$dir/99-hardening.conf"
        if apply_ssh_run "$root" "$mode"; then fail "harden ($mode): a refused sshd config was accepted"; fi
        [[ "$(cat "$dir/00-hardening.conf")" == "OLD00" ]] || fail "harden ($mode): 00-hardening.conf was not restored"
        [[ "$(cat "$dir/99-hardening.conf")" == "OLD99" ]] || fail "harden ($mode): 99-hardening.conf was not restored"
    done
    rm -rf "$root"
    mkdir -p "$dir"
    if apply_ssh_run "$root" fail-t; then fail "harden: a refused config with no previous file was accepted"; fi
    [[ ! -e "$dir/00-hardening.conf" ]] || fail "harden: a broken new file was left when there was no previous one"
    apply_ssh_run "$root" ok || fail "harden: a good sshd config was refused"
    grep -q '^AllowUsers deploy@203.0.113.10$' "$dir/00-hardening.conf" || fail "harden: the new config was not written"
}

# What an earlier run of the old SSH-based setup left behind.
make_old_ci_tree() {
    local root="$1" user="${2:-ci-deploy}"
    rm -rf "$root"
    mkdir -p "$root/etc/ssh/authorized_keys.d" "$root/etc/ssh/sshd_config.d" "$root/etc/sudoers.d" \
        "$root/usr/local/sbin" "$root/var/lock" "$root/install"
    printf 'CI_USER=%s\nADMIN_USER=deploy\n' "$user" > "$root/etc/ci-deploy.conf"
    echo 'restrict,command="/usr/local/sbin/ci-deploy" ssh-ed25519 AAAAFake' > "$root/etc/ssh/authorized_keys.d/$user"
    echo 'ssh-ed25519 AAAAOther' > "$root/etc/ssh/authorized_keys.d/other"
    echo "Match User $user" > "$root/etc/ssh/sshd_config.d/99-ci-deploy.conf"
    echo "$user ALL=(deploy) NOPASSWD: /usr/local/sbin/ci-deploy-run" > "$root/etc/sudoers.d/ci-deploy"
    touch "$root/usr/local/sbin/ci-deploy" "$root/usr/local/sbin/ci-deploy-run" "$root/var/lock/ci-deploy.lock" "$root/install/.ci-deploy.log"
}

retire_run() {
    local root="$1"
    env -i PATH="$stub_dir:$PATH" STUB_CALLS="$calls" ADMIN_USER=deploy INSTALL_DIR="$root/install" HARDEN_FS_ROOT="$root" \
        bash -c 'source "$0"; retire_old_ci' "$server_dir/harden.sh" > /dev/null 2>&1
}

test_harden_retires_old_ci() {
    local root="$work/old-ci" path
    printf '#!/usr/bin/env bash\necho "usermod|$*" >> "$STUB_CALLS"\n' > "$stub_dir/usermod"
    printf '#!/usr/bin/env bash\nexit 0\n' > "$stub_dir/id"
    chmod +x "$stub_dir/usermod" "$stub_dir/id"
    : > "$calls"
    make_old_ci_tree "$root"
    retire_run "$root" || fail "harden: the retire step failed"
    for path in etc/ci-deploy.conf etc/ssh/authorized_keys.d/ci-deploy etc/ssh/sshd_config.d/99-ci-deploy.conf \
        etc/sudoers.d/ci-deploy usr/local/sbin/ci-deploy usr/local/sbin/ci-deploy-run var/lock/ci-deploy.lock install/.ci-deploy.log; do
        [[ ! -e "$root/$path" ]] || fail "harden: $path was not removed"
    done
    [[ -e "$root/etc/ssh/authorized_keys.d/other" ]] || fail "harden: an unrelated key file was removed"
    grep -q '^usermod|--lock --expiredate 1 --shell /usr/sbin/nologin ci-deploy$' "$calls" || fail "harden: the old account was not locked"

    # No record of the account name: only key files with our forced command go.
    make_old_ci_tree "$root"
    rm "$root/etc/ci-deploy.conf"
    retire_run "$root" || fail "harden: the retire step failed without a record"
    [[ ! -e "$root/etc/ssh/authorized_keys.d/ci-deploy" ]] || fail "harden: the key file with the forced command stayed"
    [[ -e "$root/etc/ssh/authorized_keys.d/other" ]] || fail "harden: an unrelated key file was removed (no record)"

    # The admin account is never retired, even if the record names it.
    : > "$calls"
    make_old_ci_tree "$root" deploy
    retire_run "$root" || fail "harden: the retire step failed for a record naming the admin"
    ! grep -q '^usermod' "$calls" || fail "harden: the admin account was locked"
}

# Runs a harden.sh function against a scratch root with stub systemctl. Calls are recorded in $calls.
daemon_run() {
    local root="$1" func="$2"
    shift 2
    printf '#!/usr/bin/env bash\necho "systemctl|$*" >> "$STUB_CALLS"\n' > "$stub_dir/systemctl"
    chmod +x "$stub_dir/systemctl"
    env -i PATH="$stub_dir:$PATH" STUB_CALLS="$calls" HARDEN_FS_ROOT="$root" "$@" \
        bash -c 'source "$0"; "$1"' "$server_dir/harden.sh" "$func" > /dev/null 2>&1
}

test_harden_merges_docker_daemon_json() {
    local root="$work/docker-root" file rc=0
    file="$root/etc/docker/daemon.json"
    rm -rf "$root"
    mkdir -p "$root/etc/docker"
    printf '{"dns":["192.0.2.53"],"live-restore":false}\n' > "$file"
    daemon_run "$root" configure_docker_daemon || fail "harden: the daemon.json merge failed"
    jq -e '.dns == ["192.0.2.53"] and .["live-restore"] == true and .["no-new-privileges"] == true
        and .["log-driver"] == "json-file" and .["log-opts"]["max-size"] == "10m"' "$file" > /dev/null \
        || fail "harden: daemon.json lost a key or lacks a new one"
    daemon_run "$root" configure_docker_daemon || rc=$?
    [[ "$rc" -eq 1 ]] || fail "harden: an unchanged daemon.json was reported as changed (rc=$rc)"

    # A log driver the owner chose is kept, and json-file options are not forced onto it.
    printf '{"log-driver":"local"}\n' > "$file"
    daemon_run "$root" configure_docker_daemon || fail "harden: the daemon.json merge failed for another log driver"
    jq -e '.["log-driver"] == "local" and (has("log-opts") | not)' "$file" > /dev/null \
        || fail "harden: another log driver was overwritten or got json-file options"

    # A file that is not valid JSON is never touched.
    printf '{broken' > "$file"
    if daemon_run "$root" configure_docker_daemon; then fail "harden: an invalid daemon.json was accepted"; fi
    [[ "$(cat "$file")" == "{broken" ]] || fail "harden: an invalid daemon.json was rewritten"
}

test_harden_restarts_docker_only_when_changed() {
    local root="$work/docker-restart"
    rm -rf "$root"
    mkdir -p "$root"
    : > "$calls"
    daemon_run "$root" apply_docker_daemon || fail "harden: apply_docker_daemon failed on a new file"
    grep -Fxq "systemctl|restart docker" "$calls" || fail "harden: docker was not restarted after the file changed"
    : > "$calls"
    daemon_run "$root" apply_docker_daemon || fail "harden: apply_docker_daemon failed on an unchanged file"
    ! grep -q "restart docker" "$calls" || fail "harden: docker was restarted although the file did not change"
    rm -rf "$root"
    mkdir -p "$root"
    : > "$calls"
    daemon_run "$root" apply_docker_daemon SKIP_DOCKER_RESTART=1 || fail "harden: apply_docker_daemon failed with SKIP_DOCKER_RESTART"
    ! grep -q "restart docker" "$calls" || fail "harden: docker was restarted although SKIP_DOCKER_RESTART=1"
}

# Runs harden.sh's verify_ssh against a stub sshd. $1 is the forcecommand line the stub reports for the
# admin user; the real sshd -T prints "forcecommand none" for an account without one.
harden_verify() {
    local sshd_dir="$work/sshd-stub"
    mkdir -p "$sshd_dir"
    cat > "$sshd_dir/sshd" <<'STUB'
#!/usr/bin/env bash
printf '%s\n' "passwordauthentication no" "permitrootlogin no" "kbdinteractiveauthentication no"
case "$*" in
    *user=deploy,*) [[ -z "$ADMIN_FORCECOMMAND" ]] || echo "$ADMIN_FORCECOMMAND" ;;
esac
STUB
    chmod +x "$sshd_dir/sshd"
    env -i PATH="$sshd_dir:$PATH" ADMIN_FORCECOMMAND="$1" ADMIN_USER=deploy \
        bash -c 'source "$0"; verify_ssh' "$server_dir/harden.sh" > /dev/null 2>&1
}

test_harden_verify_ssh() {
    harden_verify "forcecommand none" || fail "harden: 'forcecommand none' for the admin was taken as a leak"
    harden_verify "" || fail "harden: no forcecommand line for the admin was taken as a leak"
    if harden_verify "forcecommand /usr/local/sbin/ci-deploy"; then
        fail "harden: a forced command on the admin account was not caught"
    fi
}

write_stubs
write_tarball
test_unchanged_sha_is_a_noop
test_first_run_counts_the_running_tag
test_missing_image_is_a_noop
test_new_sha_deploys
test_docker_files_readable_under_strict_umask
test_failed_deploy_is_recorded_and_restored
test_transient_failure_is_not_recorded
test_waiting_is_logged_once
test_manual_rollback_is_left_alone
test_malformed_sha_is_refused
test_busy_lock_exits_quietly
test_not_on_main_is_refused
test_bad_archives
test_overrides_need_the_flag
test_deploy_commit_refuses_bad_sha_directly
test_conf_is_validated
test_harden_inputs
test_harden_admin_ips
test_harden_retires_old_ci
test_harden_verify_ssh
test_harden_merges_docker_daemon_json
test_harden_restarts_docker_only_when_changed
test_harden_never_leaves_a_broken_sshd_config

if [[ "$failures" -gt 0 ]]; then
    echo "$failures check(s) failed" >&2
    exit 1
fi
echo "autodeploy tests passed"
