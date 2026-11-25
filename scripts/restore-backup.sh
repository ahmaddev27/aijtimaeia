#!/usr/bin/env bash
# Restores an encrypted backup into a MySQL database and prints the row count of every table.
# Run it on a machine that holds the PRIVATE age key (the admin's, or a staging server), never on the production
# server: the private key must not live there. Needs rclone, age, gunzip and the mysql client.
#
# The remote comes from the same RCLONE_CONFIG_<NAME>_* variables the server uses (docs/DEPLOYMENT.md, section 7).
# The MySQL password is read from MYSQL_PWD, never from an argument.
#
# Usage:
#   scripts/restore-backup.sh (--object <remote:path/name> | --latest <remote:path>) --identity <key file> \
#       --database <name> [--host H] [--port P] [--user U] [--mysql-arg <client option>]... [--force]
#
# A target database that already has tables is refused unless --force is given.
set -euo pipefail

object=""
latest=""
identity=""
database=""
host="127.0.0.1"
port="3306"
user="root"
force=false
mysql_args=()

die() {
    echo "restore-backup: $*" >&2
    exit 1
}

parse_args() {
    while [[ $# -gt 0 ]]; do
        case "$1" in
            --object) object="${2:?--object needs a value}"; shift 2 ;;
            --latest) latest="${2:?--latest needs a value}"; shift 2 ;;
            --identity) identity="${2:?--identity needs a value}"; shift 2 ;;
            --database) database="${2:?--database needs a value}"; shift 2 ;;
            --host) host="${2:?--host needs a value}"; shift 2 ;;
            --port) port="${2:?--port needs a value}"; shift 2 ;;
            --user) user="${2:?--user needs a value}"; shift 2 ;;
            --mysql-arg) mysql_args+=("${2:?--mysql-arg needs a value}"); shift 2 ;;
            --force) force=true; shift ;;
            *) die "unknown argument: $1" ;;
        esac
    done
}

validate() {
    [[ -n "$object" || -n "$latest" ]] || die "give --object or --latest"
    [[ -z "$object" || -z "$latest" ]] || die "give only one of --object and --latest"
    [[ -f "$identity" ]] || die "--identity must be the private key file"
    [[ "$database" =~ ^[A-Za-z0-9_]+$ ]] || die "--database must be letters, digits and underscores only"
    [[ "$port" =~ ^[0-9]+$ ]] || die "--port must be a number"
    local tool
    for tool in rclone age gunzip mysql; do
        command -v "$tool" > /dev/null || die "$tool is not installed"
    done
}

sql() {
    mysql --host="$host" --port="$port" --user="$user" --batch --skip-column-names "${mysql_args[@]}" "$@"
}

pick_latest() {
    local name
    name="$(rclone lsf --files-only "${latest%/}" | grep -E '^[a-z0-9]+-[0-9]{8}T[0-9]{6}Z\.sql\.gz\.age$' | sort | tail -n 1)"
    [[ -n "$name" ]] || die "no backup object found in the remote"
    object="${latest%/}/$name"
}

refuse_non_empty() {
    local tables
    sql -e "CREATE DATABASE IF NOT EXISTS \`$database\` CHARACTER SET utf8mb4"
    tables="$(sql -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$database'")"
    if [[ "$tables" != "0" && "$force" != "true" ]]; then
        die "database $database already has $tables tables; use a fresh database or pass --force"
    fi
}

restore() {
    echo "Restoring $(basename "$object") into $database"
    rclone cat "$object" | age --decrypt -i "$identity" | gunzip | sql "$database"
}

print_row_counts() {
    local table
    printf '%s\t%s\n' "table" "rows"
    while IFS= read -r table; do
        printf '%s\t%s\n' "$table" "$(sql "$database" -e "SELECT COUNT(*) FROM \`$table\`")"
    done < <(sql -e "SELECT table_name FROM information_schema.tables WHERE table_schema = '$database' AND table_type = 'BASE TABLE' ORDER BY table_name")
}

main() {
    parse_args "$@"
    validate
    [[ -z "$latest" ]] || pick_latest
    refuse_non_empty
    restore
    print_row_counts
}

main "$@"
