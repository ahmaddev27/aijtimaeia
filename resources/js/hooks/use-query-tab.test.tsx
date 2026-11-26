// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { useQueryTab } from '@/hooks/use-query-tab';
import { inertia, resetInertia, setPageProps } from '@/test/inertia';
import '@/test/dom';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);

const KEYS = ['data', 'roles', 'history'] as const;

function Probe() {
    const [tab, select] = useQueryTab(KEYS, 'data');

    return (
        <button type="button" onClick={() => select('roles')}>
            {tab}
        </button>
    );
}

beforeEach(resetInertia);
afterEach(cleanup);

describe('useQueryTab', () => {
    it('opens the tab named in the url, else the fallback', () => {
        setPageProps({}, '/persons/1?tab=history');
        render(<Probe />);
        expect(screen.getByRole('button').textContent).toBe('history');
        cleanup();

        setPageProps({}, '/persons/1?tab=nope');
        render(<Probe />);
        expect(screen.getByRole('button').textContent).toBe('data');
    });

    it('writes the chosen tab into the url through the router, without a request', () => {
        setPageProps({}, '/persons/1?x=1');
        render(<Probe />);

        fireEvent.click(screen.getByRole('button'));

        expect(screen.getByRole('button').textContent).toBe('roles');
        expect(inertia.router.replace).toHaveBeenCalledWith(
            expect.objectContaining({ url: '/persons/1?x=1&tab=roles' }),
        );
        expect(inertia.router.get).not.toHaveBeenCalled();
    });
});
