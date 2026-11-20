// Fails the build when the initial JavaScript (entry chunk plus its static imports) exceeds the gzip budget.
import { existsSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';
import { gzipSync } from 'node:zlib';

const BUDGET_BYTES = 250 * 1024;
const BUILD_DIR = 'public/build';
const ENTRY = 'resources/js/app.tsx';

/** Collects the entry chunk and every statically imported chunk, once each. */
export function initialChunkFiles(manifest, entry) {
    const seen = new Set();
    const files = [];

    const visit = (key) => {
        if (seen.has(key) || !manifest[key]) {
            return;
        }

        seen.add(key);
        files.push(manifest[key].file);
        (manifest[key].imports ?? []).forEach(visit);
    };

    visit(entry);

    return files.filter((file) => file.endsWith('.js'));
}

function run() {
    const manifestPath = join(BUILD_DIR, 'manifest.json');

    if (!existsSync(manifestPath)) {
        console.error(`Missing ${manifestPath}: run vite build first.`);
        process.exit(1);
    }

    const manifest = JSON.parse(readFileSync(manifestPath, 'utf8'));
    const files = initialChunkFiles(manifest, ENTRY);
    const total = files.reduce((sum, file) => sum + gzipSync(readFileSync(join(BUILD_DIR, file))).length, 0);
    const kb = (total / 1024).toFixed(1);

    if (total > BUDGET_BYTES) {
        console.error(`Initial JS is ${kb} KB gzip, over the ${BUDGET_BYTES / 1024} KB budget.`);
        process.exit(1);
    }

    console.log(`Initial JS: ${kb} KB gzip (budget ${BUDGET_BYTES / 1024} KB).`);
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
    run();
}
