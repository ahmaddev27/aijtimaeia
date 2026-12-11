// @vitest-environment jsdom
import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import '@/test/dom';
import { LastLogin } from './last-login';

afterEach(cleanup);

describe('LastLogin', () => {
    it('shows the date and the 12-hour time with ص or م', () => {
        render(<LastLogin value="2026-11-25T18:06:00Z" />);

        expect(screen.getByText('25-11-2026 6:06 م')).toBeTruthy();
    });

    it('shows the morning marker', () => {
        render(<LastLogin value="2026-11-25T09:05:00Z" />);

        expect(screen.getByText('25-11-2026 9:05 ص')).toBeTruthy();
    });

    it('says the account never signed in while the value is empty', () => {
        render(<LastLogin value={null} />);

        expect(screen.getByText('لم يسجل دخول')).toBeTruthy();
    });
});
