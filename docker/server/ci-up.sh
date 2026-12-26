#!/usr/bin/env bash
# CI only: starts a compose stack and waits until it is healthy.
# A GitHub machine sometimes still has something on port 443 when Caddy starts ("address already in use"). That says
# nothing about the stack, so the holder is named in the log and the start is tried again.
# Usage: ci-up.sh <the compose command with its options>
set -euo pipefail

readonly attempts=3
readonly pause_seconds=10
output="$(mktemp)"
trap 'rm -f "$output"' EXIT

for ((attempt = 1; attempt <= attempts; attempt++)); do
    if "$@" up -d --wait --wait-timeout 240 2>&1 | tee "$output"; then
        exit 0
    fi

    grep -q 'address already in use' "$output" || exit 1
    echo "A published port is taken (attempt $attempt of $attempts). Who holds it:" >&2
    sudo ss -Hltnp '( sport = :80 or sport = :443 )' >&2 || true
    sleep "$pause_seconds"
done

exit 1
