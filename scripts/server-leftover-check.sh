#!/usr/bin/env bash
# Server side of the data transfer (docs/DEPLOYMENT.md, section 9): proves that no Excel file and no unencrypted
# dump is left behind. It looks under every path given as an argument for:
#   - spreadsheets and exports: *.xlsx, *.xlsm, *.xlsb, *.xls, *.ods, *.csv, *.tsv
#   - SQL dumps: *.sql, *.sql.gz, *.sql.xz, *.sql.zst, *.dump
#   - any other gzip file whose content starts like a mysqldump (a renamed unencrypted dump)
# Encrypted dumps (*.age) are not reported by name; delete them after the restore all the same.
# It prints the offending paths (never their content) and exits 1 when any is found, 2 on a usage error.
#
# Usage:
#   scripts/server-leftover-check.sh [--exclude <directory>]... <path> [<path>...]
set -euo pipefail

excludes=()
paths=()

die() {
    echo "server-leftover-check: $*" >&2
    exit 2
}

parse_args() {
    while [[ $# -gt 0 ]]; do
        case "$1" in
            --exclude) excludes+=("${2:?--exclude needs a value}"); shift 2 ;;
            -*) die "unknown argument: $1" ;;
            *) paths+=("$1"); shift ;;
        esac
    done
    [[ ${#paths[@]} -gt 0 ]] || die "give at least one path"
    local path
    for path in "${paths[@]}"; do
        [[ -d "$path" ]] || die "not a directory: $path"
    done
}

# Prints every file under the paths, NUL separated, skipping the excluded directories.
list_files() {
    local prune=() dir
    for dir in "${excludes[@]}"; do
        prune+=(-path "$dir" -prune -o)
    done
    find "${paths[@]}" "${prune[@]}" -type f -print0
}

has_forbidden_name() {
    case "${1,,}" in
        *.xlsx | *.xlsm | *.xlsb | *.xls | *.ods | *.csv | *.tsv | *.sql | *.sql.gz | *.sql.xz | *.sql.zst | *.dump) return 0 ;;
        *) return 1 ;;
    esac
}

looks_like_gzipped_dump() {
    [[ "${1,,}" == *.gz ]] || return 1
    gzip -dc -- "$1" 2> /dev/null | head -c 4096 | grep -q -e "MySQL dump" -e "CREATE TABLE" -e "INSERT INTO"
}

main() {
    parse_args "$@"
    local file found=0
    while IFS= read -r -d '' file; do
        if has_forbidden_name "$file" || looks_like_gzipped_dump "$file"; then
            printf '%s\n' "$file"
            found=1
        fi
    done < <(list_files)

    if [[ "$found" -ne 0 ]]; then
        echo "server-leftover-check: leftover files found (listed above); delete them securely" >&2
        exit 1
    fi
    echo "server-leftover-check: clean"
}

main "$@"
