import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { Toaster } from '@/components/toaster';
import {
    TOAST_DURATION_MS,
    nextFlashError,
    nextFlashMessage,
    startDismissTimer,
    toast,
} from '@/hooks/use-toast';

vi.mock('@inertiajs/react', () => ({ usePage: () => ({ props: {} }) }));

const html = () => renderToStaticMarkup(createElement(Toaster));

describe('toast', () => {
    beforeEach(() => {
        toast.clear();
        vi.useFakeTimers();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('renders a success toast as a polite status', () => {
        toast.success('تم الحفظ');

        expect(html()).toContain('role="status"');
        expect(html()).toContain('aria-live="polite"');
        expect(html()).toContain('تم الحفظ');
    });

    it('renders an error toast as an alert', () => {
        toast.error('تعذّر الحفظ');

        expect(html()).toContain('role="alert"');
        expect(html()).toContain('aria-live="assertive"');
    });

    it('has a close button with an Arabic label', () => {
        toast.success('تم');

        expect(html()).toContain('aria-label="إغلاق الإشعار"');
    });

    it('auto-dismisses after five seconds', () => {
        const id = toast.success('تم الحفظ');
        startDismissTimer(id);

        vi.advanceTimersByTime(TOAST_DURATION_MS - 1);
        expect(html()).toContain('تم الحفظ');

        vi.advanceTimersByTime(1);
        expect(html()).not.toContain('تم الحفظ');
    });

    it('does not dismiss when the timer is cancelled (hover or focus)', () => {
        const id = toast.success('تم الحفظ');
        const cancel = startDismissTimer(id);
        cancel();

        vi.advanceTimersByTime(TOAST_DURATION_MS * 2);

        expect(html()).toContain('تم الحفظ');
    });
});

describe('nextFlashError', () => {
    it('returns the error of a flash that was not shown yet', () => {
        expect(nextFlashError({ id: 'a', status: null, error: 'تعذر' }, null)).toBe(
            'تعذر',
        );
    });

    it('ignores a flash without an error or one already shown', () => {
        const flash = { id: 'a', status: null, error: 'تعذر' };

        expect(nextFlashError({ id: 'b', status: 'تم', error: null }, null)).toBeNull();
        expect(nextFlashError(flash, 'a')).toBeNull();
    });

    it('shows an identical error again when the response carries a new id', () => {
        expect(nextFlashError({ id: 'b', status: null, error: 'تعذر' }, 'a')).toBe(
            'تعذر',
        );
    });
});

describe('nextFlashMessage', () => {
    it('returns the status of a flash that was not shown yet', () => {
        expect(nextFlashMessage({ id: 'a', status: 'تم' }, null)).toBe('تم');
    });

    it('does not repeat the same flash id', () => {
        expect(nextFlashMessage({ id: 'a', status: 'تم' }, 'a')).toBeNull();
    });

    it('shows an identical message again when a new response carries it', () => {
        expect(nextFlashMessage({ id: 'b', status: 'تم' }, 'a')).toBe('تم');
    });

    it('ignores empty or missing flashes', () => {
        expect(nextFlashMessage({ id: null, status: null }, null)).toBeNull();
        expect(nextFlashMessage(undefined, null)).toBeNull();
    });
});
