#!/usr/bin/env bash
# Runs on the server. Applies pending migrations with the image that is currently deployed.
# Always a deliberate step: take a backup first (docs/DEPLOYMENT.md, section on backups).
#
# Usage: docker/server/migrate.sh [--pretend]
set -euo pipefail

install_dir="${INSTALL_DIR:-/opt/aijtimaeia}"
compose=(docker compose --env-file "$install_dir/.env" --env-file "$install_dir/.deploy.env" -f "$install_dir/docker/compose.prod.yml")

args=(php artisan migrate --force)
if [[ "${1:-}" == "--pretend" ]]; then
    args=(php artisan migrate --pretend)
fi

"${compose[@]}" exec -T app "${args[@]}"
