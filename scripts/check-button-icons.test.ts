import { describe, expect, it } from 'vitest';
// @ts-expect-error plain ESM script without type declarations
import { findIconlessButtons } from './check-button-icons.mjs';

const lines = (source: string): number[] =>
    findIconlessButtons(source).map((hit: { line: number }) => hit.line);

describe('findIconlessButtons', () => {
    it('rejects a button without an icon', () => {
        expect(lines('<Button>حفظ</Button>')).toEqual([1]);
    });

    it('accepts the icon prop', () => {
        expect(lines('<Button icon={Save}>حفظ</Button>')).toEqual([]);
        expect(lines('<DownloadButton icon={FileDown} href="x">x</DownloadButton>')).toEqual([]);
    });

    it('accepts an icon-only button only with an aria-label', () => {
        expect(lines('<Button size="icon" aria-label="تعديل" icon={Pencil} />')).toEqual([]);
        expect(lines('<Button size="icon"><Pencil /></Button>')).toEqual([1]);
        expect(lines('<Button size="icon" aria-label="تعديل" />')).toEqual([1]);
    });

    it('accepts an asChild link only with a lucide or ActionIcon inside', () => {
        const source = (child: string) =>
            `import { Plus } from 'lucide-react';\n<Button asChild><Link href="/">${child}</Link></Button>`;

        expect(lines(source('<Plus className="size-4" />إضافة'))).toEqual([]);
        expect(lines(source('<ActionIcon name="add" />إضافة'))).toEqual([]);
        expect(lines(source('إضافة'))).toEqual([2]);
    });

    it('reads past nested JSX inside an asChild button', () => {
        const source = `import { Plus } from 'lucide-react';
<Button asChild><Link href="/"><span>نص</span><Plus />إضافة</Link></Button>`;

        expect(lines(source)).toEqual([]);
        expect(lines(source.replace('<Plus />', ''))).toEqual([2]);
    });

    it('accepts a documented exception', () => {
        const source = '// button-icon-allow: text link inside a sentence\n<Button variant="link">x</Button>';

        expect(lines(source)).toEqual([]);
        expect(lines('// button-icon-allow:\n<Button>x</Button>')).toEqual([2]);
    });

    it('reports the line of a multi-line tag', () => {
        expect(lines('<div>\n<Button\n    onClick={() => a > b}\n>x</Button>')).toEqual([2]);
    });
});
