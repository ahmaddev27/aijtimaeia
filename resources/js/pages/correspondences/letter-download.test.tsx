// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type * as DownloadModule from '@/lib/download';
import '@/test/dom';
import { LetterDownload } from './letter-download';

const mocks = vi.hoisted(() => ({
    fetchDownload: vi.fn(),
    saveBlob: vi.fn(),
}));

vi.mock('@/lib/download', async (original) => ({
    ...(await original<typeof DownloadModule>()),
    fetchDownload: mocks.fetchDownload,
    saveBlob: mocks.saveBlob,
}));
vi.mock('@/routes/correspondences', () => ({
    pdf: (id: number) => ({ url: `/correspondences/${id}/pdf` }),
}));

const pointers = (fine: boolean) =>
    vi.stubGlobal(
        'matchMedia',
        vi.fn((query: string) => ({
            matches: query === '(any-pointer: fine)' ? fine : false,
        })),
    );

const file = { ok: true, blob: new Blob(['x']), filename: 'letter.pdf' };

beforeEach(() => mocks.fetchDownload.mockResolvedValue(file));

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
    vi.clearAllMocks();
});

describe('LetterDownload on a touch device', () => {
    it('shows the notice and does not download by itself', () => {
        pointers(false);
        render(<LetterDownload id={7} />);

        expect(
            screen.getByRole('button', { name: 'تحميل الكتاب' }),
        ).toBeTruthy();
        expect(mocks.fetchDownload).not.toHaveBeenCalled();
    });

    it('downloads the letter when the button is tapped', async () => {
        pointers(false);
        render(<LetterDownload id={7} />);

        fireEvent.click(screen.getByRole('button', { name: 'تحميل الكتاب' }));

        await vi.waitFor(() =>
            expect(mocks.saveBlob).toHaveBeenCalledTimes(1),
        );
        expect(mocks.fetchDownload).toHaveBeenCalledWith(
            '/correspondences/7/pdf',
        );
    });

    it('shows nothing when no letter was created', () => {
        pointers(false);
        render(<LetterDownload id={null} />);

        expect(screen.queryByRole('button')).toBeNull();
    });
});

describe('LetterDownload with a fine pointer', () => {
    it('downloads at once and shows no button', async () => {
        pointers(true);
        render(<LetterDownload id={7} />);

        await vi.waitFor(() =>
            expect(mocks.saveBlob).toHaveBeenCalledTimes(1),
        );
        expect(mocks.fetchDownload).toHaveBeenCalledWith(
            '/correspondences/7/pdf',
        );
        expect(screen.queryByRole('button')).toBeNull();
    });
});
