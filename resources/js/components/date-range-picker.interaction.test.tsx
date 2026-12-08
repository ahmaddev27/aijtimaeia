// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { DateRangePicker } from '@/components/date-range-picker';
import '@/test/dom';

// 2026-11-20 is a Friday.
const NOW = new Date('2026-11-20T09:00:00Z');
const matchMedia = window.matchMedia;

beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(NOW);
});

afterEach(() => {
    cleanup();
    vi.useRealTimers();
    window.matchMedia = matchMedia;
});

function setup(from = '', to = '') {
    const onChange = vi.fn();

    render(<DateRangePicker from={from} to={to} onChange={onChange} />);

    return onChange;
}

const open = () => fireEvent.click(screen.getByRole('button', { name: /./ }));
const press = (name: string) =>
    fireEvent.click(screen.getByRole('button', { name }));
const day = (label: string) =>
    screen.getByRole('button', { name: new RegExp(` ${label}`) });

function wideScreen() {
    window.matchMedia = ((query: string) => ({
        matches: true,
        media: query,
        addEventListener: () => {},
        removeEventListener: () => {},
    })) as unknown as typeof window.matchMedia;
}

describe('DateRangePicker trigger', () => {
    it('shows a placeholder, then the chosen range', () => {
        setup();
        expect(screen.getByRole('button').textContent).toBe('اختر الفترة');
        cleanup();

        setup('2026-11-01', '2026-11-30');
        expect(screen.getByRole('button').textContent).toBe(
            '01-11-2026 ← 30-11-2026',
        );
    });
});

describe('DateRangePicker presets', () => {
    const cases: [string, string, string][] = [
        ['اليوم', '2026-11-20', '2026-11-20'],
        ['آخر 7 أيام', '2026-11-14', '2026-11-20'],
        ['هذا الشهر', '2026-11-01', '2026-11-30'],
        ['الشهر الماضي', '2026-10-01', '2026-10-31'],
        ['هذه السنة', '2026-01-01', '2026-12-31'],
    ];

    it.each(cases)('%s applies %s to %s', (label, from, to) => {
        const onChange = setup();

        open();
        press(label);
        press('تطبيق');

        expect(onChange).toHaveBeenCalledWith({ from, to });
        expect(screen.queryByRole('grid')).toBeNull();
    });

    it('does not call back when the range is unchanged', () => {
        const onChange = setup('2026-11-01', '2026-11-30');

        open();
        press('تطبيق');

        expect(onChange).not.toHaveBeenCalled();
    });
});

describe('DateRangePicker calendar and typing', () => {
    it('picks a start and an end day from the calendar', () => {
        const onChange = setup();

        open();
        fireEvent.click(day('3 تشرين الثاني 2026'));
        fireEvent.click(day('9 تشرين الثاني 2026'));
        press('تطبيق');

        expect(onChange).toHaveBeenCalledWith({
            from: '2026-11-03',
            to: '2026-11-09',
        });
    });

    it('shows one month on a phone and two from md', () => {
        setup();
        open();
        expect(screen.getAllByRole('grid')).toHaveLength(1);
        cleanup();

        wideScreen();
        setup();
        open();
        expect(screen.getAllByRole('grid')).toHaveLength(2);
    });

    it('takes the typed «من» and «إلى» dates', () => {
        const onChange = setup();

        open();
        fireEvent.change(screen.getByLabelText('من'), {
            target: { value: '01112026' },
        });
        fireEvent.change(screen.getByLabelText('إلى'), {
            target: { value: '15112026' },
        });
        press('تطبيق');

        expect(onChange).toHaveBeenCalledWith({
            from: '2026-11-01',
            to: '2026-11-15',
        });
    });

    it('refuses a start after the end', () => {
        const onChange = setup('2026-11-20', '2026-11-10');

        open();

        expect(screen.getByRole('alert').textContent).toContain('بعد تاريخ');
        expect(
            (screen.getByRole('button', { name: 'تطبيق' }) as HTMLButtonElement)
                .disabled,
        ).toBe(true);
        expect(onChange).not.toHaveBeenCalled();
    });

    it('clears both dates', () => {
        const onChange = setup('2026-11-01', '2026-11-30');

        open();
        press('مسح');

        expect(onChange).toHaveBeenCalledWith({ from: '', to: '' });
    });

    it('starts the week on Saturday', () => {
        setup();
        open();

        expect(
            screen
                .getAllByRole('columnheader', { hidden: true })[0]
                .getAttribute('aria-label'),
        ).toBe('السبت');
    });
});
