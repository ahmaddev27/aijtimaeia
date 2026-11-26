// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { ThemeToggle } from '@/components/theme-toggle';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import '@/test/dom';

function setup() {
    initializeTheme();
    render(
        <TooltipProvider>
            <ThemeToggle />
        </TooltipProvider>,
    );
}

beforeEach(() => {
    localStorage.clear();
    document.documentElement.classList.remove('dark');
});

afterEach(cleanup);

describe('ThemeToggle', () => {
    it('switches to dark, stores the choice, and back to light', () => {
        setup();

        fireEvent.click(screen.getByRole('button', { name: 'الوضع الليلي' }));

        expect(document.documentElement.classList.contains('dark')).toBe(true);
        expect(localStorage.getItem('appearance')).toBe('dark');
        expect(document.cookie).toContain('appearance=dark');

        fireEvent.click(screen.getByRole('button', { name: 'الوضع النهاري' }));

        expect(document.documentElement.classList.contains('dark')).toBe(false);
        expect(localStorage.getItem('appearance')).toBe('light');
    });
});
