import type { ColumnDef, Row } from '@tanstack/react-table';
import {
    flexRender,
    getCoreRowModel,
    useReactTable,
} from '@tanstack/react-table';
import type { ReactNode } from 'react';
import { EmptyState } from '@/components/empty-state';
import { ClickableRow, ListTable, Td, Th } from '@/components/list-table';
import { TableSkeleton } from '@/components/skeletons';

type Props<TData> = {
    columns: ColumnDef<TData, unknown>[];
    data: TData[];
    isLoading?: boolean;
    /** «filtered» when filters hide the rows, so the message is «no results», not «no data». */
    emptyKind?: 'none' | 'filtered';
    emptyTitle?: string;
    emptyDescription?: string;
    emptyAction?: ReactNode;
    /** Where a row leads, so the whole row opens its details page. */
    rowHref?: (row: TData) => string | null;
};

function columnTitle<TData>(column: ColumnDef<TData, unknown>): string {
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
    emptyKind,
    emptyTitle,
    emptyDescription,
    emptyAction,
    rowHref,
}: Props<TData>) {
    // TanStack's table object is not memo-safe, so the React compiler skips this component on purpose.
    // eslint-disable-next-line react-hooks/incompatible-library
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
                kind={emptyKind}
                title={emptyTitle}
                description={emptyDescription}
                action={emptyAction}
            />
        );
    }

    return (
        <>
            <ListTable>
                <thead>
                    {table.getHeaderGroups().map((group) => (
                        <tr key={group.id}>
                            {group.headers.map((header) => (
                                <Th key={header.id}>
                                    {header.isPlaceholder
                                        ? null
                                        : flexRender(
                                              header.column.columnDef.header,
                                              header.getContext(),
                                          )}
                                </Th>
                            ))}
                        </tr>
                    ))}
                </thead>
                <tbody>
                    {rows.map((row) => (
                        <ClickableRow
                            key={row.id}
                            href={rowHref?.(row.original) ?? null}
                        >
                            {row.getVisibleCells().map((cell) => (
                                <Td key={cell.id}>
                                    {flexRender(
                                        cell.column.columnDef.cell,
                                        cell.getContext(),
                                    )}
                                </Td>
                            ))}
                        </ClickableRow>
                    ))}
                </tbody>
            </ListTable>
            <div className="space-y-3 md:hidden">
                {rows.map((row) => (
                    <RowCard key={row.id} row={row} />
                ))}
            </div>
        </>
    );
}
