import { describe, expect, it } from 'vitest';
import { hasBreadcrumbTrail } from '@/components/breadcrumbs';

const crumb = (title: string) => ({ title, href: `/${title}` });

describe('hasBreadcrumbTrail', () => {
    it('hides the trail on a list page, where it only repeats the heading', () => {
        expect(hasBreadcrumbTrail([])).toBe(false);
        expect(hasBreadcrumbTrail([crumb('list')])).toBe(false);
    });

    it('shows the trail on a detail, create or edit page', () => {
        const trail = [crumb('list'), crumb('detail')];

        expect(hasBreadcrumbTrail(trail)).toBe(true);
    });
});
