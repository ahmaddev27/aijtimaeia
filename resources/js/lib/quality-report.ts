export type CountRow = {
    value: string;
    name: string;
    total: number;
    href: string | null;
};

export type ReviewRow = {
    value: string;
    name: string;
    total: number;
    statuses: CountRow[];
};

export type QualityData = {
    id_statuses: CountRow[];
    reviews: ReviewRow[];
    unlinked: CountRow[];
};

export type Tone = 'good' | 'warning' | 'danger' | 'neutral';

export type QualitySummary = {
    idAttention: number;
    openReviews: number;
    handledReviews: number;
    unlinked: number;
};

const sum = (rows: { total: number }[]): number =>
    rows.reduce((total, row) => total + row.total, 0);

/** The count of one review status of a type; a status the filter left out counts as 0. */
export function statusTotal(row: ReviewRow, status: string): number {
    return row.statuses.find((item) => item.value === status)?.total ?? 0;
}

function reviewsByStatus(reviews: ReviewRow[], status: string): number {
    return reviews.reduce((total, row) => total + statusTotal(row, status), 0);
}

/** The four numbers of the summary row, taken from the payload as it is. */
export function summarize(report: QualityData): QualitySummary {
    return {
        idAttention: sum(
            report.id_statuses.filter((row) => row.value !== 'valid'),
        ),
        openReviews: reviewsByStatus(report.reviews, 'open'),
        handledReviews:
            reviewsByStatus(report.reviews, 'resolved') +
            reviewsByStatus(report.reviews, 'dismissed'),
        unlinked: sum(report.unlinked),
    };
}

/** Types with items first, the most open ones on top; types without items apart. */
export function splitReviews(reviews: ReviewRow[]): {
    active: ReviewRow[];
    empty: ReviewRow[];
} {
    const byOpen = [...reviews].sort(
        (a, b) =>
            statusTotal(b, 'open') - statusTotal(a, 'open') ||
            b.total - a.total,
    );

    return {
        active: byOpen.filter((row) => row.total > 0),
        empty: byOpen.filter((row) => row.total === 0),
    };
}

/** A whole percentage, 0 when there is nothing to divide by. */
export function percent(part: number, whole: number): number {
    return whole > 0 ? Math.round((part / whole) * 100) : 0;
}

/** Resolved and ignored items as a share of the type's items. */
export function progress(row: ReviewRow): number {
    return percent(
        statusTotal(row, 'resolved') + statusTotal(row, 'dismissed'),
        row.total,
    );
}

/** The tone of an ID status tile: green when valid, red for a wrong number, amber otherwise. */
export function idStatusTone(row: CountRow): Tone {
    if (row.total === 0) {
        return 'neutral';
    }

    if (row.value === 'valid') {
        return 'good';
    }

    return row.value === 'invalid_checksum' ? 'danger' : 'warning';
}
