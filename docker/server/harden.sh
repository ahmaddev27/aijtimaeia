#!/usr/bin/env bash
# Hardens a fresh Ubuntu LTS server (22.04 or 24.04). Run once as root, after copying your SSH public key
# to the admin user and checking that you can log in with it.
#
# Usage: sudo ADMIN_IPS="203.0.113.10 203.0.113.11" ADMIN_USER=deploy docker/server/harden.sh
#   ADMIN_IPS   space separated addresses allowed to reach SSH (required, never open to the world)
#   ADMIN_USER  the account that must already hold an authorized key (required)
#   SSH_PORT    default 22
#
# Docker bypasses UFW for published ports. This script cannot fix that, so the stack publishes only 80
# and 443 (docker/compose.prod.yml) and nothing else is ever added there.
set -euo pipefail

ssh_port="${SSH_PORT:-22}"
admin_user="${ADMIN_USER:-}"
admin_ips="${ADMIN_IPS:-}"

die() {
    echo "error: $*" >&2
    exit 1
}

require_inputs() {
    [[ "$(id -u)" -eq 0 ]] || die "run as root"
    [[ -n "$admin_user" ]] || die "ADMIN_USER is required"
    [[ -n "$admin_ips" ]] || die "ADMIN_IPS is required: SSH must never be open to the world"
    [[ "$ssh_port" =~ ^[0-9]+$ ]] || die "SSH_PORT must be a number"
    local ip
    for ip in $admin_ips; do
        [[ "$ip" =~ ^[0-9A-Fa-f:./]+$ ]] || die "invalid address in ADMIN_IPS: $ip"
    done
    local keys="/home/$admin_user/.ssh/authorized_keys"
    [[ -s "$keys" ]] || die "$keys is empty: add your public key before turning passwords off"
}

install_packages() {
    export DEBIAN_FRONTEND=noninteractive
    apt-get update -y
    apt-get install -y ufw fail2ban unattended-upgrades apt-listchanges
}

configure_ssh() {
    cat > /etc/ssh/sshd_config.d/99-hardening.conf <<CONF
Port ${ssh_port}
PermitRootLogin no
PasswordAuthentication no
KbdInteractiveAuthentication no
PubkeyAuthentication yes
AllowUsers ${admin_user}
MaxAuthTries 3
LoginGraceTime 20
X11Forwarding no
CONF
    sshd -t
    systemctl reload ssh || systemctl reload sshd
}

configure_firewall() {
    ufw --force reset
    ufw default deny incoming
    ufw default allow outgoing
    ufw allow 80/tcp
    ufw allow 443/tcp
    local ip
    for ip in $admin_ips; do
        ufw allow from "$ip" to any port "$ssh_port" proto tcp
    done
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
    configure_ssh
    configure_firewall
    configure_fail2ban
    configure_updates
    ufw status verbose
    echo "done. Keep this session open and test a new SSH login before closing it."
}

main "$@"
