#!/usr/bin/env bash
# Hardens a fresh Ubuntu LTS server (22.04 or 24.04). Run as root, after copying your SSH public key
# to the admin user and checking that you can log in with it. Safe to run again (idempotent).
#
# Usage: sudo ADMIN_IPS="203.0.113.10 203.0.113.11" ADMIN_USER=deploy docker/server/harden.sh
#   ADMIN_IPS   space separated addresses allowed to reach SSH (required). "0.0.0.0/0 ::/0" means any address:
#               login stays key only (no password, no root), and fail2ban stays on.
#   ADMIN_USER  the account that must already hold an authorized key (required)
#   SSH_PORT    default 22
#   INSTALL_DIR default /opt/aijtimaeia (only used for the auto-deploy below)
#
# Optional: auto-deploy. A systemd timer runs aijtimaeia-autodeploy as the admin user every minute; it pulls
# the newest main build (docker/server/autodeploy.sh). Nothing connects to the server to deploy. Both
# variables must be set together:
#   AUTODEPLOY_IMAGE_REPO   ghcr.io/<owner>/<repo>, lower case: the only image it deploys
#   AUTODEPLOY_SOURCE_REPO  <owner>/<repo>: where main is read and the docker/ files of a commit come from
# Every run also retires the old GitHub-Actions SSH account (ci-deploy) if an earlier run created it.
#
# Also: merges /etc/docker/daemon.json (restarts docker only when it changed; SKIP_DOCKER_RESTART=1 leaves the
# restart to you), keeps journald logs on disk, and installs the nightly MySQL slow-log rotation timer.
#
# Docker bypasses UFW for published ports. This script cannot fix that, so the stack publishes only 80
# and 443 (docker/compose.prod.yml) and nothing else is ever added there.
set -euo pipefail

ssh_port="${SSH_PORT:-22}"
admin_user="${ADMIN_USER:-}"
admin_ips="${ADMIN_IPS:-}"
image_repo="${AUTODEPLOY_IMAGE_REPO:-}"
source_repo="${AUTODEPLOY_SOURCE_REPO:-}"
install_dir="${INSTALL_DIR:-/opt/aijtimaeia}"
script_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# Empty on a real server. The CI test points it at a scratch tree to check the retire step without root.
fs_root="${HARDEN_FS_ROOT:-}"
autodeploy_files=(autodeploy.sh deploy-commit.sh autodeploy-common.sh)

die() {
    echo "error: $*" >&2
    exit 1
}

autodeploy_enabled() {
    [[ -n "$image_repo$source_repo" ]]
}

# Pure input checks (no root, no files), so scripts/test-autodeploy.sh can run them.
validate_autodeploy_inputs() {
    autodeploy_enabled || return 0
    [[ -n "$image_repo" && -n "$source_repo" ]] \
        || die "AUTODEPLOY_IMAGE_REPO and AUTODEPLOY_SOURCE_REPO must be set together"
    [[ "$image_repo" =~ ^ghcr\.io/[a-z0-9._-]+/[a-z0-9._/-]+$ ]] \
        || die "AUTODEPLOY_IMAGE_REPO must look like ghcr.io/owner/repo, lower case"
    [[ "$source_repo" =~ ^[A-Za-z0-9._-]+/[A-Za-z0-9._-]+$ ]] || die "AUTODEPLOY_SOURCE_REPO must look like owner/repo"
}

# True when ADMIN_IPS lists "any address" (0.0.0.0/0 or ::/0).
ssh_open_to_world() {
    local ip
    for ip in $admin_ips; do
        [[ "$ip" == "0.0.0.0/0" || "$ip" == "::/0" ]] && return 0
    done
    return 1
}

validate_admin_ips() {
    [[ -n "$admin_ips" ]] \
        || die "ADMIN_IPS is required: list the admin addresses, or \"0.0.0.0/0 ::/0\" to accept key-only logins from any address"
    local ip
    for ip in $admin_ips; do
        [[ "$ip" =~ ^[0-9A-Fa-f:./]+$ ]] || die "invalid address in ADMIN_IPS: $ip"
    done
}

# The timer runs as the admin user, so it needs the install dir and the Docker socket.
check_autodeploy_host() {
    autodeploy_enabled || return 0
    [[ -d "$install_dir" ]] || die "INSTALL_DIR $install_dir does not exist: create it first (docs/DEPLOYMENT.md 1.2)"
    [[ " $(id -nG "$admin_user" 2> /dev/null || true) " == *" docker "* ]] \
        || die "$admin_user is not in the docker group: install Docker and add the user first"
}

