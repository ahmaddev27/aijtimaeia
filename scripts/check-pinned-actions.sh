#!/usr/bin/env bash
# CI guard (#117): every `uses:` in .github/workflows must point to a full 40-character commit SHA, so moving a tag
# upstream cannot change what runs in CI. Local actions (./path) are exempt. Usage: scripts/check-pinned-actions.sh [dir]
set -euo pipefail

workflows_dir="${1:-.github/workflows}"
failures=0

shopt -s nullglob
files=("$workflows_dir"/*.yml "$workflows_dir"/*.yaml)
[[ ${#files[@]} -gt 0 ]] || { echo "no workflow files in $workflows_dir" >&2; exit 1; }

for file in "${files[@]}"; do
    while IFS= read -r line; do
        number="${line%%:*}"
        ref="$(sed -E 's/^[0-9]+:[[:space:]]*(-[[:space:]]*)?uses:[[:space:]]*//; s/[[:space:]]*#.*$//; s/^["'\'']//; s/["'\'']$//' <<< "$line")"
        [[ "$ref" == ./* ]] && continue
        if ! [[ "$ref" =~ ^[A-Za-z0-9._/-]+@[0-9a-f]{40}$ ]]; then
            echo "$file:$number: '$ref' is not pinned to a 40-character commit SHA" >&2
            failures=$((failures + 1))
        fi
    done < <(grep -nE '^[[:space:]]*(-[[:space:]]*)?uses:' "$file" || true)
done

[[ "$failures" -eq 0 ]] || { echo "$failures unpinned action reference(s)" >&2; exit 1; }
echo "all actions are pinned to a commit SHA"
