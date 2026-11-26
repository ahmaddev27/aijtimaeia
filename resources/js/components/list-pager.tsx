import { Link } from '@inertiajs/react';
import { ActionIcon } from '@/components/action-icon';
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

/** A pager with no count: «previous» and «next» only, for a page the server cannot count. */
export function PrevNextPager({
    page,
    hasMore,
    onPage,
}: {
    page: number;
    hasMore: boolean;
    onPage: (page: number) => void;
}) {
    return (
        <nav aria-label="الترقيم" className="flex items-center gap-2">
            <Button
                variant="outline"
                size="sm"
                icon={actionIcons.back}
                disabled={page <= 1}
                onClick={() => onPage(page - 1)}
            >
                السابق
            </Button>
            <span className="text-sm text-muted-foreground tabular-nums">
                صفحة <bdi dir="ltr">{page}</bdi>
            </span>
            <Button
                variant="outline"
                size="sm"
                icon={actionIcons.next}
                disabled={!hasMore}
                onClick={() => onPage(page + 1)}
            >
                التالي
            </Button>
        </nav>
    );
}

export type PageLink = { url: string | null };

/** Laravel's first link is "previous" and its last is "next"; the numbered ones in between are skipped. */
export function LinkPager({ links }: { links: PageLink[] }) {
    const previous = links[0];
    const next = links[links.length - 1];

    if (!previous?.url && !next?.url) {
        return null;
    }

    return (
        <nav className="flex gap-2" aria-label="الترقيم">
            {previous?.url && (
                <Button asChild size="sm" variant="outline">
                    <Link href={previous.url}>
                        <ActionIcon name="back" />
                        السابق
                    </Link>
                </Button>
            )}
            {next?.url && (
                <Button asChild size="sm" variant="outline">
                    <Link href={next.url}>
                        <ActionIcon name="next" />
                        التالي
                    </Link>
                </Button>
            )}
        </nav>
    );
}