require_inputs() {
    [[ "$(id -u)" -eq 0 ]] || die "run as root"
    [[ -n "$admin_user" ]] || die "ADMIN_USER is required"
    [[ "$ssh_port" =~ ^[0-9]+$ ]] || die "SSH_PORT must be a number"
    validate_admin_ips
    validate_autodeploy_inputs
    check_autodeploy_host
    local keys="/home/$admin_user/.ssh/authorized_keys"
    [[ -s "$keys" ]] || die "$keys is empty: add your public key before turning passwords off"
    if autodeploy_enabled; then
        local file
        for file in "${autodeploy_files[@]}"; do
            [[ -f "$script_dir/$file" ]] || die "$script_dir/$file is missing"
        done
    fi
}

install_packages() {
    export DEBIAN_FRONTEND=noninteractive
    apt-get update -y
    apt-get install -y ufw fail2ban unattended-upgrades apt-listchanges jq git curl ca-certificates
}

# sshd matches user@address patterns, but "from anywhere" is simply the plain user name.
allow_users_line() {
    local line="" ip
    if ssh_open_to_world; then
        printf '%s' "$admin_user"
        return 0
    fi
    for ip in $admin_ips; do
        line+="${admin_user}@${ip} "
    done
    printf '%s' "${line% }"
}

# sshd keeps the FIRST value it reads for a keyword and reads drop-ins in lexical order. Ubuntu cloud images
# ship 50-cloud-init.conf with "PasswordAuthentication yes", so a 99- file would lose. 00- wins.
write_hardening_conf() {
    rm -f "$fs_root/etc/ssh/sshd_config.d/99-hardening.conf"
    cat > "$fs_root/etc/ssh/sshd_config.d/00-hardening.conf" <<CONF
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
AllowTcpForwarding no
AllowAgentForwarding no
ClientAliveInterval 300
ClientAliveCountMax 2
MACs hmac-sha2-512-etm@openssh.com,hmac-sha2-256-etm@openssh.com
CONF
}

# Reads what sshd really uses, not what we wrote: another file may win.
verify_ssh() {
    local effective want
    effective="$(sshd -T)"
    for want in "passwordauthentication no" "permitrootlogin no" "kbdinteractiveauthentication no"; do
        grep -qix "$want" <<< "$effective" || die "sshd does not report '$want': another file overrides the hardening"
    done
    effective="$(sshd -T -C "user=${admin_user},host=admin,addr=192.0.2.1")"
    # sshd -T reports "forcecommand none" for a user without one, so only another value is a leak.
    if grep -qi '^forcecommand ' <<< "$effective" && ! grep -qix 'forcecommand none' <<< "$effective"; then
        die "a forced command applies to ${admin_user}: a leftover sshd drop-in?"
    fi
}

restore_ssh_files() {
    local dir="$1" backup="$2" file
    for file in 00-hardening.conf 99-hardening.conf; do
        if [[ -f "$backup/$file" ]]; then
            cp -p -- "$backup/$file" "$dir/$file"
        else
            rm -f -- "$dir/$file"
        fi
    done
}

# A broken sshd config on disk would lock the owner out at the next restart or reboot, so the old files come
# back unless sshd accepts the new ones (sshd -t) and really reports the hardening (sshd -T), before any reload.
apply_ssh_config() {
    local dir="$fs_root/etc/ssh/sshd_config.d" backup file
    backup="$(mktemp -d)"
    for file in 00-hardening.conf 99-hardening.conf; do
        [[ ! -f "$dir/$file" ]] || cp -p -- "$dir/$file" "$backup/$file"
    done
    write_hardening_conf
    if ! sshd -t || ! (verify_ssh); then
        restore_ssh_files "$dir" "$backup"
        rm -rf -- "$backup"
        die "the new sshd configuration was refused; the previous files are back in place and sshd was not reloaded"
    fi
    rm -rf -- "$backup"
}

configure_ssh() {
    apply_ssh_config
    systemctl reload ssh || systemctl reload sshd
    verify_ssh
}

# The CI account name a previous run recorded in /etc/ci-deploy.conf (empty when there was none).
previous_ci_user() {
    local name
    name="$(grep -E '^CI_USER=' "$fs_root/etc/ci-deploy.conf" 2> /dev/null | tail -n 1 | cut -d= -f2- || true)"
    [[ "$name" =~ ^[a-z][a-z0-9-]{1,30}$ ]] && printf '%s' "$name"
    return 0
}

