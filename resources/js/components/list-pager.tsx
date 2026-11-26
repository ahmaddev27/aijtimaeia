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

type Props = {
    /** «الدراسات», «النتائج»: what the count counts. */
    noun: string;
    total: number;
    page: number;
    lastPage: number;
    onPage: (page: number) => void;
    perPage?: number;
    perPageOptions?: readonly number[];
    onPerPage?: (perPage: number) => void;
};

/** The count on the start side, the page-size select and the pager on the end side. */
export function ListPager({
    noun,
    total,
    page,
    lastPage,
    onPage,
    perPage,
    perPageOptions = [],
    onPerPage,
}: Props) {
    return (
        <nav
            aria-label="الترقيم"
            className="flex flex-wrap items-center justify-between gap-3"
        >
            <p className="text-sm text-muted-foreground">
                عدد {noun}:{' '}
                <bdi dir="ltr" className="tabular-nums">
                    {formatNumber(total)}
                </bdi>
            </p>
            <div className="flex flex-wrap items-center gap-2">
                {onPerPage && perPage !== undefined && (
                    <Select
                        value={String(perPage)}
                        onValueChange={(value) => onPerPage(Number(value))}
                    >
                        <SelectTrigger
                            className="min-h-11 w-32"
                            aria-label="عدد الصفوف في الصفحة"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {perPageOptions.map((size) => (
                                <SelectItem key={size} value={String(size)}>
                                    {size} صف
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                )}
                <Button
                    variant="outline"
                    className="min-h-11"
                    icon={actionIcons.back}
                    disabled={page <= 1}
                    onClick={() => onPage(page - 1)}
                >
                    السابق
                </Button>
                <span className="text-sm tabular-nums">
                    {page} / {lastPage}
                </span>
                <Button
                    variant="outline"
                    className="min-h-11"
                    icon={actionIcons.next}
                    disabled={page >= lastPage}
                    onClick={() => onPage(page + 1)}
                >
                    التالي
                </Button>
            </div>
        </nav>
    );
}
