import { describe, expect, it } from 'vitest';
import { resolvePage } from '@/lib/resolve-page';

describe('resolvePage', () => {
    it('loads the default export of the page file', async () => {
        const Page = () => null;
        const pages = {
            './pages/dashboard.tsx': async () => ({ default: Page }),
        };

        await expect(resolvePage(pages, 'dashboard')).resolves.toBe(Page);
    });

    it('rejects for a page outside the given loaders', async () => {
        await expect(resolvePage({}, 'admin/secret')).rejects.toThrow(
            'Page not found: ./pages/admin/secret.tsx',
        );
    });
});
