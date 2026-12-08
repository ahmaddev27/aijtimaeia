import { describe, expect, it } from 'vitest';
import {
    firstMessages,
    importFormData,
    previewFailureMessage,
} from '@/lib/case-study-import';

const SENDER = {
    sender_type: 'other',
    sender_committee_id: '',
    sender_name: 'جهة تجريبية',
};

describe('importFormData', () => {
    it('sends the file and only the sender fields that have a value', () => {
        const file = new File(['x'], 'cases.xlsx');
        const data = importFormData(file, SENDER);

        expect(data.get('file')).toBeInstanceOf(File);
        expect(data.get('sender_type')).toBe('other');
        expect(data.get('sender_name')).toBe('جهة تجريبية');
        expect(data.has('sender_committee_id')).toBe(false);
    });
});

describe('firstMessages', () => {
    it('keeps the first message of each field', () => {
        const body = {
            errors: { file: ['أول', 'ثان'], sender_type: ['مطلوب'] },
        };

        expect(firstMessages(body)).toEqual({
            file: 'أول',
            sender_type: 'مطلوب',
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
