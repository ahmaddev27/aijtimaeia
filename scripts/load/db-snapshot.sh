#!/usr/bin/env bash
# Saves or restores the MySQL data directory of the load stack, so every measured run starts from the same database.
# Usage: db-snapshot.sh save|restore
# A run writes studies, activity_log and pulse rows; without a restore, whatever runs second would meet a bigger database.
# restore also empties Redis (queues, cache, rate limits) and leaves the whole stack running again.
set -euo pipefail

action="$1"
snap="$WORK/snapshot"
dc="$WORK/dc"

copy_volume() {
  local cid image
  cid="$("$dc" ps -a -q mysql)"
  image="$(docker inspect --format '{{.Config.Image}}' "$cid")"
  docker run --rm --user root --entrypoint sh --volumes-from "$cid" -v "$snap:/snapshot" "$image" -c "$1"
}

"$dc" stop -t 180
case "$action" in
  save)
    mkdir -p "$snap"
    copy_volume 'cp -a /var/lib/mysql/. /snapshot/'
    ;;
  restore)
    copy_volume 'find /var/lib/mysql -mindepth 1 -delete && cp -a /snapshot/. /var/lib/mysql/'
    ;;
  *)
    echo "usage: db-snapshot.sh save|restore" >&2
    exit 2
    ;;
esac

"$dc" up -d --wait --wait-timeout 240 mysql redis
if [ "$action" = restore ]; then
  "$dc" exec -T redis sh -c 'redis-cli FLUSHALL'
fi
"$dc" up -d --wait --wait-timeout 240
