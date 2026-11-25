#!/usr/bin/env bash
# Rotates the MySQL slow log and keeps it private. The log holds SQL text, which can include searched
# names or IDs, so every file stays mode 600 owned by mysql and only 7 generations are kept.
# Copy-and-truncate: the app user has no RELOAD privilege, so FLUSH SLOW LOGS is not available.
# Run daily from cron on the server (docs/DEPLOYMENT.md) and after every deploy.
set -euo pipefail

install_dir="${INSTALL_DIR:-/opt/aijtimaeia}"
compose=(docker compose --env-file "$install_dir/.env" --env-file "$install_dir/.deploy.env" -f "$install_dir/docker/compose.prod.yml")

# shellcheck disable=SC2016  # the script runs inside the container, so the container expands it
"${compose[@]}" exec -T mysql sh -c '
    set -e
    umask 077
    cd /var/lib/mysql
    touch slow.log
    for n in 6 5 4 3 2 1; do
        if [ -f "slow.log.$n" ]; then mv -f "slow.log.$n" "slow.log.$((n + 1))"; fi
    done
    cp slow.log slow.log.1
    : > slow.log
    chmod 600 slow.log slow.log.*
'
echo "slow log rotated"
