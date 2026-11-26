import { ListPager } from '@/components/list-pager';
import { PER_PAGE_OPTIONS } from '@/lib/persons';
import type { Results } from '@/lib/persons';

type Props = {
    results: Results;
    onPage: (page: number) => void;
    onPerPage: (perPage: number) => void;
};

export function PaginationBar({ results, onPage, onPerPage }: Props) {
    return (
        <ListPager
            noun="النتائج"
            total={results.total}
            page={results.current_page}
            lastPage={results.last_page}
            onPage={onPage}
            perPage={results.per_page}
            perPageOptions={PER_PAGE_OPTIONS}
            onPerPage={onPerPage}
        />
    );
}
