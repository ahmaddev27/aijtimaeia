// @vitest-environment jsdom
import {
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
} from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { DatePicker } from '@/components/date-picker';
import { DATE_ERROR } from '@/lib/date-input';
import '@/test/dom';

// 2026-11-20 is a Friday; 2026-11-01 is a Sunday.
const NOW = new Date('2026-11-20T09:00:00Z');

beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(NOW);
});

afterEach(() => {
    cleanup();
    vi.useRealTimers();
});

const field = () =>
    screen.getByPlaceholderText('يوم-شهر-سنة') as HTMLInputElement;
const hidden = (container: HTMLElement) =>
    container.querySelector<HTMLInputElement>('input[type="hidden"]');
const openCalendar = () =>
    fireEvent.click(screen.getByRole('button', { name: 'فتح التقويم' }));
const day = (label: string) =>
    screen.getByRole('button', { name: new RegExp(` ${label}`) });

const isDisabled = (label: string) =>
    (day(label) as HTMLButtonElement).disabled;

describe('DatePicker typing', () => {
    it('formats typed digits and submits Y-m-d under the same name', () => {
        const { container } = render(<DatePicker name="birth_date" />);

        fireEvent.change(field(), { target: { value: '25112026' } });

        expect(field().value).toBe('25-11-2026');
        expect(hidden(container)?.name).toBe('birth_date');
        expect(hidden(container)?.value).toBe('2026-11-25');
    });

    it('explains a date that does not exist', () => {
        render(<DatePicker name="d" />);

        fireEvent.change(field(), { target: { value: '31022026' } });

        expect(screen.getByRole('alert').textContent).toBe(DATE_ERROR);
    });

    it('reports a valid typed date and an emptied field', () => {
        const onValueChange = vi.fn();

        render(<DatePicker onValueChange={onValueChange} />);
        fireEvent.change(field(), { target: { value: '01012000' } });
        fireEvent.change(field(), { target: { value: '' } });

        expect(onValueChange.mock.calls).toEqual([['2000-01-01'], ['']]);
    });
});

describe('DatePicker calendar', () => {
    it('picks a day, fills the field and returns the focus', async () => {
        const onValueChange = vi.fn();
        const { container } = render(
            <DatePicker name="d" onValueChange={onValueChange} />,
        );

        openCalendar();
        fireEvent.click(day('25 نوفمبر 2026'));

        expect(field().value).toBe('25-11-2026');
        expect(hidden(container)?.value).toBe('2026-11-25');
        expect(onValueChange).toHaveBeenCalledWith('2026-11-25');
        expect(screen.queryByRole('grid')).toBeNull();
        await waitFor(() => expect(document.activeElement).toBe(field()));
    });

    it('leaves the focus on a control the user moved to while the calendar was closing', async () => {
        render(
            <>
                <DatePicker name="d" />
                <textarea aria-label="ملاحظة" />
            </>,
        );

        openCalendar();
        fireEvent.click(day('25 نوفمبر 2026'));
        const note = screen.getByRole('textbox', { name: 'ملاحظة' });
        note.focus();

        // The calendar hands the focus back after it unmounts, on a timer.
        await new Promise((resolve) => setTimeout(resolve, 30));
        expect(document.activeElement).toBe(note);
    });

    it('closes on Escape and returns the focus to the field', async () => {
        render(<DatePicker name="d" />);

        openCalendar();
        expect(screen.getByRole('grid')).toBeTruthy();
        fireEvent.keyDown(screen.getByRole('grid'), { key: 'Escape' });

        await waitFor(() => expect(screen.queryByRole('grid')).toBeNull());
        await waitFor(() => expect(document.activeElement).toBe(field()));
    });

    it('opens on the month of the typed date', () => {
        render(<DatePicker defaultValue="2024-03-10" />);

        openCalendar();

        expect(screen.getByRole('grid').getAttribute('aria-label')).toBe(
            'مارس 2024',
        );
    });

    it('disables the days after today for a birth date only', () => {
        const { unmount } = render(<DatePicker notAfterToday />);

        openCalendar();
        expect(isDisabled('21 نوفمبر 2026')).toBe(true);
        expect(isDisabled('20 نوفمبر 2026')).toBe(false);
        unmount();

        render(<DatePicker />);
        openCalendar();
        expect(isDisabled('21 نوفمبر 2026')).toBe(false);
    });

    it('starts the week on Saturday', () => {
        render(<DatePicker />);

        openCalendar();
        const names = screen
            .getAllByRole('columnheader', { hidden: true })
            .map((cell) => cell.getAttribute('aria-label'));

        expect(names[0]).toBe('السبت');
        expect(names[6]).toBe('الجمعة');
    });

    it('offers month and year dropdowns for a birth date decades back', () => {
        render(<DatePicker notAfterToday />);

        openCalendar();

        expect(screen.getByLabelText('الشهر')).toBeTruthy();
        expect(screen.getByLabelText('السنة')).toBeTruthy();
    });

    it('fills today and clears with its two buttons', () => {
        const { container } = render(<DatePicker name="d" />);

        openCalendar();
        fireEvent.click(screen.getByRole('button', { name: 'اليوم' }));
        expect(hidden(container)?.value).toBe('2026-11-20');

        openCalendar();
        fireEvent.click(screen.getByRole('button', { name: 'مسح' }));
        expect(field().value).toBe('');
        expect(hidden(container)?.value).toBe('');
    });
});
