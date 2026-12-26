import { afterEach, describe, expect, it, vi } from 'vitest';
import {
    downloadErrorMessage,
    fetchDownload,
    filenameFromDisposition,
    postDownload,
} from '@/lib/download';

const respond = (init: ResponseInit, body = 'x', redirected = false) => {
    const response = new Response(body, init);

    Object.defineProperty(response, 'redirected', { value: redirected });
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(response));
};

afterEach(() => vi.unstubAllGlobals());

describe('downloadErrorMessage', () => {
    it('names the hourly limit, the permission and the lost session', () => {
        expect(downloadErrorMessage(429)).toContain('حدّ التصدير');
        expect(downloadErrorMessage(403)).toContain('صلاحية');
        expect(downloadErrorMessage(419)).toContain('انتهت جلستك');
        expect(downloadErrorMessage(500)).toContain('تعذّر');
    });
});

describe('filenameFromDisposition', () => {
    it('reads the UTF-8 name first, then the plain one', () => {
        expect(
            filenameFromDisposition(
                `attachment; filename="a.xlsx"; filename*=UTF-8''%D8%AF.xlsx`,
            ),
        ).toBe('د.xlsx');
        expect(filenameFromDisposition('attachment; filename="a.xlsx"')).toBe(
            'a.xlsx',
        );
    });

    it('is null without a header', () => {
        expect(filenameFromDisposition(null)).toBeNull();
    });
});

describe('fetchDownload', () => {
    it('returns the file of an attachment response', async () => {
        respond({
            status: 200,
            headers: { 'Content-Disposition': 'attachment; filename="r.xlsx"' },
        });

        const result = await fetchDownload('/export');

        expect(result.ok).toBe(true);
        expect(result.ok && result.filename).toBe('r.xlsx');
    });

    it('turns a 429 into a message instead of a file', async () => {
        respond({ status: 429 });

        const result = await fetchDownload('/export');

        expect(result).toEqual({
            ok: false,
            message: downloadErrorMessage(429),
        });
    });

    it('hands the confirm address to the page when the password must be confirmed', async () => {
        respond(
            { status: 423 },
            JSON.stringify({ confirm_url: 'http://app.test/user/confirm-password' }),
        );

        const result = await fetchDownload('/export');

        expect(result).toEqual({
            ok: false,
            message: downloadErrorMessage(423),
            confirmUrl: 'http://app.test/user/confirm-password',
        });
    });

    it('does not save a login page that a redirect answered with', async () => {
        respond({ status: 200 }, '<html>', true);

        const result = await fetchDownload('/export');

        expect(result.ok).toBe(false);
    });
});

describe('postDownload', () => {
    const upload = () => {
        vi.stubGlobal('document', { cookie: 'XSRF-TOKEN=abc' });

        return new FormData();
    };

    it('posts the body with the token and returns the file', async () => {
        respond({
            status: 200,
            headers: { 'Content-Disposition': 'attachment; filename="s.xlsx"' },
        });
        const body = upload();

        const result = await postDownload('/export', body);

        expect(result.ok && result.filename).toBe('s.xlsx');
        expect(fetch).toHaveBeenCalledWith(
            '/export',
            expect.objectContaining({
                method: 'POST',
                body,
                headers: expect.objectContaining({ 'X-XSRF-TOKEN': 'abc' }),
            }),
        );
    });

    it('shows the message of a refused field', async () => {
        respond(
            { status: 422 },
            JSON.stringify({ errors: { file: ['تغيّر الملف.'] } }),
        );

        const result = await postDownload('/export', upload());

        expect(result).toEqual({ ok: false, message: 'تغيّر الملف.' });
    });

    it('turns a refusal into a message instead of a file', async () => {
        respond({ status: 429 });

        const result = await postDownload('/export', upload());

        expect(result).toEqual({
            ok: false,
            message: downloadErrorMessage(429),
        });
    });
});
