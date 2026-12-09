#!/usr/bin/env bash
# Lighthouse mobile performance of the persons search page (issue #47, target 90). Runs inside the pinned
# Playwright container, with the Chromium that Playwright installed and the session cookie that screens.mjs saved.
set -euo pipefail

BASE_URL="${BASE_URL:-http://127.0.0.1:8000}"
TARGET="${LIGHTHOUSE_TARGET:-90}"
WORK="${WORK_DIR:-/work}"

cd /tmp/pw
CHROME_PATH="$(node -e "import('playwright').then(p => console.log(p.chromium.executablePath()))")"
export CHROME_PATH

node -e "
const fs = require('fs');
const cookie = fs.readFileSync('${WORK}/cookie.txt', 'utf8');
fs.writeFileSync('headers.json', JSON.stringify({ Cookie: cookie }));
"

npx --no-install lighthouse "${BASE_URL}/persons" \
  --only-categories=performance --form-factor=mobile --quiet \
  --chrome-flags="--headless=new --no-sandbox" \
  --extra-headers=./headers.json \
  --output=json --output-path="${WORK}/lighthouse.json"

SCORE="$(node -e "console.log(Math.round(require('${WORK}/lighthouse.json').categories.performance.score * 100))")"
{
  echo "### Lighthouse mobile performance, persons search page"
  echo
  echo "Score: **${SCORE}** (target ${TARGET})."
  node -e "
const r = require('${WORK}/lighthouse.json');
const a = r.audits;
const m = ['first-contentful-paint','largest-contentful-paint','total-blocking-time','cumulative-layout-shift','speed-index','interactive'];
console.log('');
console.log(m.map((k) => '- ' + k + ': ' + a[k].displayValue).join('\n'));
const net = (a['network-requests'].details?.items ?? []);
const js = net.filter((x) => x.resourceType === 'Script');
console.log('- requests: ' + net.length + ', scripts: ' + js.length + ', script transfer: ' + Math.round(js.reduce((n, x) => n + x.transferSize, 0) / 1024) + ' KiB, total transfer: ' + Math.round(net.reduce((n, x) => n + x.transferSize, 0) / 1024) + ' KiB');
console.log('');
console.log('Opportunities and diagnostics with a saving:');
Object.values(a)
  .filter((x) => x.score !== null && x.score < 0.9 && (x.details?.overallSavingsMs || x.details?.overallSavingsBytes))
  .sort((x, y) => (y.details.overallSavingsMs ?? 0) - (x.details.overallSavingsMs ?? 0))
  .slice(0, 8)
  .forEach((x) => console.log('- ' + x.id + ': ' + Math.round(x.details.overallSavingsMs ?? 0) + ' ms, ' + Math.round((x.details.overallSavingsBytes ?? 0) / 1024) + ' KiB'));
console.log('Failing audits: ' + Object.values(a).filter((x) => x.score !== null && x.score < 0.9 && x.scoreDisplayMode !== 'informative').map((x) => x.id).slice(0, 15).join(', '));
"
  echo "Measured against \`php artisan serve\` with built assets: no compression and no HTTP/2, so it is a floor, not the production number."
} | tee "${WORK}/lighthouse.md"

test "${SCORE}" -ge "${TARGET}"
