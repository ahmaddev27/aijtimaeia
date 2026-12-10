#!/usr/bin/env bash
# Hardens a fresh Ubuntu LTS server (22.04 or 24.04). Run as root, after copying your SSH public key
# to the admin user and checking that you can log in with it. Safe to run again (idempotent).
#
# Usage: sudo ADMIN_IPS="203.0.113.10 203.0.113.11" ADMIN_USER=deploy docker/server/harden.sh
#   ADMIN_IPS   space separated addresses allowed to reach SSH (required)
#   ADMIN_USER  the account that must already hold an authorized key (required)
#   SSH_PORT    default 22
#   INSTALL_DIR default /opt/aijtimaeia (only used for the CI user below)
#
# Optional: a second SSH user for GitHub Actions. The repository is public, so a runner cannot be trusted
# with a shell. The user can run exactly one thing, /usr/local/sbin/ci-deploy ("deploy <commit sha>").
# All four variables must be set together:
#   CI_USER         account name, for example ci-deploy
#   CI_PUBKEY       exactly one line: ssh-ed25519 AAAA... (the public half of the DEPLOY_SSH_KEY secret)
#   CI_IMAGE_REPO   ghcr.io/<owner>/<repo>, lower case: the only image the CI user can deploy
#   CI_SOURCE_REPO  <owner>/<repo>: where the docker/ files of that commit are downloaded from
# With them, SSH is opened to the world in UFW (the CI user's key and forced command are the gate); the
# admin account stays limited to ADMIN_IPS by sshd (AllowUsers admin@ip).
#
# Docker bypasses UFW for published ports. This script cannot fix that, so the stack publishes only 80
# and 443 (docker/compose.prod.yml) and nothing else is ever added there.
set -euo pipefail

ssh_port="${SSH_PORT:-22}"
admin_user="${ADMIN_USER:-}"
admin_ips="${ADMIN_IPS:-}"
ci_user="${CI_USER:-}"
ci_pubkey="${CI_PUBKEY:-}"
ci_image_repo="${CI_IMAGE_REPO:-}"
ci_source_repo="${CI_SOURCE_REPO:-}"
install_dir="${INSTALL_DIR:-/opt/aijtimaeia}"
script_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

die() {
    echo "error: $*" >&2
    exit 1
}

ci_enabled() {
    [[ -n "$ci_user$ci_pubkey$ci_image_repo$ci_source_repo" ]]
}

# Pure input checks (no root, no files), so scripts/test-ci-deploy.sh can run them.
validate_ci_inputs() {
    ci_enabled || return 0
    [[ -n "$ci_user" && -n "$ci_pubkey" && -n "$ci_image_repo" && -n "$ci_source_repo" ]] \
        || die "CI_USER, CI_PUBKEY, CI_IMAGE_REPO and CI_SOURCE_REPO must be set together"
    [[ "$ci_user" =~ ^[a-z][a-z0-9-]{1,30}$ ]] || die "invalid CI_USER"
    [[ "$ci_user" != "$admin_user" && "$ci_user" != "root" ]] || die "CI_USER must be a dedicated account"
    [[ "$ci_pubkey" =~ ^ssh-ed25519\ AAAA[A-Za-z0-9+/]{40,}={0,2}(\ [A-Za-z0-9@._-]+)?$ ]] \
        || die "CI_PUBKEY must be exactly one ssh-ed25519 public key line"
    [[ "$ci_image_repo" =~ ^ghcr\.io/[a-z0-9._-]+/[a-z0-9._/-]+$ ]] \
        || die "CI_IMAGE_REPO must look like ghcr.io/owner/repo, lower case"
    [[ "$ci_source_repo" =~ ^[A-Za-z0-9._-]+/[A-Za-z0-9._-]+$ ]] || die "CI_SOURCE_REPO must look like owner/repo"
}

require_inputs() {
    [[ "$(id -u)" -eq 0 ]] || die "run as root"
    [[ -n "$admin_user" ]] || die "ADMIN_USER is required"
    [[ -n "$admin_ips" ]] || die "ADMIN_IPS is required: the admin account must never be open to the world"
    [[ "$ssh_port" =~ ^[0-9]+$ ]] || die "SSH_PORT must be a number"
    local ip
    for ip in $admin_ips; do
        [[ "$ip" =~ ^[0-9A-Fa-f:./]+$ ]] || die "invalid address in ADMIN_IPS: $ip"
    done
    validate_ci_inputs
    local keys="/home/$admin_user/.ssh/authorized_keys"
    [[ -s "$keys" ]] || die "$keys is empty: add your public key before turning passwords off"
    if ci_enabled; then
        local file
        for file in ci-deploy.sh ci-deploy-run.sh; do
            [[ -f "$script_dir/$file" ]] || die "$script_dir/$file is missing"
        done
    fi
}

