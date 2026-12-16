#!/usr/bin/env bash
# Splits the slow log of one run (written by run-k6.sh) into the statements that count and the I/O stalls that do not.
# Usage: slow-queries.sh <label>
# Reads $WORK/out/slow-<label>.log, writes slow-<label>.counted.log and slow-<label>.stalls.log next to it.
# An I/O stall is a write (INSERT or REPLACE) or a COMMIT that examined no row and waited for no lock: it was slow because
# the runner's disk stalled, not because of the query. Any slow SELECT, UPDATE or DELETE, or a write that examined rows, is
# counted.
# Env: SLOW_STALL_LOCK_MAX_S  a write waiting longer than this for a lock is counted anyway (default 0.1).
set -euo pipefail

label="$1"
out="$WORK/out"
lock_max="${SLOW_STALL_LOCK_MAX_S:-0.1}"
log="$out/slow-$label.log"
: > "$out/slow-$label.counted.log"
: > "$out/slow-$label.stalls.log"
[ -s "$log" ] || exit 0

awk -v lock_max="$lock_max" -v counted="$out/slow-$label.counted.log" -v stalls="$out/slow-$label.stalls.log" '
  function flush(   stmt, target) {
    if (block == "") return
    stmt = tolower(body)
    gsub(/\/\*[^*]*\*\//, "", stmt)
    sub(/^[ \t\n]+/, "", stmt)
    target = (stmt ~ /^((insert|replace)[ \t\n]|commit[ ;\t\n])/ && rows == "0" && lock != "" && lock + 0 <= lock_max + 0) ? stalls : counted
    printf "%s", block > target
    block = ""; body = ""; rows = ""; lock = ""; seen_query = 0
  }
  /^# (Time|User@Host):/ { if (seen_query) flush() }
  /^# Query_time:/ {
    seen_query = 1
    if (match($0, /Lock_time: [0-9.]+/)) lock = substr($0, RSTART + 11, RLENGTH - 11)
    if (match($0, /Rows_examined: [0-9]+/)) rows = substr($0, RSTART + 15, RLENGTH - 15)
  }
  { block = block $0 "\n" }
  !/^#/ && !/^SET timestamp=/ && !/^use / { body = body $0 "\n" }
  END { flush() }
' "$log"
