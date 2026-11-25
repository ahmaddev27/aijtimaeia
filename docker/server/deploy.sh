#!/usr/bin/env bash
# Runs on the server. Pins the image tag, pulls it and (re)starts the stack. It never runs migrations:
# that is a separate manual step (docs/DEPLOYMENT.md). Rolling back is running this with an older tag.
#
# Usage: docker/server/deploy.sh <image-tag> [image-repo]
set -euo pipefail

install_dir="${INSTALL_DIR:-/opt/aijtimaeia}"
tag="${1:-}"
repo="${2:-}"
state_file="$install_dir/.deploy.env"

if [[ ! "$tag" =~ ^[A-Za-z0-9_.-]{1,128}$ ]]; then
    echo "usage: $0 <image-tag> [image-repo]   (tag: letters, digits, _ . -)" >&2
    exit 64
fi

if [[ -z "$repo" && -f "$state_file" ]]; then
    repo="$(grep -E '^APP_IMAGE_REPO=' "$state_file" | cut -d= -f2-)"
fi
if [[ -z "$repo" ]]; then
    echo "image repository unknown: pass it as the second argument the first time" >&2
    exit 64
fi

if [[ ! -f "$install_dir/.env" ]]; then
    echo "$install_dir/.env is missing: create it from .env.example first" >&2
    exit 66
fi

# The new state goes to a temp file and replaces .deploy.env only after the stack is up, so a failed
# deploy followed by a re-run still sees the real previous tag.
new_state="$(mktemp "$install_dir/.deploy.env.XXXXXX")"
trap 'rm -f "$new_state"' EXIT
previous_tag="$(grep -E '^IMAGE_TAG=' "$state_file" 2>/dev/null | cut -d= -f2- || true)"
printf 'APP_IMAGE_REPO=%s\nIMAGE_TAG=%s\nPREVIOUS_IMAGE_TAG=%s\n' "$repo" "$tag" "$previous_tag" > "$new_state"
chmod 600 "$new_state"

compose=(docker compose --env-file "$install_dir/.env" --env-file "$new_state"-f "$install_dir/docker/compose.prod.yml")

"${compose[@]}" pull app
"${compose[@]}" up -d --remove-orphans --wait --wait-timeout 300
mv -f "$new_state" "$state_file"
INSTALL_DIR="$install_dir" "$(dirname "${BASH_SOURCE[0]}")/rotate-slow-log.sh"
"${compose[@]}" ps
echo "deployed tag $tag (previous: ${previous_tag:-none})"
