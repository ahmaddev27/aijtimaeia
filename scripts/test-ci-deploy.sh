#!/usr/bin/env bash
# CI test of the GitHub deploy path: docker/server/ci-deploy.sh (the SSH forced command) and ci-deploy-run.sh,
# against stub sudo, docker, curl, flock and logger on PATH (no root, no Docker, no network, fake token).
# Also checks the input validation of docker/server/harden.sh by sourcing it. Run by the "Deploy script" job
# in .github/workflows/ci.yml.
# The stubs are written with quoted heredocs and printf on purpose: nothing may expand while writing them.
# shellcheck disable=SC2016
set -euo pipefail

repo_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
work="$(mktemp -d)"
trap 'rm -rf -- "$work"' EXIT
stub_dir="$work/bin"
install_dir="$work/install"
calls="$work/calls.log"
syslog="$work/syslog.log"
conf="$work/ci-deploy.conf"
sha="0123456789abcdef0123456789abcdef01234567"
# Shaped like a GitHub job token since 2026: about 520 characters with dots between parts. Built here, so
# no literal in this file looks like a real secret.
token="FakeTokenForTestsOnly.$(printf 'x%.0s' {1..480}).sig_-0123456789"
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
    # sudo -n -u <user> <command...>: record the user, run the command as ourselves.
    cat > "$stub_dir/sudo" <<'STUB'
#!/usr/bin/env bash
[[ "$1" == "-n" && "$2" == "-u" ]] || { echo "sudo stub: unexpected arguments" >&2; exit 99; }
echo "sudo|as=$3|$4|${*:5}" >> "$STUB_CALLS"
shift 3
exec "$@"
STUB
    # docker: never records stdin, only its length, so the log can be searched for the token.
    cat > "$stub_dir/docker" <<'STUB'
#!/usr/bin/env bash
echo "docker|DOCKER_CONFIG_set=$([[ -d "${DOCKER_CONFIG:-}" ]] && echo yes || echo no)|$*" >> "$STUB_CALLS"
if [[ "$1" == "login" ]]; then
    secret="$(cat)"
    echo "docker-login-stdin-length=${#secret}" >> "$STUB_CALLS"
fi
[[ "$1" != "pull" || "${STUB_PULL_FAIL:-0}" != "1" ]] || { echo "manifest unknown" >&2; exit 1; }
STUB
    # curl: serves the fake tarball and notes only whether the Authorization header carried the token.
    cat > "$stub_dir/curl" <<'STUB'
#!/usr/bin/env bash
output="" header_file="" url=""
while [[ $# -gt 0 ]]; do
    case "$1" in
        --output) output="$2"; shift 2 ;;
        --header) [[ "$2" == @* ]] && header_file="${2#@}"; shift 2 ;;
        --max-time | --proto | --proto-redir) shift 2 ;;
        --*) shift ;;
        *) url="$1"; shift ;;
    esac
