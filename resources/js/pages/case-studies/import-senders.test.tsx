// @vitest-environment jsdom
import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import '@/test/dom';
import { ImportSenders } from './import-senders';

afterEach(cleanup);

const SENDERS = [
    { row: 2, name: 'لجنة تجريبية', kind: 'committee' as const },
    { row: 3, name: 'جهة خارجية تجريبية', kind: 'other' as const },
];

describe('ImportSenders', () => {
    it('shows the sender of each row and how it was understood', () => {
        render(<ImportSenders senders={SENDERS} />);

        for (const text of [
            'لجنة تجريبية',
            'جهة خارجية تجريبية',
            'لجنة',
            'جهة أخرى',
        ]) {
            expect(screen.getAllByText(text).length).toBeGreaterThan(0);
        }
    });

    it('counts the rows of each kind', () => {
        render(<ImportSenders senders={SENDERS} />);

        expect(
            screen.getByText(/1 صف بجهة هي لجنة، و1 صف بجهة أخرى/),
        ).toBeTruthy();
    });

    it('shows a governorate sender as a governorate and counts it apart', () => {
        render(
            <ImportSenders
                senders={[
                    ...SENDERS,
                    { row: 4, name: 'السهل', kind: 'governorate' as const },
                ]}
            />,
        );

        expect(screen.getAllByText('محافظة').length).toBeGreaterThan(0);
        expect(
            screen.getByText(
                /1 صف بجهة هي لجنة، و1 صف بجهة هي محافظة، و1 صف بجهة أخرى/,
            ),
        ).toBeTruthy();
    });

    it('renders nothing for a check without senders', () => {
        const { container } = render(<ImportSenders senders={[]} />);

        expect(container.firstChild).toBeNull();
    });
});
