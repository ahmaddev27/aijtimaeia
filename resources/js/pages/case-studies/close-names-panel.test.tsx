// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import { CloseNamesPanel } from './close-names-panel';

const row = {
    id: 7,
    full_name: 'محمود سالم التجريبي',
    national_id: null,
    phone_primary: null,
    governorate_id: 1,
    relation: 'close' as const,
    relation_label: 'اسم قريب',
};

function setup(status: 'idle' | 'loading' | 'done', rows = [row]) {
    const onChoose = vi.fn();
    render(
        <CloseNamesPanel
            status={status}
            rows={rows}
            error={null}
            governorates={[{ id: 1, name: 'محافظة تجريبية' }]}
            choosing={null}
            onChoose={onChoose}
        />,
    );

    return onChoose;
}

afterEach(cleanup);

describe('close names panel', () => {
    it('lists a close name with its governorate and chooses it', () => {
        const onChoose = setup('done');

        expect(screen.getByText('محافظة تجريبية')).toBeTruthy();
        fireEvent.click(
            screen.getByRole('button', { name: `اختيار ${row.full_name}` }),
        );

        expect(onChoose).toHaveBeenCalledWith(row);
    });

    it('does not choose from the rows of an earlier text', () => {
        const onChoose = setup('loading');

        fireEvent.click(
            screen.getByRole('button', { name: `اختيار ${row.full_name}` }),
        );

        expect(onChoose).not.toHaveBeenCalled();
    });

    it('says when nothing is close', () => {
        setup('done', []);

        expect(screen.getByText(/لا يوجد اسم قريب/)).toBeTruthy();
    });

    it('asks for two words before searching', () => {
        setup('idle', []);

        expect(screen.getByText(/الاسم الأول والثاني/)).toBeTruthy();
    });
});