# Takes the old CI account out of service: no key, no login, no shell. The account itself stays (its name is
# kept in the logs).
retire_ci_account() {
    local name="$1"
    if [[ "$name" == "$admin_user" || "$name" == "root" ]]; then
        echo "warning: not retiring '${name}': it is the admin account or root" >&2
        return 0
    fi
    rm -f "$fs_root/etc/ssh/authorized_keys.d/${name}"
    if id -u "$name" > /dev/null 2>&1; then
        usermod --lock --expiredate 1 --shell /usr/sbin/nologin "$name"
    fi
}

# No CI_USER was recorded (the conf is missing or from an older run): remove only the key files that carry
# our forced command. Other key files are not touched.
remove_unrecorded_ci_keys() {
    local file
    for file in "$fs_root"/etc/ssh/authorized_keys.d/*; do
        [[ -f "$file" ]] || continue
        grep -qF 'command="/usr/local/sbin/ci-deploy"' "$file" && rm -f "$file"
    done
    return 0
}

# Deploys no longer arrive over SSH, so everything the old way left must go, on every run.
retire_old_ci() {
    local previous
    previous="$(previous_ci_user)"
    if [[ -n "$previous" ]]; then
        retire_ci_account "$previous"
    else
        remove_unrecorded_ci_keys
    fi
    rm -f "$fs_root/etc/ssh/sshd_config.d/99-ci-deploy.conf" "$fs_root/etc/sudoers.d/ci-deploy" \
        "$fs_root/usr/local/sbin/ci-deploy" "$fs_root/usr/local/sbin/ci-deploy-run" "$fs_root/etc/ci-deploy.conf" \
        "$fs_root/var/lock/ci-deploy.lock" "$install_dir/.ci-deploy.log"
}

write_autodeploy_conf() {
    cat > /etc/aijtimaeia-autodeploy.conf <<CONF
INSTALL_DIR=${install_dir}
IMAGE_REPO=${image_repo}
SOURCE_REPO=${source_repo}
CONF
    # Root-owned: the scripts trust it for the image, the source and the path. It holds no secret.
    chown root:root /etc/aijtimaeia-autodeploy.conf
    chmod 644 /etc/aijtimaeia-autodeploy.conf
}

# Hardening that still lets the service use the Docker socket and write the install dir.
write_autodeploy_units() {
    cat > /etc/systemd/system/aijtimaeia-autodeploy.service <<CONF
[Unit]
Description=Deploy the newest main build of aijtimaeia
After=network-online.target docker.service
Wants=network-online.target

[Service]
Type=oneshot
User=${admin_user}
ExecStart=/usr/local/sbin/aijtimaeia-autodeploy
TimeoutStartSec=30min
UMask=0077
NoNewPrivileges=yes
PrivateTmp=yes
ProtectSystem=strict
ReadWritePaths=${install_dir}
ProtectHome=yes
ProtectKernelTunables=yes
ProtectKernelModules=yes
ProtectControlGroups=yes
RestrictSUIDSGID=yes
LockPersonality=yes
CONF
    cat > /etc/systemd/system/aijtimaeia-autodeploy.timer <<CONF
[Unit]
Description=Look for a new main build of aijtimaeia every minute

[Timer]
OnBootSec=2min
OnUnitActiveSec=1min
AccuracySec=10s

[Install]
WantedBy=timers.target
CONF
}

install_autodeploy() {
    autodeploy_enabled || return 0
    install -d -m 755 -o root -g root /usr/local/lib/aijtimaeia
    install -m 755 -o root -g root "$script_dir/autodeploy.sh" /usr/local/sbin/aijtimaeia-autodeploy
    install -m 755 -o root -g root "$script_dir/deploy-commit.sh" /usr/local/sbin/aijtimaeia-deploy-commit
    install -m 644 -o root -g root "$script_dir/autodeploy-common.sh" /usr/local/lib/aijtimaeia/autodeploy-common.sh
    write_autodeploy_conf
    write_autodeploy_units
    systemctl daemon-reload
    systemctl enable --now aijtimaeia-autodeploy.timer
}

# Writes $3 to $1 (mode $2) only when it differs. Returns 0 when the file changed, 1 when it was already right.
write_if_changed() {
    local file="$1" mode="$2" content="$3" tmp
    if [[ -f "$file" && "$(cat "$file")" == "$content" ]]; then
        return 1
    fi
    install -d -m 755 "$(dirname "$file")"
    tmp="$(mktemp "$file.XXXXXX")"
    printf '%s\n' "$content" > "$tmp"
    chmod "$mode" "$tmp"
    mv -f "$tmp" "$file"
}

# Keys are merged into whatever daemon.json already holds; nothing the owner set is removed. A json-file
# log driver gets rotation; another driver already set by the owner is left alone, because json-file
# options would stop dockerd from starting with it.
merged_daemon_json() {
    local current="$1"
    jq -S '
        . + {"live-restore": true, "no-new-privileges": true}
        | if ((."log-driver" // "json-file") == "json-file")
          then ."log-driver" = "json-file" | ."log-opts" = ((."log-opts" // {}) + {"max-size": "10m", "max-file": "5"})
          else . end' <<< "$current"
}

# Returns 0 when daemon.json changed (docker must restart to read it), 1 when it was already right.
configure_docker_daemon() {
    local file="$fs_root/etc/docker/daemon.json" current="{}" merged
    [[ ! -s "$file" ]] || current="$(cat "$file")"
    jq -e 'type == "object"' <<< "$current" > /dev/null \
        || die "$file is not a valid JSON object: fix it by hand, nothing was changed"
    merged="$(merged_daemon_json "$current")"
    [[ -n "$merged" ]] || die "could not merge $file: nothing was changed"
    write_if_changed "$file" 644 "$merged"
}

# Docker reads daemon.json only at start. Restarting recreates nothing but briefly stops the containers
# (restart: unless-stopped brings them back), so it is left to a quiet window when SKIP_DOCKER_RESTART=1.
apply_docker_daemon() {
    configure_docker_daemon || return 0
    if [[ "${SKIP_DOCKER_RESTART:-0}" == "1" ]]; then
        echo "warning: /etc/docker/daemon.json changed; docker was NOT restarted. Run 'systemctl restart docker' in a quiet window." >&2
        return 0
    fi
    echo "warning: /etc/docker/daemon.json changed: restarting docker now, the containers stop for a short moment." >&2
    systemctl restart docker
}

# Container logs go to journald (compose.prod.yml), so they outlive a recreated container. Keep them on
# disk across reboots, capped in size and age.
configure_journald() {
    local conf
    conf="[Journal]
Storage=persistent
SystemMaxUse=1G
MaxRetentionSec=1month"
    if write_if_changed "$fs_root/etc/systemd/journald.conf.d/aijtimaeia.conf" 644 "$conf"; then
        systemctl restart systemd-journald
    fi
}

# The slow log holds SQL text, so it is rotated every night (private, 7 generations). It runs as the admin
# user, who owns the install directory and is in the docker group.
install_slow_log_timer() {
    install -m 755 -o root -g root "$script_dir/rotate-slow-log.sh" /usr/local/sbin/aijtimaeia-rotate-slow-log
    cat > /etc/systemd/system/aijtimaeia-rotate-slow-log.service <<CONF
[Unit]
Description=Rotate the MySQL slow log of aijtimaeia
After=docker.service

[Service]
Type=oneshot
User=${admin_user}
Environment=INSTALL_DIR=${install_dir}
ExecStart=/usr/local/sbin/aijtimaeia-rotate-slow-log
TimeoutStartSec=5min
UMask=0077
NoNewPrivileges=yes
PrivateTmp=yes
ProtectSystem=strict
ProtectHome=yes
ProtectKernelTunables=yes
ProtectKernelModules=yes
ProtectControlGroups=yes
RestrictSUIDSGID=yes
LockPersonality=yes
CONF
    cat > /etc/systemd/system/aijtimaeia-rotate-slow-log.timer <<CONF
[Unit]
Description=Rotate the MySQL slow log of aijtimaeia every night

[Timer]
OnCalendar=*-*-* 03:00:00
RandomizedDelaySec=10min
Persistent=true

[Install]
WantedBy=timers.target
CONF
    systemctl daemon-reload
    systemctl enable --now aijtimaeia-rotate-slow-log.timer
}

configure_firewall() {
    ufw --force reset
    ufw default deny incoming
    ufw default allow outgoing
    ufw allow 80/tcp
    ufw allow 443/tcp
    if ssh_open_to_world; then
        # One rule for both address families; "from 0.0.0.0/0" would leave IPv6 closed.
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
    retire_old_ci
    install_autodeploy
    configure_ssh
    configure_firewall
    configure_fail2ban
    configure_updates
    configure_journald
    install_slow_log_timer
    apply_docker_daemon
    ufw status verbose
    if ssh_open_to_world; then
        echo "note: SSH accepts key-only logins from any address (ADMIN_IPS); fail2ban is on."
    fi
    echo "done. Keep this session open and test a new SSH login before closing it."
}

# Sourcing the file (the CI test does) only defines the functions.
# `return` only works in a sourced file.
if ! (return 0 2> /dev/null); then
    main "$@"
fi
