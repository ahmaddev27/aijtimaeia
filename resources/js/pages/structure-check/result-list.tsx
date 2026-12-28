import { ListTable, Td, Th } from '@/components/list-table';
import { LtrText } from '@/components/ltr-text';
import { MobileList } from '@/components/mobile-list';
import type { StructureRow } from '@/lib/structure-check';
import {
    Candidates,
    DataCell,
    IdCell,
    NameCell,
    StatusCell,
} from './row-parts';

const HEADERS = ['السطر', 'الاسم', 'الهوية', 'البيانات التنظيمية', 'النتيجة'];

function ResultRow({ row }: { row: StructureRow }) {
    return (
        <tr className="border-t align-top">
            <Td>
                <LtrText>{row.row}</LtrText>
            </Td>
            <Td>
                <NameCell row={row} />
                <Candidates row={row} />
            </Td>
            <Td>
                <IdCell row={row} />
            </Td>
            <Td>
                <DataCell row={row} />
            </Td>
            <Td>
                <StatusCell row={row} />
            </Td>
        </tr>
    );
}

function ResultCard({ row }: { row: StructureRow }) {
    return (
        <li className="space-y-3 rounded-lg border bg-card p-4 text-card-foreground shadow">
            <div className="flex items-start justify-between gap-3">
                <p className="text-xs text-muted-foreground">
                    السطر <LtrText>{row.row}</LtrText>
                </p>
                <StatusCell row={row} />
            </div>
            <NameCell row={row} />
            <IdCell row={row} />
            <DataCell row={row} />
            <Candidates row={row} />
        </li>
    );
}

/** The rows of one page: a table from md up, cards below it. */
export function ResultList({ rows }: { rows: StructureRow[] }) {
    return (
        <>
            <ListTable>
                <thead>
                    <tr>
                        {HEADERS.map((header) => (
                            <Th key={header}>{header}</Th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row) => (
                        <ResultRow key={row.row} row={row} />
                    ))}
                </tbody>
            </ListTable>
            <MobileList
                items={rows}
                renderItem={(row) => <ResultCard key={row.row} row={row} />}
            />
        </>
    );
}
