// @vitest-environment jsdom
import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vitest';
import '@/test/dom';
import IntakeDone from './done';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);

afterEach(cleanup);

it('confirms the receipt inside the letterhead frame', () => {
    render(<IntakeDone letterhead_url="/letterhead" />);

    expect(screen.getByRole('status').textContent).toContain('تم استلام طلبك');
    expect(document.querySelector('img')?.getAttribute('src')).toBe(
        '/letterhead',
    );
});
