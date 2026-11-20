import type { ColumnDef, Row } from '@tanstack/react-table';
import {
    flexRender,
    getCoreRowModel,
    useReactTable,
} from '@tanstack/react-table';
import type { ReactNode } from 'react';
import { EmptyState } from '@/components/empty-state';
import { TableSkeleton } from '@/components/skeletons';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

type Props<TData> = {
    columns: ColumnDef<TData, any>[];
    data: TData[];
    isLoading?: boolean;
    emptyTitle?: string;
    emptyDescription?: string;
    emptyAction?: ReactNode;
};

function columnTitle<TData>(column: ColumnDef<TData, any>): string {
    if (typeof column.header === 'string') {
        return column.header;
    }

    return column.meta?.label ?? '';
}

function RowCard<TData>({ row }: { row: Row<TData> }) {
    return (
        <div className="space-y-2 rounded-lg border p-4">
            {row.getVisibleCells().map((cell) => (
                <div
                    key={cell.id}
                    className="flex items-start justify-between gap-3 text-sm"
                >
                    <span className="shrink-0 text-muted-foreground">
                        {columnTitle(cell.column.columnDef)}
                    </span>
                    <span className="min-w-0 text-end break-words">
                        {flexRender(
                            cell.column.columnDef.cell,
                            cell.getContext(),
                        )}
                    </span>
                </div>
            ))}
        </div>
    );
}

/**
 * Presentational wrapper on TanStack Table. Sorting and paging are done on the
 * server, so only the core row model is used. A table from md up, cards below.
 */
export function DataTable<TData>({
    columns,
    data,
    isLoading = false,
    emptyTitle,
    emptyDescription,
    emptyAction,
}: Props<TData>) {
    const table = useReactTable({
        columns,
        data,
        getCoreRowModel: getCoreRowModel(),
    });

    if (isLoading) {
        return <TableSkeleton columns={columns.length} />;
    }

    const rows = table.getRowModel().rows;

    if (rows.length === 0) {
        return (
            <EmptyState
                title={emptyTitle}
                description={emptyDescription}
                action={emptyAction}
            />
        );
    }

    return (
        <>
            <div className="hidden rounded-lg border md:block">
                <Table>
                    <TableHeader>
                        {table.getHeaderGroups().map((group) => (
                            <TableRow key={group.id}>
                                {group.headers.map((header) => (
                                    <TableHead key={header.id}>
                                        {header.isPlaceholder
                                            ? null
                                            : flexRender(
                                                  header.column.columnDef
                                                      .header,
                                                  header.getContext(),
                                              )}
                                    </TableHead>
                                ))}
                            </TableRow>
                        ))}
                    </TableHeader>
                    <TableBody>
                        {rows.map((row) => (
                            <TableRow key={row.id}>
                                {row.getVisibleCells().map((cell) => (
                                    <TableCell key={cell.id}>
                                        {flexRender(
                                            cell.column.columnDef.cell,
                                            cell.getContext(),
                                        )}
                                    </TableCell>
                                ))}
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
            <div className="space-y-3 md:hidden">
                {rows.map((row) => (
                    <RowCard key={row.id} row={row} />
                ))}
            </div>
        </>
    );
}