install_packages() {
    export DEBIAN_FRONTEND=noninteractive
    apt-get update -y
    apt-get install -y ufw fail2ban unattended-upgrades apt-listchanges jq
}

allow_users_line() {
    local line="" ip
    for ip in $admin_ips; do
        line+="${admin_user}@${ip} "
    done
    ci_enabled && line+="$ci_user"
    printf '%s' "${line% }"
}

# sshd keeps the FIRST value it reads for a keyword and reads drop-ins in lexical order. Ubuntu cloud images
# ship 50-cloud-init.conf with "PasswordAuthentication yes", so a 99- file would lose. 00- wins.
write_hardening_conf() {
    rm -f /etc/ssh/sshd_config.d/99-hardening.conf
    cat > /etc/ssh/sshd_config.d/00-hardening.conf <<CONF
Port ${ssh_port}
PermitRootLogin no
PasswordAuthentication no
KbdInteractiveAuthentication no
PubkeyAuthentication yes
AllowUsers $(allow_users_line)
MaxAuthTries 3
LoginGraceTime 20
MaxStartups 10:30:60
X11Forwarding no
CONF
}

# A Match block lasts until the next Match or the end of the file it is in, so it sits alone, last in its own
# file, and 99- sorts after every other drop-in. The global settings above can never fall inside it.
write_ci_match_conf() {
    cat > /etc/ssh/sshd_config.d/99-ci-deploy.conf <<CONF
Match User ${ci_user}
    AuthorizedKeysFile /etc/ssh/authorized_keys.d/${ci_user}
    PasswordAuthentication no
    ForceCommand /usr/local/sbin/ci-deploy
    PermitTTY no
    AllowTcpForwarding no
    AllowStreamLocalForwarding no
    AllowAgentForwarding no
    X11Forwarding no
    PermitTunnel no
    GatewayPorts no
    PermitUserRC no
CONF
}

# Reads what sshd really uses, not what we wrote: another file may win.
verify_ssh() {
    local effective want
    effective="$(sshd -T)"
    for want in "passwordauthentication no" "permitrootlogin no" "kbdinteractiveauthentication no"; do
        grep -qix "$want" <<< "$effective" || die "sshd does not report '$want': another file overrides the hardening"
    done
    ci_enabled || return 0
    effective="$(sshd -T -C "user=${ci_user},host=ci,addr=192.0.2.1")"
    grep -qix 'forcecommand /usr/local/sbin/ci-deploy' <<< "$effective" \
        || die "sshd does not force /usr/local/sbin/ci-deploy for ${ci_user}"
    effective="$(sshd -T -C "user=${admin_user},host=admin,addr=192.0.2.1")"
    # sshd -T reports "forcecommand none" for a user without one, so only another value is a leak.
    if grep -qi '^forcecommand ' <<< "$effective" && ! grep -qix 'forcecommand none' <<< "$effective"; then
        die "the forced command leaked to ${admin_user}"
    fi
}

configure_ssh() {
    write_hardening_conf
    if ci_enabled; then
        write_ci_match_conf
    else
        rm -f /etc/ssh/sshd_config.d/99-ci-deploy.conf
    fi
    sshd -t
    systemctl reload ssh || systemctl reload sshd
    verify_ssh
}

create_ci_user() {
    if id -u "$ci_user" > /dev/null 2>&1; then
        # Re-enabling after a run without CI: lift the expiry and give the shell back. The password stays locked.
        usermod --expiredate "" --shell /bin/bash "$ci_user"
    else
        useradd --system --no-create-home --home-dir /nonexistent \
            --shell /bin/bash --comment "GitHub Actions deploy (forced command only)" "$ci_user"
    fi
    install -d -m 755 -o root -g root /etc/ssh/authorized_keys.d
    # Root-owned, so the CI user can never add a key or change the forced command.
    printf 'restrict,command="/usr/local/sbin/ci-deploy" %s\n' "$ci_pubkey" > "/etc/ssh/authorized_keys.d/${ci_user}"
    chown root:root "/etc/ssh/authorized_keys.d/${ci_user}"
    chmod 644 "/etc/ssh/authorized_keys.d/${ci_user}"
}

install_ci_scripts() {
    install -m 755 -o root -g root "$script_dir/ci-deploy.sh" /usr/local/sbin/ci-deploy
    install -m 755 -o root -g root "$script_dir/ci-deploy-run.sh" /usr/local/sbin/ci-deploy-run
    # The client picks only the tag. Repository and path are fixed here.
    cat > /etc/ci-deploy.conf <<CONF
CI_USER=${ci_user}
ADMIN_USER=${admin_user}
INSTALL_DIR=${install_dir}
IMAGE_REPO=${ci_image_repo}
SOURCE_REPO=${ci_source_repo}
CONF
    # World-readable on purpose: ci-deploy (the CI user) and ci-deploy-run (the admin user) both read it, and it
    # holds no secret. Only root can change it.
    chown root:root /etc/ci-deploy.conf
    chmod 644 /etc/ci-deploy.conf
}

