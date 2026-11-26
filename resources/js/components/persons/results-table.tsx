import type { ColumnDef } from '@tanstack/react-table';
import {
    flexRender,
    getCoreRowModel,
    useReactTable,
} from '@tanstack/react-table';
import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react';
import { useMemo } from 'react';
import { ClickableRow, ListTable, Td, Th } from '@/components/list-table';
import { cellValue, columnCell } from '@/components/persons/cell-value';
import { PersonNameLink } from '@/components/persons/person-name-link';
import type { ColumnOption, PersonRow } from '@/lib/persons';
import { personLink } from '@/lib/persons';
import { cn } from '@/lib/utils';

type Props = {
    rows: PersonRow[];
    columns: string[];
    options: ColumnOption[];
    sortable: string[];
    sort: string;
    dir: 'asc' | 'desc';
    onSort: (column: string) => void;
};

function SortIcon({ active, dir }: { active: boolean; dir: 'asc' | 'desc' }) {
    if (!active) {
        return <ArrowUpDown className="size-3.5 opacity-50" aria-hidden />;
    }

    return dir === 'asc' ? (
        <ArrowUp className="size-3.5" aria-hidden />
    ) : (
        <ArrowDown className="size-3.5" aria-hidden />
    );
}

/** The full text of a cell that may be cut with an ellipsis. */
const titleOf = (value: unknown): string | undefined => {
    const text = cellValue(value);

    return typeof text === 'string' && text !== '—' ? text : undefined;
};

/** Excel-like table: sticky header, server-side sorting on the allowed columns only. */
export function ResultsTable({
    rows,
    columns,
    options,
    sortable,
    sort,
    dir,
    onSort,
}: Props) {
    const defs = useMemo<ColumnDef<PersonRow>[]>(
        () =>
            columns.map((key) => ({
                id: key,
                accessorFn: (row) => row[key],
                header: options.find((o) => o.key === key)?.label ?? key,
                cell: (info) =>
                    key === 'full_name' ? (
                        <PersonNameLink
                            id={info.row.original.id}
                            name={String(info.getValue() ?? '')}
                        />
                    ) : (
                        columnCell(key, info.getValue())
                    ),
            })),
        [columns, options],
    );
    // TanStack's table object is not memo-safe, so the React compiler skips this component on purpose.
    // eslint-disable-next-line react-hooks/incompatible-library
    const table = useReactTable({
        columns: defs,
        data: rows,
        getCoreRowModel: getCoreRowModel(),
        getRowId: (row) => String(row.id),
    });

    return (
        <ListTable>
            <thead>
                {table.getHeaderGroups().map((group) => (
                    <tr key={group.id} className="border-b">
                        {group.headers.map((header) => {
                            const key = header.column.id;
                            const canSort = sortable.includes(key);

                            return (
                                <Th
                                    key={header.id}
                                    scope="col"
                                    aria-sort={
                                        sort === key
                                            ? dir === 'asc'
                                                ? 'ascending'
                                                : 'descending'
                                            : undefined
                                    }
                                >
                                    {canSort ? (
                                        <button
                                            type="button"
                                            onClick={() => onSort(key)}
                                            className="inline-flex min-h-9 items-center gap-1"
                                        >
                                            {flexRender(
                                                header.column.columnDef.header,
                                                header.getContext(),
                                            )}
                                            <SortIcon
                                                active={sort === key}
                                                dir={dir}
                                            />
                                        </button>
                                    ) : (
                                        flexRender(
                                            header.column.columnDef.header,
                                            header.getContext(),
                                        )
                                    )}
                                </Th>
                            );
                        })}
                    </tr>
                ))}
            </thead>
            <tbody>
                {table.getRowModel().rows.map((row) => (
                    <ClickableRow
                        key={row.id}
                        href={personLink(row.original.id).href}
                    >
                        {row.getVisibleCells().map((cell) => (
                            <Td
                                key={cell.id}
                                title={titleOf(cell.getValue())}
                                className={cn(
                                    cell.column.id === 'full_name'
                                        ? 'max-w-[22rem] min-w-[14rem] truncate'
                                        : 'max-w-[16rem] truncate',
                                )}
                            >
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
    );
}
