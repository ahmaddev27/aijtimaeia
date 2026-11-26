import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { actionIcons } from '@/lib/action-icons';
import { formatNumber } from '@/lib/format';
import { PER_PAGE_OPTIONS } from '@/lib/persons';
import type { Results } from '@/lib/persons';

type Props = {
    results: Results;
    onPage: (page: number) => void;
    onPerPage: (perPage: number) => void;
};

export function PaginationBar({ results, onPage, onPerPage }: Props) {
    return (
        <nav
            aria-label="الترقيم"
            className="flex flex-wrap items-center justify-between gap-3"
        >
            <p className="text-sm text-muted-foreground">
                عدد النتائج: {formatNumber(results.total)}
            </p>
            <div className="flex flex-wrap items-center gap-2">
                <Select
                    value={String(results.per_page)}
                    onValueChange={(value) => onPerPage(Number(value))}
                >
                    <SelectTrigger
                        className="min-h-11 w-32"
                        aria-label="عدد الصفوف في الصفحة"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {PER_PAGE_OPTIONS.map((size) => (
                            <SelectItem key={size} value={String(size)}>
                                {size} صف
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <Button
                    variant="outline"
                    className="min-h-11"
                    icon={actionIcons.back}
                    disabled={results.current_page <= 1}
                    onClick={() => onPage(results.current_page - 1)}
                >
                    السابق
                </Button>
                <span className="text-sm">
                    {results.current_page} / {results.last_page}
                </span>
                <Button
                    variant="outline"
                    className="min-h-11"
                    icon={actionIcons.next}
                    disabled={results.current_page >= results.last_page}
                    onClick={() => onPage(results.current_page + 1)}
                >
                    التالي
                </Button>
            </div>
        </nav>
    );
}
