// @vitest-environment jsdom
import { cleanup, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { fetchDownload, saveBlob } from '@/lib/download';
import '@/test/dom';
import { WordDownloadButton } from './word-download-button';

vi.mock('@/lib/download', () => ({
    fetchDownload: vi.fn(async () => ({
        ok: true,
        blob: new Blob(),
        filename: '15-2026.docx',
    })),
    saveBlob: vi.fn(),
}));

afterEach(cleanup);

describe('WordDownloadButton', () => {
    it('saves the Word file of its address', async () => {
        render(<WordDownloadButton href="/letters/3/word" />);

        screen.getByRole('button', { name: 'تحميل Word' }).click();

        await waitFor(() => expect(saveBlob).toHaveBeenCalled());
        expect(fetchDownload).toHaveBeenCalledWith('/letters/3/word');
    });
});
