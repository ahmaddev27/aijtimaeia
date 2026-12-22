import { show } from '@/routes/persons';

export type PersonRow = {
    id: number;
    full_name: string;
    [column: string]: unknown;
};

export type Results = {
    data: PersonRow[];
    total: number;
    current_page: number;
    per_page: number;
    last_page: number;
    hint: string | null;
};

export type ColumnOption = { key: string; label: string; required: boolean };

export type Lookups = {
    governorates: { id: number; name: string }[];
    sectors: { id: number; name: string; governorate_id: number }[];
    regions: { id: number; name: string; sector_id: number }[];
    orgTasks: { id: number; name: string }[];
};

export type FilterValue = string | number | boolean;

/** A filter that holds a number (an id), or undefined when it is not set or holds something else. */
export function numberFilter(
    filters: Record<string, FilterValue>,
    key: string,
): number | undefined {
    const value = filters[key];

    return typeof value === 'number' ? value : undefined;
}

/** A filter that holds a string, or undefined when it is not set or holds something else. */
export function stringFilter(
    filters: Record<string, FilterValue>,
    key: string,
): string | undefined {
    const value = filters[key];

    return typeof value === 'string' ? value : undefined;
}

/** What the page keeps in the URL. Empty values are never sent. */
export type SearchState = {
    q: string;
    filters: Record<string, FilterValue>;
    sort: string;
    dir: 'asc' | 'desc';
    page: number;
    perPage: number;
};

export const PER_PAGE_OPTIONS = [25, 50, 100, 200] as const;

export const DEFAULT_SORT = 'full_name';

export const DEBOUNCE_MS = 300;

/** Query parameters of one search; defaults are left out so the URL stays short. */
export function buildParams(state: SearchState): Record<string, FilterValue> {
    const params: Record<string, FilterValue> = {};
    const text = state.q.trim();

    if (text !== '') {
        params.q = text;
    }

    Object.assign(params, state.filters);

    if (state.sort !== DEFAULT_SORT || state.dir !== 'asc') {
        params.sort = state.sort;
        params.dir = state.dir;
    }

    if (state.page > 1) {
        params.page = state.page;
    }

    if (state.perPage !== PER_PAGE_OPTIONS[0]) {
        params.per_page = state.perPage;
    }

    return params;
}

/** Changing the query, a filter, the sort or the page size starts again at page 1. */
export function withReset(
    state: SearchState,
    change: Partial<SearchState>,
): SearchState {
    return { ...state, page: 1, ...change };
}

/** Next sort: a new column starts ascending, the same column flips direction. */
export function nextSort(
    state: Pick<SearchState, 'sort' | 'dir'>,
    column: string,
): Pick<SearchState, 'sort' | 'dir'> {
    if (state.sort !== column) {
        return { sort: column, dir: 'asc' };
    }

    return { sort: column, dir: state.dir === 'asc' ? 'desc' : 'asc' };
}

const DEPENDANTS: Record<string, string[]> = {
    governorate_id: ['sector_id', 'region_id'],
    sector_id: ['region_id'],
};

/** Filters whose parent changed are dropped: sector depends on governorate, region on sector. */
export function withFilter(
    filters: SearchState['filters'],
    key: string,
    value: FilterValue | null,
): SearchState['filters'] {
    const next = { ...filters };

    for (const child of DEPENDANTS[key] ?? []) {
        delete next[child];
    }

    if (value === null || value === '' || value === false) {
        delete next[key];
    } else {
        next[key] = value;
    }

    return next;
}

/** Link to a person's details page; hovering it prefetches the page (the server ignores prefetch for the view log). */
export function personLink(id: number): {
    href: string;
    prefetch: 'hover';
} {
    return { href: show.url(id), prefetch: 'hover' };
}

/** The search criteria only: an export covers every match, so the sort and the page do not apply. */
export function exportParams(state: SearchState): Record<string, FilterValue> {
    return buildParams({
        ...state,
        sort: DEFAULT_SORT,
        dir: 'asc',
        page: 1,
        perPage: PER_PAGE_OPTIONS[0],
    });
}
