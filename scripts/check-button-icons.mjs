// Fails when a <Button> shows no icon. Every button is one of:
//   - `icon={...}` (a lucide component, ideally from lib/action-icons.ts),
//   - `size="icon"` with an `aria-label` (icon-only, the Button adds the tooltip),
//   - `asChild` with a lucide icon inside its child.
// A deliberate exception needs a comment on one of the two lines above the tag:
//   // button-icon-allow: <one-line reason>
// (a line comment inside the tag, between its attributes, works too)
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

/** Returns the names imported from lucide-react. */
function lucideNames(source) {
    const names = new Set();

    for (const match of source.matchAll(/import\s*(?:type\s*)?\{([^}]*)\}\s*from\s*['"]lucide-react['"]/g)) {
        for (const part of match[1].split(',')) {
            const name = part.trim().split(/\s+as\s+/).pop();

            if (name) {
                names.add(name);
            }
        }
    }

    return names;
}

function hasAllowComment(source, index, tag) {
    const before = source.slice(0, index).split('\n').slice(-3, -1).join('\n');

    return /button-icon-allow:\s*\S+/.test(`${before}\n${tag}`);
}

function childHasLucideIcon(source, tagEnd, names) {
    const close = source.indexOf('</', tagEnd);
    const body = source.slice(tagEnd, close === -1 ? source.length : close);

    return [...names].some((name) => new RegExp(`<${name}\b`).test(body));
}

/** Returns the buttons without an icon, with their line numbers. */
export function findIconlessButtons(source) {
    const hits = [];
    const names = lucideNames(source).add('ActionIcon');

    for (const match of source.matchAll(/<(?:Button|DownloadButton)\b/g)) {
        const end = findTagEnd(source, match.index);
        const tag = source.slice(match.index, end);
        const has = (pattern) => pattern.test(tag);
        const ok =
            has(/\sicon=\{/) ||
            (has(/\ssize="icon"/) && has(/\saria-label=/)) ||
            (has(/\sasChild\b/) && childHasLucideIcon(source, end, names)) ||
            hasAllowComment(source, match.index, tag);

        if (!ok) {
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
        for (const hit of findIconlessButtons(readFileSync(file, 'utf8'))) {
            failures++;
            console.error(`${relative(root, file)}:${hit.line}  Button without an icon`);
        }
    }

    if (failures > 0) {
        console.error(`\n${failures} button(s) without an icon. Add icon={...} from lib/action-icons.ts.`);
        process.exit(1);
    }

    console.log('Button icon check passed.');
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
    main();
}