done
auth="no"
[[ -n "$header_file" ]] && grep -q "^Authorization: Bearer ${STUB_TOKEN}$" "$header_file" && auth="yes"
echo "curl|auth_header=$auth|$url" >> "$STUB_CALLS"
if [[ "$url" == */compare/* ]]; then
    printf '{"status":"%s"}\n' "${STUB_COMPARE_STATUS:-ahead}" > "$output"
else
    cp "$STUB_TARBALL" "$output"
fi
STUB
    printf '#!/usr/bin/env bash\necho "flock|$*" >> "$STUB_CALLS"\n' > "$stub_dir/flock"
    printf '#!/usr/bin/env bash\nshift 2\necho "$*" >> "$STUB_SYSLOG"\n' > "$stub_dir/logger"
    chmod +x "$stub_dir"/*
}

write_tarball() {
    local top="$work/tar-src/owner-repo-${sha:0:7}"
    rm -rf "$work/tar-src"
    mkdir -p "$top/docker/server" "$top/app"
    printf '#!/usr/bin/env bash\necho "deploy.sh|INSTALL_DIR=$INSTALL_DIR|DOCKER_CONFIG_set=$([[ -d "${DOCKER_CONFIG:-}" ]] && echo yes || echo no)|$*" >> "$STUB_CALLS"\nexit "${STUB_DEPLOY_EXIT:-0}"\n' > "$top/docker/server/deploy.sh"
    chmod +x "$top/docker/server/deploy.sh"
    echo "not part of docker/" > "$top/app/secret.txt"
    # Like GitHub: one top-level directory named owner-repo-sha, no "./" prefix.
    tar -czf "$work/source.tar.gz" -C "$work/tar-src" "owner-repo-${sha:0:7}"
}

reset_state() {
    rm -rf "$install_dir" "$calls" "$syslog"
    mkdir -p "$install_dir/docker/server"
    echo old > "$install_dir/docker/OLD_MARKER"
    : > "$calls"
    : > "$syslog"
    printf 'ADMIN_USER=deploy\nINSTALL_DIR=%s\nIMAGE_REPO=ghcr.io/example-owner/example-repo\nSOURCE_REPO=example-owner/example-repo\n' "$install_dir" > "$conf"
}

# run_forced <ssh original command> <stdin text>
run_forced() {
    reset_state
    set +e
    out="$(printf '%b' "$2" | env -i PATH="$stub_dir:$PATH" HOME="$work" \
        CI_DEPLOY_TEST=1 SSH_ORIGINAL_COMMAND="$1" CI_DEPLOY_CONF="$conf" CI_DEPLOY_RUN="$repo_root/docker/server/ci-deploy-run.sh" \
        CI_DEPLOY_LOCK="$work/lock" CI_DEPLOY_API="https://api.example.invalid" \
        STUB_CALLS="$calls" STUB_SYSLOG="$syslog" STUB_TOKEN="$token" STUB_TARBALL="$tarball" STUB_COMPARE_STATUS="${STUB_COMPARE_STATUS:-ahead}" \
        STUB_PULL_FAIL="${STUB_PULL_FAIL:-0}" STUB_DEPLOY_EXIT="${STUB_DEPLOY_EXIT:-0}" \
        bash "$repo_root/docker/server/ci-deploy.sh" 2>&1)"
    code=$?
    set -e
}

good_stdin="octocat\n${token}\n"

expect_refused() {
    local label="$1" command="$2" stdin="${3-$good_stdin}"
    run_forced "$command" "$stdin"
    [[ "$code" -eq 2 ]] || fail "$label: expected exit 2, got $code"
    ! grep -q '^docker\|^curl\|^sudo' "$calls" || fail "$label: reached sudo, docker or curl"
}

test_refusals() {
    expect_refused "empty command" ""
    expect_refused "wrong verb" "rollback $sha"
    expect_refused "no tag" "deploy"
    expect_refused "short tag" "deploy abc123"
    expect_refused "latest tag" "deploy latest"
    expect_refused "uppercase sha" "deploy ${sha^^}"
    expect_refused "extra argument" "deploy $sha now"
    expect_refused "semicolon" "deploy $sha; id"
    expect_refused "command substitution" 'deploy $(id)'
    expect_refused "pipe" "deploy $sha | cat"
    expect_refused "newline" $'deploy '"$sha"$'\nid'
    expect_refused "missing token" "deploy $sha" "octocat\n"
    expect_refused "empty stdin" "deploy $sha" ""
    expect_refused "token with a space" "deploy $sha" "octocat\nbad token value 0123456789\n"
    expect_refused "token with a tab" "deploy $sha" "octocat\nbad\ttoken0123456789abcdef\n"
    expect_refused "token over 4096 characters" "deploy $sha" "octocat\n$(printf 'y%.0s' {1..4097})\n"
}

test_accepts_valid_deploy() {
    run_forced "deploy $sha" "$good_stdin"
    [[ "$code" -eq 0 ]] || fail "valid deploy: exit $code ($out)"
    grep -q "^sudo|as=deploy|$repo_root/docker/server/ci-deploy-run.sh|$sha$" "$calls" || fail "sudo was not called for the admin user with the tag"
    grep -q "^docker|DOCKER_CONFIG_set=yes|login ghcr.io -u octocat --password-stdin$" "$calls" || fail "docker login missing"
    grep -q "^docker-login-stdin-length=${#token}$" "$calls" || fail "the token did not reach docker login on stdin"
    grep -q "^docker|.*|pull ghcr.io/example-owner/example-repo:$sha$" "$calls" || fail "docker pull missing"
    grep -q "^curl|auth_header=yes|https://api.example.invalid/repos/example-owner/example-repo/tarball/$sha$" "$calls" || fail "tarball download missing or without the token header"
    grep -q "^deploy.sh|INSTALL_DIR=$install_dir|DOCKER_CONFIG_set=yes|$sha ghcr.io/example-owner/example-repo$" "$calls" || fail "deploy.sh not run with tag and the image repo from the conf"
    [[ ! -e "$install_dir/docker/OLD_MARKER" ]] || fail "the old docker/ directory was not replaced"
    [[ ! -e "$install_dir/app" && ! -e "$install_dir/docker/app" ]] || fail "files outside docker/ were extracted"
    [[ ! -e "$install_dir/.docker.new" && ! -e "$install_dir/.docker.prev" ]] || fail "staging or previous copy left behind"
}

test_token_never_leaks() {
    run_forced "deploy $sha" "$good_stdin"
    ! grep -rqF "$token" "$calls" "$syslog" || fail "the token appears in a log"
    [[ "$out" != *"$token"* ]] || fail "the token appears in the output"
    run_forced "deploy $sha" "octocat\n${token}\nextra"
    [[ "$out" != *"$token"* ]] || fail "the token appears in the output (extra stdin)"
    STUB_PULL_FAIL=1 run_forced "deploy $sha" "$good_stdin"
    [[ "$code" -ne 0 ]] || fail "a failing docker pull must fail the deploy"
    ! grep -rqF "$token" "$calls" "$syslog" || fail "the token appears in a log after a failure"
    [[ "$out" != *"$token"* ]] || fail "the token appears in the output after a failure"
    ! grep -q '^deploy.sh' "$calls" || fail "deploy.sh ran although the pull failed"
}

test_logging_and_exit_code() {
    run_forced "deploy $sha" "$good_stdin"
    grep -q "tag=$sha result=exit-0" "$syslog" || fail "success not logged with tag and result"
    STUB_DEPLOY_EXIT=3 run_forced "deploy $sha" "$good_stdin"
    [[ "$code" -eq 3 ]] || fail "the deploy.sh exit code must be returned (got $code)"
    grep -q "tag=$sha result=exit-3" "$syslog" || fail "failure not logged"
    run_forced "deploy $sha; id" "$good_stdin"
    grep -q "result=refused" "$syslog" || fail "refusal not logged"
    ! grep -q ';' "$syslog" || fail "client text reached the log"
}

test_repo_and_path_only_from_conf() {
    reset_state
    set +e
    printf '%b' "$good_stdin" | env -i PATH="$stub_dir:$PATH" HOME="$work" \
        CI_DEPLOY_TEST=1 SSH_ORIGINAL_COMMAND="deploy $sha" CI_DEPLOY_CONF="$conf" CI_DEPLOY_RUN="$repo_root/docker/server/ci-deploy-run.sh" \
        CI_DEPLOY_LOCK="$work/lock" CI_DEPLOY_API="https://api.example.invalid" \
        IMAGE_REPO="ghcr.io/attacker/evil" INSTALL_DIR="$work/elsewhere" SOURCE_REPO="attacker/evil" \
        STUB_CALLS="$calls" STUB_SYSLOG="$syslog" STUB_TOKEN="$token" STUB_TARBALL="$work/source.tar.gz" \
        bash "$repo_root/docker/server/ci-deploy.sh" > /dev/null 2>&1
    set -e
    ! grep -q 'attacker' "$calls" || fail "a client environment variable changed the image or source repository"
    [[ ! -e "$work/elsewhere" ]] || fail "a client environment variable changed the install path"
    grep -q "pull ghcr.io/example-owner/example-repo:$sha" "$calls" || fail "image repo not taken from the conf"
}

# Builds a tarball like GitHub's: one top-level directory, no "./" prefix. $1 = variant, $2 = output file.
make_tarball() {
    local variant="$1" out="$2" top="$work/tar-$1/owner-repo-${sha:0:7}" extra=()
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
    tar -czf "$out" "${extra[@]}" -C "$work/tar-$variant" "owner-repo-${sha:0:7}"
}

expect_bad_archive() {
    local variant="$1"
    tarball="$work/$variant.tar.gz"
    make_tarball "$variant" "$tarball"
    run_forced "deploy $sha" "$good_stdin"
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

test_commit_must_be_on_main() {
    local state
    for state in diverged behind; do
        STUB_COMPARE_STATUS="$state" run_forced "deploy $sha" "$good_stdin"
        [[ "$code" -ne 0 ]] || fail "compare status $state: the deploy must be refused"
        [[ "$out" == *"not on main"* ]] || fail "compare status $state: no clear message ($out)"
        ! grep -q '/tarball/' "$calls" || fail "compare status $state: the archive was downloaded"
        ! grep -q '^docker' "$calls" || fail "compare status $state: docker login or pull ran before the main check"
        ! grep -q '^deploy.sh' "$calls" || fail "compare status $state: deploy.sh ran"
    done
    STUB_COMPARE_STATUS=identical run_forced "deploy $sha" "$good_stdin"
    [[ "$code" -eq 0 ]] || fail "compare status identical must be accepted"
    grep -q "^curl|auth_header=yes|.*/compare/${sha}...heads/main$" "$calls" || fail "the main check is missing or has the wrong direction"
}

test_failed_deploy_restores_old_files() {
    STUB_DEPLOY_EXIT=3 run_forced "deploy $sha" "$good_stdin"
    [[ -e "$install_dir/docker/OLD_MARKER" ]] || fail "the previous docker/ directory was not restored after a failed deploy"
    [[ ! -e "$install_dir/.docker.prev" ]] || fail ".docker.prev left behind after a restore"
}

test_test_overrides_need_the_flag() {
    reset_state
    set +e
    printf '%b' "$good_stdin" | env -i PATH="$stub_dir:$PATH" HOME="$work" \
        SSH_ORIGINAL_COMMAND="deploy $sha" CI_DEPLOY_CONF="$conf" CI_DEPLOY_RUN="$repo_root/docker/server/ci-deploy-run.sh" \
        STUB_CALLS="$calls" STUB_SYSLOG="$syslog" bash "$repo_root/docker/server/ci-deploy.sh" > /dev/null 2>&1
    code=$?
    set -e
    [[ "$code" -eq 2 ]] || fail "CI_DEPLOY_CONF was honoured without CI_DEPLOY_TEST=1 (exit $code)"
    ! grep -q '^sudo' "$calls" || fail "the hand-off ran with a client-chosen configuration"
}

test_run_script_refuses_bad_tag_directly() {
    reset_state
    set +e
    out="$(printf '%b' "$good_stdin" | env -i PATH="$stub_dir:$PATH" CI_DEPLOY_TEST=1 CI_DEPLOY_CONF="$conf" CI_DEPLOY_LOCK="$work/lock" \
        STUB_CALLS="$calls" bash "$repo_root/docker/server/ci-deploy-run.sh" 'latest' 2>&1)"
    code=$?
    set -e
    [[ "$code" -eq 64 ]] || fail "ci-deploy-run must refuse a non-sha tag itself (got $code)"
    [[ ! -s "$calls" ]] || fail "ci-deploy-run touched docker or curl before validating"
}

harden_check() {
    env -i PATH="$PATH" ADMIN_USER=deploy "$@" bash -c 'source "$0"; validate_ci_inputs' "$repo_root/docker/server/harden.sh" > /dev/null 2>&1
}

test_harden_inputs() {
    local key="ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIFakeFakeFakeFakeFakeFakeFakeFakeFake0123 ci@example"
    local base=(CI_USER=ci-deploy "CI_PUBKEY=$key" CI_IMAGE_REPO=ghcr.io/example-owner/example-repo CI_SOURCE_REPO=example-owner/example-repo)
    harden_check || fail "harden: no CI variables must stay valid"
    harden_check "${base[@]}" || fail "harden: a valid set was refused"
    local name replaced
    for replaced in "CI_USER=Bad User" "CI_USER=deploy" "CI_USER=root" \
        "CI_PUBKEY=ssh-rsa AAAAB3NzaC1yc2EAAAADAQABAAABAQ" "CI_PUBKEY=$key"$'\n'"$key" "CI_PUBKEY=${key} \"; id" \
        "CI_IMAGE_REPO=ghcr.io/Example/Repo" "CI_IMAGE_REPO=docker.io/example/repo" "CI_IMAGE_REPO=ghcr.io/example/repo;id" \
        "CI_SOURCE_REPO=example" "CI_SOURCE_REPO=a/b/c" "CI_SOURCE_REPO=a/b c"; do
        name="${replaced%%=*}"
        local args=()
        local item
        for item in "${base[@]}"; do [[ "$item" == "$name="* ]] || args+=("$item"); done
        if harden_check "${args[@]}" "$replaced"; then
            fail "harden: accepted $name=${replaced#*=}"
        fi
    done
    if harden_check CI_USER=ci-deploy; then fail "harden: a partial set was accepted"; fi
}

# Runs harden.sh's verify_ssh against a stub sshd. $1 is the forcecommand line the stub reports for the
# admin user; the real sshd -T prints "forcecommand none" for an account without one.
harden_verify() {
    local sshd_dir="$work/sshd-stub"
    local key="ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIFakeFakeFakeFakeFakeFakeFakeFakeFake0123 ci@example"
    mkdir -p "$sshd_dir"
    cat > "$sshd_dir/sshd" <<'STUB'
#!/usr/bin/env bash
printf '%s\n' "passwordauthentication no" "permitrootlogin no" "kbdinteractiveauthentication no"
case "$*" in
    *user=ci-deploy,*) echo "forcecommand /usr/local/sbin/ci-deploy" ;;
    *user=deploy,*) [[ -z "$ADMIN_FORCECOMMAND" ]] || echo "$ADMIN_FORCECOMMAND" ;;
esac
STUB
    chmod +x "$sshd_dir/sshd"
    env -i PATH="$sshd_dir:$PATH" ADMIN_FORCECOMMAND="$1" ADMIN_USER=deploy CI_USER=ci-deploy "CI_PUBKEY=$key" \
        CI_IMAGE_REPO=ghcr.io/example-owner/example-repo CI_SOURCE_REPO=example-owner/example-repo \
        bash -c 'source "$0"; verify_ssh' "$repo_root/docker/server/harden.sh" > /dev/null 2>&1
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
test_refusals
test_accepts_valid_deploy
test_token_never_leaks
test_logging_and_exit_code
test_repo_and_path_only_from_conf
test_bad_archives
test_commit_must_be_on_main
test_failed_deploy_restores_old_files
test_test_overrides_need_the_flag
test_run_script_refuses_bad_tag_directly
test_harden_inputs
test_harden_verify_ssh

if [[ "$failures" -gt 0 ]]; then
    echo "$failures check(s) failed" >&2
    exit 1
fi
echo "ci-deploy tests passed"
