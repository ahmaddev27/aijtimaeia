#!/usr/bin/env bash
# CI test of the transfer scripts against a throw-away MySQL with fake rows (never real data):
# dump + encrypt with transfer-dump.sh using a throw-away age key, restore with restore-backup.sh into a fresh
# database, compare the row counts, and check the leftover scanner. Needs mysql, mysqldump, gzip, age, rclone,
# and MYSQL_PWD for the throw-away server. Run by the "Transfer scripts" job in .github/workflows/ci.yml.
set -euo pipefail

scripts="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
host="${TEST_DB_HOST:-127.0.0.1}"
port="${TEST_DB_PORT:-3306}"
user="${TEST_DB_USER:-root}"
source_db="transfer_src_test"
restore_db="transfer_restored_test"
work="$(mktemp -d)"
trap 'rm -rf -- "$work"' EXIT

fail() {
    echo "FAIL: $*" >&2
    exit 1
}

sql() {
    mysql --host="$host" --port="$port" --user="$user" --batch --skip-column-names "$@"
}

seed_fake_rows() {
    sql -e "DROP DATABASE IF EXISTS $source_db; DROP DATABASE IF EXISTS $restore_db; CREATE DATABASE $source_db CHARACTER SET utf8mb4"
    sql "$source_db" -e "CREATE TABLE people (id INT PRIMARY KEY AUTO_INCREMENT, label VARCHAR(100) NOT NULL);
        CREATE TABLE notes (id INT PRIMARY KEY AUTO_INCREMENT, body TEXT NOT NULL);
        CREATE TABLE empty_table (id INT PRIMARY KEY);"
    local i
    for i in $(seq 1 25); do
        sql "$source_db" -e "INSERT INTO people (label) VALUES ('اسم تجريبي $i')"
    done
    sql "$source_db" -e "INSERT INTO notes (body) VALUES ('ملاحظة تجريبية أولى'), ('ملاحظة تجريبية ثانية')"
}

counts_only() {
    grep -P '^[a-z0-9_]+\t[0-9]+$' | sort
}

main() {
    seed_fake_rows
    age-keygen -o "$work/key.txt" 2> /dev/null
    local recipient dump="$work/transfer.sql.gz.age"
    recipient="$(age-keygen -y "$work/key.txt")"

    "$scripts/transfer-dump.sh" --database "$source_db" --recipient "$recipient" --output "$dump" \
        --host "$host" --port "$port" --user "$user" > "$work/source-counts.txt"

    head -c 40 "$dump" | grep -q "age-encryption.org" || fail "the dump is not an age file"
    "$scripts/transfer-dump.sh" --database "$source_db" --recipient "$recipient" --output "$dump" \
        --host "$host" --port "$port" --user "$user" > /dev/null 2>&1 && fail "an existing output file was overwritten"

    "$scripts/restore-backup.sh" --object "$dump" --identity "$work/key.txt" --database "$restore_db" \
        --host "$host" --port "$port" --user "$user" > "$work/restored-counts.txt"

    diff <(counts_only < "$work/source-counts.txt") <(counts_only < "$work/restored-counts.txt") \
        || fail "row counts differ after the restore"
    grep -q "^people"$'\t'"25$" "$work/source-counts.txt" || fail "the fake rows were not counted"

    "$scripts/server-leftover-check.sh" "$work" > /dev/null || fail "the scanner flagged the encrypted dump"
    rm -f -- "$dump"
    echo '-- MySQL dump (fake)' | gzip > "$work/renamed.gz"
    "$scripts/server-leftover-check.sh" "$work" > /dev/null 2>&1 && fail "the scanner missed a gzip-wrapped dump"
    rm -f -- "$work/renamed.gz"
    "$scripts/server-leftover-check.sh" "$work" > /dev/null || fail "the scanner flagged a clean folder"
    touch "$work/leftover.xlsx"
    "$scripts/server-leftover-check.sh" "$work" > /dev/null 2>&1 && fail "the scanner missed an xlsx file"

    sql -e "DROP DATABASE $source_db; DROP DATABASE $restore_db"
    echo "transfer scripts: OK"
}

main "$@"
