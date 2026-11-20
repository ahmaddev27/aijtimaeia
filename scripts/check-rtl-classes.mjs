// Fails when a source file uses a physical (direction-bound) Tailwind class.
// The app is RTL-only: use logical utilities (ms-*, me-*, ps-*, pe-*, start-*, end-*, text-start, text-end).
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { extname, join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';

const PHYSICAL = new RegExp(
    [
        '^-?(?:ml|mr|pl|pr|left|right|scroll-ml|scroll-mr|scroll-pl|scroll-pr)-',
        '^(?:border|rounded)-(?:l|r|tl|tr|bl|br)(?:-|$)',
        '^(?:text|float|clear)-(?:left|right)$',
    ].join('|'),
);

/** Returns the physical classes found in a source text, with their line numbers. */
export function findPhysicalClasses(source) {
    const hits = [];

    source.split(/\r?\n/).forEach((line, index) => {
        for (const raw of line.split(/[\s"'`{}(),;]+/)) {
            if (PHYSICAL.test(stripVariants(raw))) {
                hits.push({ line: index + 1, token: raw });
            }
        }
    });

    return hits;
}

/** Removes Tailwind variants (`md:`, `data-[side=left]:`) and the important marker. */
function stripVariants(token) {
    let depth = 0;
    let lastColon = -1;

    for (let i = 0; i < token.length; i++) {
        const ch = token[i];

        if (ch === '[') {
            depth++;
        } else if (ch === ']') {
            depth--;
        } else if (ch === ':' && depth === 0) {
            lastColon = i;
        }
    }

    return token.slice(lastColon + 1).replace(/^!/, '').replace(/!$/, '');
}

function* walk(dir) {
    for (const name of readdirSync(dir)) {
        const path = join(dir, name);

        if (statSync(path).isDirectory()) {
            if (!['routes', 'actions', 'wayfinder', 'node_modules'].includes(name)) {
                yield* walk(path);
            }
        } else if (['.tsx', '.ts', '.css'].includes(extname(path))) {
            yield path;
        }
    }
}

function main() {
    const root = join(fileURLToPath(new URL('.', import.meta.url)), '..');
    let failures = 0;

    for (const file of walk(join(root, 'resources'))) {
        for (const hit of findPhysicalClasses(readFileSync(file, 'utf8'))) {
            failures++;
            console.error(`${relative(root, file)}:${hit.line}  physical class "${hit.token}"`);
        }
    }

    if (failures > 0) {
        console.error(`\n${failures} physical class(es) found. Use logical utilities (ms/me/ps/pe/start/end/text-start/text-end).`);
        process.exit(1);
    }

    console.log('RTL class check passed.');
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
    main();
}
