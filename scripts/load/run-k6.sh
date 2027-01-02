#!/usr/bin/env bash
# One k6 run against the running load stack (.github/workflows/load.yml).
# Usage: run-k6.sh <label> [duration]
# Writes $WORK/out/summary-<label>.json, exit-<label> (the k6 exit code) and slow-<label>.log (slow queries of this run only).
# It always exits 0: the gate judges the files afterwards, so a failed run still reaches the report.
set -uo pipefail

label="$1"
duration="${2:-}"
out="$WORK/out"
ceilings="${LOAD_CEILINGS_MS:-}"
[ -n "$ceilings" ] || ceilings='{}'
duration_args=()
[ -z "$duration" ] || duration_args=(-e "DURATION=$duration")
warmup_args=()
[[ "$label" != warmup-* ]] || warmup_args=(-e WARMUP=1)
slow_size() { "$WORK/dc" exec -T mysql stat -c %s /var/lib/mysql/slow.log; }

# Whatever the slow log held before this point (seeding, migrations, warm-up) is not part of the run.
start="$(slow_size)"
docker run --rm --network host \
  -v "$GITHUB_WORKSPACE/tests/k6:/scripts:ro" -v "$out:/data" \
  -e BASE_URL=https://localhost -e LOAD_TEST_PASSWORD -e SAMPLE_FILE=/data/sample.json \
  -e CEILINGS_JSON="$ceilings" "${duration_args[@]}" "${warmup_args[@]}" \
  "$K6_IMAGE" run --summary-export "/data/summary-$label.json" /scripts/search-and-details.js && code=0 || code=$?
echo "$code" > "$out/exit-$label"
end="$(slow_size)"
"$WORK/dc" exec -T mysql sh -c "tail -c +$((start + 1)) /var/lib/mysql/slow.log | head -c $((end - start))" | tr -d '\000' > "$out/slow-$label.log"
exit 0
