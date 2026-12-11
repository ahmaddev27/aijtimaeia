#!/usr/bin/env bash
# Runs on the server. Pins the image tag, pulls it and (re)starts the stack. It never runs migrations:
# that is a separate manual step (docs/DEPLOYMENT.md). Rolling back is running this with an older tag.
# CI runs it against a stub `docker` (scripts/test-deploy-script.sh).
#
# Usage: docker/server/deploy.sh <image-tag> [image-repo]
set -euo pipefail

install_dir="${INSTALL_DIR:-/opt/aijtimaeia}"
tag="${1:-}"
repo="${2:-}"
state_file="$install_dir/.deploy.env"
public_volume_prefix="aijtimaeia_public_"

# Reads KEY from the server .env without printing it: last assignment wins, quotes and spaces are trimmed.
env_value() {
    local key="$1" line
    line="$(grep -E "^${key}=" "$install_dir/.env" | tail -n 1 || true)"
    line="${line#*=}"
    line="${line%$'\r'}"
    line="${line#"${line%%[![:space:]]*}"}"
    line="${line%"${line##*[![:space:]]}"}"
    line="${line#[\"\']}"
    line="${line%[\"\']}"
    printf '%s' "$line"
}

# A blank or "null" secret means the stack would start with no password or a guessable one.
require_secrets() {
    local key value lowered missing=0 intake_key
    for key in APP_KEY DB_PASSWORD REDIS_PASSWORD INTAKE_TICKET_KEY; do
        value="$(env_value "$key")"
        lowered="${value,,}"
        if [[ -z "$value" || "$lowered" == "null" ]]; then
            echo "$key in $install_dir/.env is empty or null: set a real random value before deploying" >&2
            missing=1
        fi
    done
    value="$(env_value APP_BUSINESS_TIMEZONE)"
    if [[ -z "$value" ]]; then
        echo "APP_BUSINESS_TIMEZONE in $install_dir/.env is empty: set the organization's IANA time zone before deploying" >&2
        missing=1
    fi
    [[ "$missing" -eq 0 ]] || exit 78
    intake_key="$(env_value INTAKE_TICKET_KEY)"
    # A short key would make the six-digit ticket numbers guessable offline from their stored HMACs.
    if (( ${#intake_key} < 32 )); then
        echo "INTAKE_TICKET_KEY in $install_dir/.env must be at least 32 characters (use openssl rand -hex 32)" >&2
        exit 78
    fi
    # The redis config file is written with this value inside double quotes.
    if [[ "$(env_value REDIS_PASSWORD)" =~ [\"\\[:space:]] ]]; then
        echo "REDIS_PASSWORD in $install_dir/.env must not contain quotes, backslashes or spaces (use openssl rand -hex 24)" >&2
        exit 78
    fi
}

# Every deploy creates a public volume named after its tag. Only the running tag and the one to roll
# back to are kept; a volume still in use is left alone by docker and only reported.
prune_public_volumes() {
    local keep_current="${public_volume_prefix}${tag}" keep_previous="" name
    [[ -n "$previous_tag" ]] && keep_previous="${public_volume_prefix}${previous_tag}"
    while IFS= read -r name; do
        [[ "$name" == "$public_volume_prefix"* ]] || continue
        [[ "$name" == "$keep_current" || "$name" == "$keep_previous" ]] && continue
        docker volume rm "$name" > /dev/null || echo "could not remove old volume $name (still in use?)" >&2
    done < <(docker volume ls --quiet --filter "name=${public_volume_prefix}")
}

# Old app images pile up, one per release. Only the running tag and the one to roll back to stay; the rest
# are removed without --force, so docker refuses any image a container still uses and it is only reported.
prune_old_images() {
    local image_tag
    while IFS= read -r image_tag; do
        [[ -n "$image_tag" && "$image_tag" != "<none>" ]] || continue
        [[ "$image_tag" == "$tag" || "$image_tag" == "$previous_tag" ]] && continue
        docker image rm "${repo}:${image_tag}" > /dev/null || echo "could not remove old image ${repo}:${image_tag} (still in use?)" >&2
    done < <(docker image ls "$repo" --format '{{.Tag}}')
}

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
require_secrets

# The new state goes to a temp file and replaces .deploy.env only after the stack is up, so a failed
# deploy followed by a re-run still sees the real previous tag.
new_state="$(mktemp "$install_dir/.deploy.env.XXXXXX")"
trap 'rm -f "$new_state"' EXIT
previous_tag="$(grep -E '^IMAGE_TAG=' "$state_file" 2>/dev/null | cut -d= -f2- || true)"
# Deploying the running tag again must not make it its own rollback target: keep the one recorded before.
if [[ "$previous_tag" == "$tag" ]]; then
    previous_tag="$(grep -E '^PREVIOUS_IMAGE_TAG=' "$state_file" | cut -d= -f2- || true)"
fi
printf 'APP_IMAGE_REPO=%s\nIMAGE_TAG=%s\nPREVIOUS_IMAGE_TAG=%s\n' "$repo" "$tag" "$previous_tag" > "$new_state"
chmod 600 "$new_state"

# Takes the state file to read, because the temp file is renamed to .deploy.env once the stack is up.
compose_with() {
    local state="$1"
    shift
    docker compose --env-file "$install_dir/.env" --env-file "$state" -f "$install_dir/docker/compose.prod.yml" "$@"
}

compose_with "$new_state" pull app
compose_with "$new_state" up -d --remove-orphans --wait --wait-timeout 300
mv -f "$new_state" "$state_file"
prune_public_volumes
prune_old_images
INSTALL_DIR="$install_dir" "$(dirname "${BASH_SOURCE[0]}")/rotate-slow-log.sh"
compose_with "$state_file" ps
echo "deployed tag $tag (previous: ${previous_tag:-none})"
