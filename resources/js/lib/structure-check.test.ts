import { describe, expect, it, vi } from 'vitest';
import {
    buildStructureForm,
    filterStructureRows,
    indexStructureRows,
    STRUCTURE_ROLES,
} from './structure-check';
import type { StructureRow } from './structure-check';

vi.mock('@/routes/structure-check', () => ({
    check: { url: () => '/structure-check/check' },
}));
vi.mock('@/routes/saved-lists', () => ({ preview: {}, store: {} }));
vi.mock('@/routes/saved-lists/rows', () => ({
    candidates: {},
    differences: {},
    search: {},
}));
vi.mock('@/routes/sheet-check', () => ({ check: {} }));
vi.mock('@/routes/case-studies', () => ({ lookupPerson: {} }));

const row = (
    number: number,
    over: Partial<StructureRow> = {},
): StructureRow => ({
    row: number,
    name: `اسم تجريبي ${number}`,
    national_id: null,
    status: { value: 'ok', label: 'مطابق' },
    id_check: { value: 'missing', label: 'غير مذكورة في الملف' },
    name_check: { value: 'same', label: 'مطابق' },
    reason: null,
    person: null,
    registry_name: null,
    fields: [],
    differing: [],
    candidates: [],
    outside: [],
    more: 0,
    repeated: [],
    repeated_count: 0,
    ...over,
});

const rows = [
    row(2, { national_id: 'ID-204' }),
    row(3, {
        status: { value: 'differs', label: 'فيه اختلاف' },
        differing: ['governorate'],
    }),
    row(4, {
        status: { value: 'missing', label: 'غير موجود' },
        repeated_count: 1,
    }),
];

const numbers = (found: StructureRow[]) => found.map((item) => item.row);
const indexed = indexStructureRows(rows);

describe('buildStructureForm', () => {
    it('sends the file with the columns set by hand, never a date', () => {
        const form = buildStructureForm({
            file: new File(['x'], 'list.xlsx'),
            setup: { sheet: 1, columns: { governorate: 2 } },
            fileSha256: 'abc',
        });

        expect(STRUCTURE_ROLES).not.toContain('date');
        expect(form.get('sheet')).toBe('1');
        expect(form.get('governorate_column')).toBe('2');
        expect(form.get('file_sha256')).toBe('abc');
    });
});

describe('filterStructureRows', () => {
    it('filters by status, by repeated and by one differing field', () => {
        expect(numbers(filterStructureRows(indexed, 'all', ''))).toEqual([
            2, 3, 4,
        ]);
        expect(numbers(filterStructureRows(indexed, 'differs', ''))).toEqual([
            3,
        ]);
        expect(numbers(filterStructureRows(indexed, 'repeated', ''))).toEqual([
            4,
        ]);
        expect(
            numbers(filterStructureRows(indexed, 'field:governorate', '')),
        ).toEqual([3]);
    });

    it('searches digits in the IDs and words in the names', () => {
        expect(numbers(filterStructureRows(indexed, 'all', '204'))).toEqual([
            2,
        ]);
        expect(
            numbers(filterStructureRows(indexed, 'all', 'تجريبي 4')),
        ).toEqual([4]);
    });
});