configure_ci_sudoers() {
    local tmp
    tmp="$(mktemp)"
    cat > "$tmp" <<CONF
# Written by harden.sh. The CI account may run this one script as the admin user and nothing else; it cannot
# pass environment variables to it.
Defaults:${ci_user} !requiretty
Defaults:${ci_user} !setenv
${ci_user} ALL=(${admin_user}) NOPASSWD: /usr/local/sbin/ci-deploy-run
CONF
    visudo -cf "$tmp" > /dev/null || { rm -f "$tmp"; die "generated sudoers file is invalid"; }
    install -m 440 -o root -g root "$tmp" /etc/sudoers.d/ci-deploy
    rm -f "$tmp"
}

# The CI account name a previous run recorded in /etc/ci-deploy.conf (empty when there was none).
previous_ci_user() {
    local name
    name="$(grep -E '^CI_USER=' /etc/ci-deploy.conf 2> /dev/null | tail -n 1 | cut -d= -f2- || true)"
    [[ "$name" =~ ^[a-z][a-z0-9-]{1,30}$ ]] && printf '%s' "$name"
    return 0
}

# Takes the CI account out of service: no key, no login, no shell. The account itself stays (its name is
# kept in the logs); a later run with the same name re-enables it.
retire_ci_account() {
    local name="$1"
    if [[ "$name" == "$admin_user" || "$name" == "root" ]]; then
        echo "warning: not retiring '${name}': it is the admin account or root" >&2
        return 0
    fi
    rm -f "/etc/ssh/authorized_keys.d/${name}"
    if id -u "$name" > /dev/null 2>&1; then
        usermod --lock --expiredate 1 --shell /usr/sbin/nologin "$name"
    fi
}

# No CI_USER was recorded (the conf is missing or from an older run): remove only the key files that carry
# our forced command. Other key files are not touched.
remove_unrecorded_ci_keys() {
    local file
    for file in /etc/ssh/authorized_keys.d/*; do
        [[ -f "$file" ]] || continue
        grep -qF 'command="/usr/local/sbin/ci-deploy"' "$file" && rm -f "$file"
    done
    return 0
}

# A rerun without CI (or with another CI_USER) must not leave the old way in.
retire_previous_ci() {
    local previous
    previous="$(previous_ci_user)"
    if ci_enabled; then
        [[ -z "$previous" || "$previous" == "$ci_user" ]] || retire_ci_account "$previous"
        return 0
    fi
    if [[ -n "$previous" ]]; then
        retire_ci_account "$previous"
    else
        remove_unrecorded_ci_keys
    fi
    rm -f /etc/sudoers.d/ci-deploy /usr/local/sbin/ci-deploy /usr/local/sbin/ci-deploy-run /etc/ci-deploy.conf
}

configure_ci_deploy() {
    retire_previous_ci
    ci_enabled || return 0
    create_ci_user
    install_ci_scripts
    configure_ci_sudoers
}

configure_firewall() {
    ufw --force reset
    ufw default deny incoming
    ufw default allow outgoing
    ufw allow 80/tcp
    ufw allow 443/tcp
    if ci_enabled; then
        ufw allow "${ssh_port}/tcp"
    else
        local ip
        for ip in $admin_ips; do
            ufw allow from "$ip" to any port "$ssh_port" proto tcp
        done
    fi
    ufw --force enable
}

configure_fail2ban() {
    cat > /etc/fail2ban/jail.d/sshd-hardening.local <<CONF
[sshd]
enabled = true
port = ${ssh_port}
maxretry = 4
findtime = 10m
bantime = 1h
CONF
    systemctl enable --now fail2ban
    systemctl restart fail2ban
}

configure_updates() {
    cat > /etc/apt/apt.conf.d/20auto-upgrades <<CONF
APT::Periodic::Update-Package-Lists "1";
APT::Periodic::Unattended-Upgrade "1";
APT::Periodic::AutocleanInterval "7";
CONF
    cat > /etc/apt/apt.conf.d/52unattended-upgrades-local <<CONF
Unattended-Upgrade::Automatic-Reboot "false";
Unattended-Upgrade::Remove-Unused-Dependencies "true";
CONF
    systemctl enable --now unattended-upgrades
}

main() {
    require_inputs
    install_packages
    configure_ci_deploy
    configure_ssh
    configure_firewall
    configure_fail2ban
    configure_updates
    ufw status verbose
    echo "done. Keep this session open and test a new SSH login before closing it."
}

# Sourcing the file (the CI test does) only defines the functions.
# `return` only works in a sourced file.
if ! (return 0 2> /dev/null); then
    main "$@"
fi
