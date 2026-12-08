// Fails when app code opens a browser-native dialog (window.confirm / alert / prompt).
// Every confirmation goes through the in-app modal: `useConfirm()` from '@/hooks/use-confirm'.
// The only native prompt left is the `beforeunload` one, which browsers do not let us replace.
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { extname, join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';

// `alert(` / `prompt(` are never the user's own function, so the bare form counts; a bare
// `confirm(` is the `useConfirm()` function, so only the `window.` / bracket form counts.
const NATIVE_DIALOG =
    /(?<![\w.$])(?:(?:window|globalThis|self)\s*\.\s*(?:alert|confirm|prompt)|alert|prompt|(?:window|globalThis|self)\s*\[\s*(["'`])(?:alert|confirm|prompt)\1\s*\])\s*\(/g;
const STRING_LITERAL = /^(["'`])((?:\\[\s\S]|(?!\1)[^\\])*)\1/;
const DIALOG_NAME = /^(?:alert|confirm|prompt)$/;

/** Blanks comments and string contents in one left-to-right pass, keeping line breaks. */
function stripNoise(source) {
    let out = '';
    let i = 0;

    while (i < source.length) {
        const rest = source.slice(i);
        const literal = STRING_LITERAL.exec(rest);

        if (rest.startsWith('//')) {
            i += rest.search(/\r?\n|$/);
        } else if (rest.startsWith('/*')) {
            const end = source.indexOf('*/', i + 2);
            const stop = end === -1 ? source.length : end + 2;

            out += source.slice(i, stop).replace(/[^\r\n]/g, ' ');
            i = stop;
        } else if (literal) {
            // `window['confirm']` keeps its name; every other string is emptied.
            const keep = DIALOG_NAME.test(literal[2]) && /\[\s*$/.test(out);

            out += keep
                ? literal[0]
                : literal[1] + literal[2].replace(/[^\r\n]/g, ' ') + literal[1];
            i += literal[0].length;
        } else {
            out += source[i++];
        }
    }

    return out;
}

/** Returns the native dialog calls found in a source text, with their line numbers. */
export function findNativeDialogs(source) {
    const hits = [];
    const text = stripNoise(source);
    const lineOf = (offset) => text.slice(0, offset).split('\n').length;

    for (const match of text.matchAll(NATIVE_DIALOG)) {
        hits.push({ line: lineOf(match.index), token: match[0].trim() });
    }

    return hits;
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
