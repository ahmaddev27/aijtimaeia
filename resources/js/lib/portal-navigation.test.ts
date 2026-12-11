import { describe, expect, it, vi } from 'vitest';

vi.mock('@/routes/governorate', () => ({ home: () => '/governorate' }));
vi.mock('@/routes/governorate/cases', () => ({ create: () => '/c' }));
vi.mock('@/routes/governorate/cases/import', () => ({ create: () => '/i' }));
vi.mock('@/routes/governorate/letters', () => ({ index: () => '/l' }));
vi.mock('@/routes/governorate/member-requests', () => ({
    index: () => '/m',
}));
vi.mock('@/routes/profile', () => ({ edit: () => '/p' }));

const MAX_LABEL = 8;
const TABS_BEFORE_MORE = 4;

describe('the portal bottom bar', () => {
    it('keeps the labels of the tabs short enough to fit a 390px screen', async () => {
        const { portalNavigationItems } = await import('./portal-navigation');

        for (const item of portalNavigationItems.slice(0, TABS_BEFORE_MORE)) {
            const label = item.shortTitle ?? item.title;

            expect(label.length).toBeLessThanOrEqual(MAX_LABEL);
        }
    });
});
