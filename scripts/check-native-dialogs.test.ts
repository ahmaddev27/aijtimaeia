import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';
// @ts-expect-error plain ESM script without type declarations
import { findNativeDialogs } from './check-native-dialogs.mjs';

const tokens = (source: string): string[] =>
    findNativeDialogs(source).map((hit: { token: string }) => hit.token);

describe('findNativeDialogs', () => {
    it.each([
        'window.confirm(',
        'window.alert(',
        'window.prompt(',
        'globalThis.confirm(',
        'alert(',
        'prompt(',
        "window['confirm'](",
        'window["alert"](',
    ])('rejects %s', (call) => {
        expect(tokens(`if (${call}'x')) {}`)).toEqual([call]);
    });

    it('allows the useConfirm function, comments and strings', () => {
        expect(tokens('if (await confirm({ title: "x" })) {}')).toEqual([]);
        expect(tokens('// never call window.confirm( here')).toEqual([]);
        expect(tokens("const text = 'window.alert(1)';")).toEqual([]);
        expect(
            tokens('const { prompt } = install; await prompt.prompt();'),
        ).toEqual([]);
        expect(tokens('/* window.confirm( */ const a = 1;')).toEqual([]);
    });

    it('is not fooled by comment markers inside strings or by escapes', () => {
        expect(tokens('const u = "http://x"; window.confirm(1);')).toEqual([
            'window.confirm(',
        ]);
        expect(tokens(String.raw`const s = "a\"b"; window.alert(1);`)).toEqual([
            'window.alert(',
        ]);
        expect(tokens('const s = "a.b"; alert(1);')).toEqual(['alert(']);
    });

    it('sees a call after a multi-line block comment and reports its line', () => {
        expect(findNativeDialogs('/*\n note\n*/\nwindow.prompt(1);')).toEqual([
            { line: 4, token: 'window.prompt(' },
        ]);
    });
});

function sources(dir: string): string[] {
    return readdirSync(dir).flatMap((name) => {
        const path = join(dir, name);

        if (statSync(path).isDirectory()) {
            return ['routes', 'actions', 'wayfinder'].includes(name)
                ? []
                : sources(path);
        }

        return /\.tsx?$/.test(name) && !/\.test\.tsx?$/.test(name)
            ? [path]
            : [];
    });
}

describe('resources/js', () => {
    it('has no window.confirm, window.alert or window.prompt', () => {
        const offenders = sources(
            join(__dirname, '..', 'resources', 'js'),
        ).filter(
            (file) => findNativeDialogs(readFileSync(file, 'utf8')).length > 0,
        );

        expect(offenders).toEqual([]);
    });
});
