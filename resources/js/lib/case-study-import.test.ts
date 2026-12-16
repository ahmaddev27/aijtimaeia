import { describe, expect, it } from 'vitest';
import {
    firstMessages,
    importFormData,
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
