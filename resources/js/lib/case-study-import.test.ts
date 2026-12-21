import { describe, expect, it } from 'vitest';
import {
    firstMessages,
    importFormData,
    modeErrors,
    modeFields,
    previewFailureMessage,
} from '@/lib/case-study-import';

describe('importFormData', () => {
    it('sends the file alone: each row of the file carries its sender', () => {
        const file = new File(['x'], 'cases.xlsx');
        const data = importFormData(file);

        expect(data.get('file')).toBeInstanceOf(File);
        expect([...data.keys()]).toEqual(['file']);
    });
});

describe('the type and the day of the file', () => {
    const today = '2026-03-10';

    it('needs a type, and a pending file needs nothing more', () => {
        expect(modeErrors({ type: '', disbursedOn: today }, today)).toHaveProperty(
            'import_type',
        );
        expect(modeErrors({ type: 'pending', disbursedOn: '' }, today)).toEqual(
            {},
        );
    });

    it('needs a valid day, not after today, for a disbursed file', () => {
        const check = (disbursedOn: string) =>
            modeErrors({ type: 'disbursed', disbursedOn }, today);

        expect(check('')).toHaveProperty('disbursed_on');
        expect(check('10/03/2026')).toHaveProperty('disbursed_on');
        expect(check('2026-03-11')).toHaveProperty('disbursed_on');
        expect(check(today)).toEqual({});
        expect(check('2026-02-01')).toEqual({});
    });

    it('sends the day only with a disbursed file', () => {
        const file = new File(['x'], 'cases.xlsx');
        const data = importFormData(file, {
            type: 'disbursed',
            disbursedOn: today,
        });

        expect(modeFields({ type: 'pending', disbursedOn: today })).toEqual({
            import_type: 'pending',
        });
        expect(data.get('import_type')).toBe('disbursed');
        expect(data.get('disbursed_on')).toBe(today);
    });
});

describe('firstMessages', () => {
    it('keeps the first message of each field', () => {
        const body = {
            errors: { file: ['أول', 'ثان'], file_sha256: ['مطلوب'] },
        };

        expect(firstMessages(body)).toEqual({
            file: 'أول',
            file_sha256: 'مطلوب',
        });
    });

    it('is empty for a body without errors', () => {
        expect(firstMessages(null)).toEqual({});
    });
});

describe('previewFailureMessage', () => {
    it('tells a throttle from an expired session from any other failure', () => {
        const throttled = previewFailureMessage(429);
        const expired = previewFailureMessage(419);

        expect(previewFailureMessage(423)).toBe(expired);
        expect(previewFailureMessage(500)).not.toBe(throttled);
        expect(previewFailureMessage(500)).not.toBe(expired);
    });
});
