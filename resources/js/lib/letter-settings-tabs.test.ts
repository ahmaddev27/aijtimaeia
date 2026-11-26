import { describe, expect, it } from 'vitest';
import {
    firstInvalidTab,
    initialLetterTab,
    tabsWithErrors,
} from './letter-settings-tabs';

describe('letter settings tabs', () => {
    it('opens the first tab by default', () => {
        expect(initialLetterTab('', {})).toBe('recipient');
    });

    it('opens the tab named in the URL', () => {
        expect(initialLetterTab('?tab=paper', {})).toBe('paper');
    });

    it('ignores an unknown tab name', () => {
        expect(initialLetterTab('?tab=other', {})).toBe('recipient');
    });

    it('opens the first tab with an error, before the URL tab', () => {
        const errors = { max_pdf_rows: 'x', next_number: 'y' };

        expect(initialLetterTab('?tab=number', errors)).toBe('paper');
    });

    it('maps every field error to its tab', () => {
        const errors = {
            recipient_title: 'a',
            signatory_name: 'b',
            image: 'c',
            next_number: undefined,
        };

        expect([...tabsWithErrors(errors)]).toEqual([
            'recipient',
            'signatory',
            'paper',
        ]);
    });

    it('finds the first invalid tab in display order, for a failed save', () => {
        expect(firstInvalidTab({})).toBeUndefined();
        expect(
            firstInvalidTab({ next_number: 'y', signatory_name: 'x' }),
        ).toBe('signatory');
    });
});
