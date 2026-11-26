// Fails when a submit <Button> has neither `loading` nor `disabled`: every action
// button must show its busy state, so a double click can never send a request twice.
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { extname, join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';

/** Returns the end index of a JSX opening tag that starts at `start`. */
function findTagEnd(source, start) {
    let depth = 0;
    let quote = null;

    for (let i = start; i < source.length; i++) {
        const ch = source[i];

        if (quote) {
            quote = ch === quote ? null : quote;
        } else if (depth === 0 && (ch === '"' || ch === "'")) {
            quote = ch;
        } else if (ch === '{') {
            depth++;
        } else if (ch === '}') {
            depth--;
        } else if (ch === '>' && depth === 0 && source[i - 1] !== '=') {
            return i;
        }
    }

    return source.length;
}

/** Returns the submit buttons without a busy guard, with their line numbers. */
export function findUnguardedSubmitButtons(source) {
    const hits = [];

    for (const match of source.matchAll(/<Button\b/g)) {
        const tag = source.slice(match.index, findTagEnd(source, match.index));

        if (!/\btype="submit"/.test(tag)) {
            continue;
        }

        if (!/(^|\s)(loading|disabled)\b/.test(tag)) {
            hits.push({ line: source.slice(0, match.index).split('\n').length });
        }
    }

    return hits;
}

function* walk(dir) {
    for (const name of readdirSync(dir)) {
        const path = join(dir, name);

        if (statSync(path).isDirectory()) {
            if (!['routes', 'actions', 'wayfinder', 'node_modules'].includes(name)) {
                yield* walk(path);
            }
        } else if (extname(path) === '.tsx') {
            yield path;
        }
    }
}

function main() {
    const root = join(fileURLToPath(new URL('.', import.meta.url)), '..');
    let failures = 0;

    for (const file of walk(join(root, 'resources', 'js'))) {
        for (const hit of findUnguardedSubmitButtons(readFileSync(file, 'utf8'))) {
            failures++;
            console.error(`${relative(root, file)}:${hit.line}  type="submit" Button without loading or disabled`);
        }
    }

    if (failures > 0) {
        console.error(`\n${failures} submit button(s) without a busy state. Add loading={processing}.`);
        process.exit(1);
    }

    console.log('Loading button check passed.');
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
    main();
}
