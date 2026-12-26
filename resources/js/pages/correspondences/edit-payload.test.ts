import { describe, expect, it } from 'vitest';
import { buildChanges, shownValues } from './edit-payload';
import type { LetterHead, LetterLine } from './types';

const letter: LetterHead = {
    id: 7,
    number: '7/2026',
    date: '01-01-2026',
    kind: 'individual',
    kind_label: 'فردية',
    total_text: '300 شيكل',
    amount_words: 'ثلاثمائة شيكل',
    reason: 'ظرف تجريبي',
    has_roles: true,
};

const line = (id: number, role: string): LetterLine => ({
    id,
    name: `شخص ${id}`,
    national_id: '',
    phone: '',
    governorate: null,
    amount_text: '150 شيكل',
    role,
});

const shown = shownValues(letter, [line(1, ''), line(2, 'معلم')]);

describe('shownValues', () => {
    it('keys the shown roles by line and reads a null text as empty', () => {
        expect(shown).toEqual({
            reason: 'ظرف تجريبي',
            roles: { '1': '', '2': 'معلم' },
        });
        expect(shownValues({ ...letter, reason: null }, []).reason).toBe('');
    });
});

describe('buildChanges', () => {
    it('sends nothing when nothing changed, an empty or a suggested role included', () => {
        expect(buildChanges(shown, shown)).toEqual({});
    });

    it('sends only the changed role', () => {
        const values = { ...shown, roles: { ...shown.roles, '1': 'طبيب' } };

        expect(buildChanges(shown, values)).toEqual({ roles: { '1': 'طبيب' } });
    });

    it('sends a cleared shown role as empty', () => {
        const values = { ...shown, roles: { ...shown.roles, '2': '' } };

        expect(buildChanges(shown, values)).toEqual({ roles: { '2': '' } });
    });

    it('sends the text when it changed or was cleared', () => {
        expect(buildChanges(shown, { ...shown, reason: '' })).toEqual({
            reason: '',
        });
    });
});
