#!/usr/bin/env bash
# One measured run: the database is put back to the seeded state, the stack runs the chosen code, it is warmed up, then measured.
# Usage: measure.sh base|cand <label>
# Writes the files of run-k6.sh under <label> and the application log of the run to $WORK/out/app-<label>.log.
# Env: WORK, GITHUB_WORKSPACE (base/ holds main's checkout when comparing).
set -euo pipefail

tag="$1"
label="$2"
here="$(dirname "${BASH_SOURCE[0]}")"
dc="$WORK/dc"

source_dir="$GITHUB_WORKSPACE/docker"
[ "$tag" != base ] || source_dir="$GITHUB_WORKSPACE/base/docker"
sed -i "s/^IMAGE_TAG=.*/IMAGE_TAG=$tag/" "$WORK/.env"
rm -rf "$WORK/docker" && cp -r "$source_dir" "$WORK/docker"

bash "$here/db-snapshot.sh" restore
# The code of main never ran against this commit's schema: it always meets the seeded one, this commit migrates it here.
"$dc" exec -T app php artisan migrate --force

# Warm-up (opcache, buffer pool, lookup caches), then the cache store is flushed: the measured run starts without the search-ID
# cache or the rate-limit counters of the warm-up. Sessions live in their own Redis database and survive; every virtual user
# signs in again anyway.
bash "$here/run-k6.sh" "warmup-$label" 45s
"$dc" exec -T app php artisan cache:clear
bash "$here/run-k6.sh" "$label"
"$dc" logs --no-color app > "$WORK/out/app-$label.log" 2>&1 || true
