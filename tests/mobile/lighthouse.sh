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
  echo "Measured against \`php artisan serve\` with built assets: no compression and no HTTP/2, so it is a floor, not the production number."
} | tee "${WORK}/lighthouse.md"

test "${SCORE}" -ge "${TARGET}"
