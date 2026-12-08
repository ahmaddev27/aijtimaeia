// Fails when app code opens a browser-native dialog (window.confirm / alert / prompt).
// Every confirmation goes through the in-app modal: `useConfirm()` from '@/hooks/use-confirm'.
// The only native prompt left is the `beforeunload` one, which browsers do not let us replace.
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { extname, join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';

const NATIVE_DIALOG =
    /(?<![\w.$])(?:(?:window|globalThis|self)\s*\.\s*)?(confirm|alert|prompt)\s*\(/g;
const MEMBER_CALL =
    /(?:window|globalThis|self)\s*\.\s*(?:confirm|alert|prompt)\s*\(/;

/** Returns the native dialog calls found in a source text, with their line numbers. */
export function findNativeDialogs(source) {
    const hits = [];

    source.split(/\r?\n/).forEach((line, index) => {
        const code = line
            .replace(/\/\/.*$/, '')
            .replace(/(["'`])(?:\.|(?!\1).)*\1/g, '""');

        for (const match of code.matchAll(NATIVE_DIALOG)) {
            if (isNative(match[0])) {
                hits.push({ line: index + 1, token: match[0].trim() });
            }
        }
    });

    return hits;
}

/** A bare `confirm(` is the user's own `useConfirm()` function, so only the `window.` form counts. */
function isNative(call) {
    return MEMBER_CALL.test(call);
}

function* walk(dir) {
    for (const name of readdirSync(dir)) {
        const path = join(dir, name);

        if (statSync(path).isDirectory()) {
            if (
                !['routes', 'actions', 'wayfinder', 'node_modules'].includes(
                    name,
                )
            ) {
                yield* walk(path);
            }
        } else if (
            ['.tsx', '.ts'].includes(extname(path)) &&
            !/\.test\.tsx?$/.test(path)
        ) {
            yield path;
        }
    }
}

function main() {
    const root = join(fileURLToPath(new URL('.', import.meta.url)), '..');
    let failures = 0;

    for (const file of walk(join(root, 'resources', 'js'))) {
        for (const hit of findNativeDialogs(readFileSync(file, 'utf8'))) {
            failures++;
            console.error(
                `${relative(root, file)}:${hit.line}  native dialog "${hit.token}"`,
            );
        }
    }

    if (failures > 0) {
        console.error(
            `\n${failures} native dialog(s) found. Use useConfirm() or ConfirmDialog instead.`,
        );
        process.exit(1);
    }

    console.log('Native dialog check passed.');
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
    main();
}
