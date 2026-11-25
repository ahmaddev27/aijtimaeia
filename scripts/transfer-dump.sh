#!/usr/bin/env bash
# Local side of the one-off data transfer (docs/DEPLOYMENT.md, section 9).
# Streams mysqldump through gzip and age into ONE encrypted file, then prints the row count of every table so the
# server side can be compared after the restore. Nothing unencrypted is ever written to disk: the three programs are
# joined by a pipe and only the age output reaches the file.
#
# The recipient is the SAME age public key the daily backups use (BACKUP_AGE_RECIPIENT), so the private key that
# restores backups also restores this file. The MySQL password is read from MYSQL_PWD, never from an argument.
#
# Usage:
#   scripts/transfer-dump.sh --database <name> --recipient <age1...> --output <file.sql.gz.age> \
#       [--host H] [--port P] [--user U]
#
# The recipient may also come from the environment variable BACKUP_AGE_RECIPIENT.
# An existing output file is never overwritten. Row counts go to stdout, progress messages to stderr.
set -euo pipefail

database=""
recipient="${BACKUP_AGE_RECIPIENT:-}"
output=""
host="127.0.0.1"
port="3306"
user="root"

die() {
    echo "transfer-dump: $*" >&2
    exit 1
}

parse_args() {
    while [[ $# -gt 0 ]]; do
        case "$1" in
            --database) database="${2:?--database needs a value}"; shift 2 ;;
            --recipient) recipient="${2:?--recipient needs a value}"; shift 2 ;;
            --output) output="${2:?--output needs a value}"; shift 2 ;;
            --host) host="${2:?--host needs a value}"; shift 2 ;;
            --port) port="${2:?--port needs a value}"; shift 2 ;;
            --user) user="${2:?--user needs a value}"; shift 2 ;;
            *) die "unknown argument: $1" ;;
        esac
    done
}

validate() {
    [[ "$database" =~ ^[A-Za-z0-9_]+$ ]] || die "--database must be letters, digits and underscores only"
    [[ "$recipient" =~ ^age1[a-z0-9]+$ ]] || die "give the age PUBLIC key (age1...) with --recipient or BACKUP_AGE_RECIPIENT"
    [[ "$port" =~ ^[0-9]+$ ]] || die "--port must be a number"
    [[ -n "$output" ]] || die "give --output"
    [[ "$output" == *.sql.gz.age ]] || die "--output must end in .sql.gz.age"
    [[ ! -e "$output" ]] || die "$output already exists; refusing to overwrite it"
    [[ -d "$(dirname "$output")" ]] || die "the folder of --output does not exist"
    local tool
    for tool in mysqldump mysql gzip age; do
        command -v "$tool" > /dev/null || die "$tool is not installed"
    done
}

sql() {
    mysql --host="$host" --port="$port" --user="$user" --batch --skip-column-names "$@"
}

dump_encrypted() {
    echo "Dumping $database into an encrypted file" >&2
    # Same options as the daily backup, so a restore behaves the same way.
    if ! mysqldump --host="$host" --port="$port" --user="$user" \
        --single-transaction --quick --routines --triggers --no-tablespaces "$database" \
        | gzip | age -r "$recipient" > "$output"; then
        rm -f -- "$output"
        die "the dump failed; the partial file was removed"
    fi
    echo "Wrote $(basename "$output") ($(wc -c < "$output") bytes)" >&2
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
    umask 077
    dump_encrypted
    print_row_counts
}

main "$@"
