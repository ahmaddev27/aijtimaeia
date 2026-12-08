#!/usr/bin/env bash
# Judges one round (the candidate run, and the main baseline when there is one) and prints a Markdown report on stdout.
# Usage: compare.sh [round]    round 1 (default) reads summary-{baseline,candidate}.json, round 2 summary-{baseline,candidate}-r2.json
# Env: COMPARE=true when a baseline exists.
#      LOAD_CEILINGS_MS  JSON {endpoint: p95 ceiling in ms}, the loose absolute guard: failing it fails the round at once.
#      LOAD_MAX_SLOWER_PCT, LOAD_SLACK_MS  an endpoint is "slower" above baseline * (1 + pct/100) + slack.
# A relative failure alone is not a verdict, because a shared runner is noisy: round 1 lists the slower endpoints in
# relslower-1.txt and asks for a second round (exit 2); round 2 fails only the endpoints that were slower in both.
# Exit: 0 pass, 1 fail (ceiling, missing p95 or summary, or slower in both rounds), 2 round 1 only: run round 2.
set -euo pipefail

round="${1:-1}"
suffix=""
[ "$round" = 1 ] || suffix="-r2"
out="$WORK/out"
candidate="$out/summary-candidate$suffix.json"
baseline="$out/summary-baseline$suffix.json"
pct="${LOAD_MAX_SLOWER_PCT:-25}"
slack="${LOAD_SLACK_MS:-15}"
compare="${COMPARE:-false}"

if [ ! -s "$candidate" ] || { [ "$compare" = true ] && [ ! -s "$baseline" ]; }; then
  echo "k6 wrote no summary for every run that was needed (round $round)."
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
        ceiling: $max, ceiling_ok: $under_ceiling, slower: ($under_ceiling and ($relative_ok | not))}]')"

show() { jq -r "$1" <<< "$rows"; }
verdict='if (.ceiling_ok | not) then "FAIL (ceiling)" elif .slower then "slower" else "pass" end'
{
  if [ "$compare" = true ]; then
    echo "### Round $round: p95 against main, same job and same runner (slower above baseline x $(jq -n "1 + $pct / 100") + ${slack} ms; fails above the ceiling, or when slower in both rounds)"
    echo "| endpoint | baseline p95 ms | candidate p95 ms | change % | allowed ms | ceiling ms | result |"
    echo "|---|---|---|---|---|---|---|"
    show ".[] | \"| \(.endpoint) | \(.baseline // \"missing\") | \(.candidate // \"missing\") | \(.change // \"n/a\") | \(.allowed // \"n/a\") | \(.ceiling) | \($verdict) |\""
  else
    echo "### p95 on main: no baseline, only the absolute ceilings apply"
    echo "| endpoint | p95 ms | ceiling ms | result |"
    echo "|---|---|---|---|"
    show ".[] | \"| \(.endpoint) | \(.candidate // \"missing\") | \(.ceiling) | \($verdict) |\""
  fi
  echo ""
  for run in baseline candidate; do
    file="$out/summary-$run$suffix.json"
    { [ "$run" = baseline ] && [ "$compare" != true ]; } && continue
    echo "- $run: requests $(jq '.metrics.http_reqs.count' "$file"), throttled by the designed limiters (429, not failures) $(jq '.metrics.throttled_429.count // 0' "$file"), studies saved $(jq '.metrics.studies_saved.count // 0' "$file"), letters $(jq '.metrics.letters_ok.count // 0' "$file"), unexpected error rate $(jq '.metrics.unexpected_errors.value // 0' "$file")"
  done
  echo ""
}

over_ceiling="$(show '[.[] | select(.ceiling_ok | not) | .endpoint] | join(" ")')"
slower="$(show '[.[] | select(.slower) | .endpoint] | sort | .[]')"

if [ -n "$over_ceiling" ]; then
  echo "Round $round fails at once: over the absolute ceiling: $over_ceiling"
  exit 1
fi
if [ -z "$slower" ]; then
  echo "Round $round: no endpoint is slower than allowed."
  exit 0
fi
if [ "$round" = 1 ]; then
  printf '%s\n' "$slower" > "$out/relslower-1.txt"
  echo "Round 1: slower than allowed: $(echo "$slower" | tr '\n' ' '). Not a verdict yet: a second round runs, in the reverse order."
  exit 2
fi
confirmed="$(comm -12 <(sort "$out/relslower-1.txt") <(printf '%s\n' "$slower"))"
if [ -z "$confirmed" ]; then
  echo "Round 2: slower than allowed: $(echo "$slower" | tr '\n' ' '), but none of them was slower in round 1 too: runner noise, not a regression."
  exit 0
fi
echo "Slower than allowed in both rounds, so a regression: $(echo "$confirmed" | tr '\n' ' ')"
exit 1
