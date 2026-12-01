#!/usr/bin/env bash
# Judges the candidate run (and the main baseline when there is one) and prints a Markdown report on stdout.
# Usage: compare.sh            (reads $WORK/out/summary-{baseline,candidate}.json; baseline only when COMPARE=true)
# Env: LOAD_CEILINGS_MS  JSON {endpoint: p95 ceiling in ms}, the loose absolute guard.
#      LOAD_MAX_SLOWER_PCT, LOAD_SLACK_MS  a candidate fails above baseline * (1 + pct/100) + slack.
# Exit 1 when any endpoint fails, or a p95 is missing.
set -euo pipefail

out="$WORK/out"
candidate="$out/summary-candidate.json"
baseline="$out/summary-baseline.json"
pct="${LOAD_MAX_SLOWER_PCT:-25}"
slack="${LOAD_SLACK_MS:-15}"
compare="${COMPARE:-false}"

if [ ! -s "$candidate" ] || { [ "$compare" = true ] && [ ! -s "$baseline" ]; }; then
  echo "k6 wrote no summary for every run that was needed."
  exit 1
fi
[ "$compare" = true ] || baseline="$candidate"

rows="$(jq -n --slurpfile cand "$candidate" --slurpfile base "$baseline" \
  --argjson ceilings "${LOAD_CEILINGS_MS:?LOAD_CEILINGS_MS is not set}" \
  --argjson pct "$pct" --argjson slack "$slack" --argjson compare "$([ "$compare" = true ] && echo true || echo false)" '
  def series($s): $s.metrics | to_entries
    | map(select(.key | test("^http_req_duration[{]endpoint:[a-z_]+,expected_response:true[}]$")))
    | map({key: (.key | capture("endpoint:(?<e>[a-z_]+)").e), value: .value["p(95)"]}) | from_entries;
  def r1: . * 10 | round / 10;
  series($cand[0]) as $c | series($base[0]) as $b
  | [$ceilings | to_entries[] | . as $row | $row.key as $e | $row.value as $max
     | ($b[$e]) as $bv | ($c[$e]) as $cv
     | ($cv != null and $cv <= $max) as $under_ceiling
     | (if $compare then ($bv != null and $cv != null and $cv <= $bv * (1 + $pct / 100) + $slack) else true end) as $relative_ok
     | {endpoint: $e, baseline: ($bv | if . == null then null else r1 end), candidate: ($cv | if . == null then null else r1 end),
        change: (if $compare and $bv != null and $bv > 0 and $cv != null then (($cv - $bv) / $bv * 100 | r1) else null end),
        allowed: (if $compare and $bv != null then ($bv * (1 + $pct / 100) + $slack | r1) else null end),
        ceiling: $max, pass: ($under_ceiling and $relative_ok)}]')"

show() { jq -r "$1" <<< "$rows"; }
{
  if [ "$compare" = true ]; then
    echo "### p95 against main, same job and same runner (fails above baseline x $(jq -n "1 + $pct / 100") + ${slack} ms, or above the ceiling)"
    echo "| endpoint | baseline p95 ms | candidate p95 ms | change % | allowed ms | ceiling ms | result |"
    echo "|---|---|---|---|---|---|---|"
    show '.[] | "| \(.endpoint) | \(.baseline // "missing") | \(.candidate // "missing") | \(.change // "n/a") | \(.allowed // "n/a") | \(.ceiling) | \(if .pass then "pass" else "FAIL" end) |"'
  else
    echo "### p95 on main: no baseline, only the absolute ceilings apply"
    echo "| endpoint | p95 ms | ceiling ms | result |"
    echo "|---|---|---|---|"
    show '.[] | "| \(.endpoint) | \(.candidate // "missing") | \(.ceiling) | \(if .pass then "pass" else "FAIL" end) |"'
  fi
  echo ""
  for run in baseline candidate; do
    file="$out/summary-$run.json"
    { [ "$run" = baseline ] && [ "$compare" != true ]; } && continue
    echo "- $run: requests $(jq '.metrics.http_reqs.count' "$file"), throttled by the designed limiters (429, not failures) $(jq '.metrics.throttled_429.count // 0' "$file"), studies saved $(jq '.metrics.studies_saved.count // 0' "$file"), letters $(jq '.metrics.letters_ok.count // 0' "$file"), unexpected error rate $(jq '.metrics.unexpected_errors.value // 0' "$file")"
  done
}

show 'all(.[]; .pass)' | grep -qx true
