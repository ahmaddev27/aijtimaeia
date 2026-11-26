import { describe, expect, it } from 'vitest';
import {
    idStatusTone,
    percent,
    progress,
    splitReviews,
    summarize,
} from '@/lib/quality-report';
import type { QualityData, ReviewRow } from '@/lib/quality-report';

const review = (
    value: string,
    open: number,
    resolved: number,
    dismissed: number,
): ReviewRow => ({
    value,
    name: value,
    total: open + resolved + dismissed,
    statuses: [
        { value: 'open', name: 'مفتوحة', total: open, href: null },
        { value: 'resolved', name: 'تمت المعالجة', total: resolved, href: null },
        { value: 'dismissed', name: 'تم التجاهل', total: dismissed, href: null },
    ],
});

const report: QualityData = {
    id_statuses: [
        { value: 'valid', name: 'سليمة', total: 90, href: null },
        { value: 'invalid_checksum', name: 'رقم خاطئ', total: 4, href: null },
        { value: 'invalid_format', name: 'صيغة خاطئة', total: 3, href: null },
        { value: 'missing', name: 'بدون هوية', total: 3, href: null },
    ],
    reviews: [
        review('phone', 2, 5, 1),
        review('name', 7, 0, 0),
        review('address', 0, 0, 0),
        review('birth_date', 0, 0, 0),
    ],
    unlinked: [
        { value: 'governorate', name: 'بلا محافظة', total: 1, href: null },
        { value: 'sector', name: 'بلا قاطع', total: 4, href: null },
        { value: 'region', name: 'بلا منطقة', total: 0, href: null },
        { value: 'org_task', name: 'بلا مهمة', total: 2, href: null },
    ],
};

describe('summarize', () => {
    it('adds the ID statuses that are not valid', () => {
        expect(summarize(report).idAttention).toBe(10);
    });

    it('adds the open items of every type', () => {
        expect(summarize(report).openReviews).toBe(9);
    });

    it('adds resolved and ignored items', () => {
        expect(summarize(report).handledReviews).toBe(6);
    });

    it('adds the unlinked counts', () => {
        expect(summarize(report).unlinked).toBe(7);
    });

    it('counts a status the filter left out as zero', () => {
        const onlyOpen: QualityData = {
            ...report,
            reviews: [
                {
                    ...review('phone', 3, 0, 0),
                    statuses: [
                        { value: 'open', name: 'مفتوحة', total: 3, href: null },
                    ],
                },
            ],
        };

        expect(summarize(onlyOpen)).toMatchObject({
            openReviews: 3,
            handledReviews: 0,
        });
    });
});

describe('splitReviews', () => {
    it('sorts by open items, the largest first', () => {
        const { active } = splitReviews(report.reviews);

        expect(active.map((row) => row.value)).toEqual(['name', 'phone']);
    });

    it('folds the types whose total is zero', () => {
        const { empty } = splitReviews(report.reviews);

        expect(empty.map((row) => row.value)).toEqual([
            'address',
            'birth_date',
        ]);
    });
});

describe('percent and progress', () => {
    it('rounds a share of the whole', () => {
        expect(percent(1, 3)).toBe(33);
    });

    it('is zero when the whole is zero', () => {
        expect(percent(0, 0)).toBe(0);
    });

    it('measures resolved and ignored against the total', () => {
        expect(progress(review('phone', 2, 5, 1))).toBe(75);
        expect(progress(review('name', 7, 0, 0))).toBe(0);
    });
});

describe('idStatusTone', () => {
    it('tones the statuses', () => {
        const [valid, checksum, format] = report.id_statuses;

        expect(idStatusTone(valid)).toBe('good');
        expect(idStatusTone(checksum)).toBe('danger');
        expect(idStatusTone(format)).toBe('warning');
        expect(idStatusTone({ ...format, total: 0 })).toBe('neutral');
    });
});
