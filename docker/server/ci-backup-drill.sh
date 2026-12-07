#!/usr/bin/env bash
# CI only, sourced by ci-smoke.sh (it shares $compose, $work, $image_repo, $image_tag and fail()).
# End-to-end backup drill with throw-away material: a fresh age key pair, a local-directory rclone remote and a
# second throw-away MySQL standing in for the staging server. Nothing here touches a real server or real data.
# shellcheck shell=bash
# shellcheck disable=SC2154,SC2016

drill_remote_dir="/tmp/offsite"
drill_key_file="$work/drill-key.txt"
drill_restore_container="aijtimaeia-drill-restore"
drill_restore_password="$(openssl rand -hex 16)"

# Writes the backup settings into the server .env before the stack starts (containers read it at creation).
backup_drill_prepare() {
    docker run --rm --entrypoint age-keygen "$image_repo:$image_tag" > "$drill_key_file" 2> /dev/null
    local recipient
    recipient="$(age_recipient_of "$drill_key_file")"
    [[ "$recipient" == age1* ]] || { echo "could not generate a throw-away age key" >&2; return 1; }
    cat >> "$work/.env" <<ENV
BACKUP_RCLONE_REMOTE=offsite:${drill_remote_dir}
BACKUP_AGE_RECIPIENT=${recipient}
RCLONE_CONFIG_OFFSITE_TYPE=local
ENV
}

age_recipient_of() {
    sed -n 's/^# public key: //p' "$1"
}

# Lists unencrypted-looking files in the places the app user can write, never the fake remote itself.
unencrypted_files() {
    "${compose[@]}" exec -T scheduler sh -c \
        "find /tmp /var/tmp /dev/shm /var/www/html/storage /var/www/html/bootstrap/cache -path '${drill_remote_dir}' -prune -o \( -name '*.sql' -o -name '*.sql.*' -o -name '*.dump' \) -print 2> /dev/null" \
        | grep -v '^$' || true
}

seed_drill_rows() {
    "${compose[@]}" exec -T scheduler php artisan migrate --force > /dev/null
    "${compose[@]}" exec -T scheduler sh -c 'MYSQL_PWD="$DB_PASSWORD" mysql --ssl-verify-server-cert=0 --default-character-set=utf8mb4 -h mysql -u"$DB_USERNAME" "$DB_DATABASE"' <<'SQL'
CREATE TABLE drill_rows (id INT PRIMARY KEY, label VARCHAR(80) NOT NULL) DEFAULT CHARSET=utf8mb4;
INSERT INTO drill_rows VALUES (1, 'صف تجريبي أول'), (2, 'صف تجريبي ثان'), (3, 'صف تجريبي ثالث');
SQL
}

source_row_counts() {
    "${compose[@]}" exec -T scheduler sh -c '
        export MYSQL_PWD="$DB_PASSWORD"
        q() { mysql --ssl-verify-server-cert=0 -h mysql -u"$DB_USERNAME" --batch --skip-column-names "$@"; }
        for t in $(q -e "SELECT table_name FROM information_schema.tables WHERE table_schema = \"$DB_DATABASE\" AND table_type = \"BASE TABLE\" ORDER BY table_name"); do
            printf "%s\t%s\n" "$t" "$(q "$DB_DATABASE" -e "SELECT COUNT(*) FROM \`$t\`")"
        done'
}

run_backup_watching_disk() {
    local pid leaked=""
    "${compose[@]}" exec -T scheduler php artisan backup:run --sync &
    pid=$!
    while kill -0 "$pid" 2> /dev/null; do
        leaked+="$(unencrypted_files)"
        sleep 0.2
    done
    wait "$pid" || fail "backup:run --sync failed"
    [[ -z "$leaked" ]] || fail "an unencrypted file existed during the backup: $leaked"
}

check_backup_object() {
    local object
    object="$("${compose[@]}" exec -T scheduler sh -c "ls ${drill_remote_dir}" | tr -d '\r')"
    [[ "$object" =~ ^aijtimaeia-[0-9]{8}T[0-9]{6}Z\.sql\.gz\.age$ ]] || { fail "unexpected remote content: '$object'"; return 0; }
    "${compose[@]}" cp "scheduler:${drill_remote_dir}/${object}" "$work/object.age"
    [[ "$(head -c 21 "$work/object.age")" == "age-encryption.org/v1" ]] || fail "the object does not start with the age header"
    if gzip -t "$work/object.age" 2> /dev/null || grep -qa "CREATE TABLE" "$work/object.age"; then
        fail "the object is readable without the private key"
    fi
}

check_no_dump_left_on_disk() {
    local leftovers
    leftovers="$(unencrypted_files)"
    [[ -z "$leftovers" ]] || fail "unencrypted files remain after the backup: $leftovers"
    leftovers="$(docker diff "$("${compose[@]}" ps -q scheduler)" | grep -E '\.(sql|dump)' | grep -v "$drill_remote_dir" || true)"
    [[ -z "$leftovers" ]] || fail "the container layer holds a dump: $leftovers"
}

start_restore_target() {
    docker run -d --name "$drill_restore_container" --network aijtimaeia_backend \
        -e MYSQL_ROOT_PASSWORD="$drill_restore_password" mysql:8.4@sha256:8c233bad33d520a7aae1c1e619c3a9775f4a1ba2d463d692fada04ec7f40be00 > /dev/null
    # TCP, not the socket: the image's first-start init server listens on the socket only and then restarts.
    for _ in $(seq 1 40); do
        docker exec "$drill_restore_container" mysqladmin ping -h127.0.0.1 --protocol=tcp -uroot -p"$drill_restore_password" --silent 2> /dev/null && return 0
        sleep 3
    done
    fail "the throw-away restore database did not start"
    return 1
}

restore_into_fresh_database() {
    "${compose[@]}" cp "$repo_root/scripts/restore-backup.sh" scheduler:/tmp/restore-backup.sh
    "${compose[@]}" cp "$drill_key_file" scheduler:/tmp/drill-key.txt
    "${compose[@]}" exec -T -e MYSQL_PWD="$drill_restore_password" scheduler bash /tmp/restore-backup.sh \
        --latest "offsite:${drill_remote_dir}" --identity /tmp/drill-key.txt --database restored \
        --host "$drill_restore_container" --user root --mysql-arg --ssl-verify-server-cert=0
}

# Pulse telemetry is dumped without rows on purpose (see DatabaseBackupService), so its counts are not compared.
check_backup_roundtrip() {
    local expected restored
    "${compose[@]}" exec -T scheduler mkdir -p "$drill_remote_dir"
    seed_drill_rows
    expected="$(source_row_counts | tr -d '\r' | grep -v '^pulse_' || true)"
    run_backup_watching_disk
    check_backup_object
    check_no_dump_left_on_disk
    start_restore_target || return 0
    restored="$(restore_into_fresh_database | tr -d '\r' | sed '1,/^table\trows$/d' | grep -v '^pulse_' || true)"
    [[ -n "$expected" && "$restored" == "$expected" ]] || fail "restored row counts differ from the source"
    if "${compose[@]}" exec -T -e MYSQL_PWD="$drill_restore_password" scheduler bash /tmp/restore-backup.sh \
        --latest "offsite:${drill_remote_dir}" --identity /tmp/drill-key.txt --database restored \
        --host "$drill_restore_container" --user root --mysql-arg --ssl-verify-server-cert=0 > /dev/null 2>&1; then
        fail "the restore script overwrote a database that already has tables"
    fi
}
