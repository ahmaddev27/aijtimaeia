import { Link } from '@inertiajs/react';
import { ListTable, Td, Th } from '@/components/list-table';
import { LtrText } from '@/components/ltr-text';
import { MobileList } from '@/components/mobile-list';
import { Badge } from '@/components/ui/badge';
import type { LetterName } from '@/pages/governorate/letters/types';

export type LetterNameRow = LetterName & {
    /** Only the committee side knows whether the request was already handled. */
    processed?: boolean;
};

type Props = {
    names: LetterNameRow[];
    /** Where a name leads; without it the names are plain text (the governorate's own view). */
    hrefFor?: (name: LetterNameRow) => string;
};

const dash = (value: string | null) => value ?? '—';

function NameCell({ row, hrefFor }: { row: LetterNameRow } & Pick<Props, 'hrefFor'>) {
    if (!hrefFor) {
        return <>{row.name}</>;
    }

    return (
        <Link
            href={hrefFor(row)}
            className="inline-flex min-h-11 min-w-11 items-center font-medium text-primary underline-offset-4 hover:underline"
        >
            {row.name}
        </Link>
    );
}

function ProcessedBadge({ row }: { row: LetterNameRow }) {
    if (row.processed === undefined) {
        return null;
    }

    return (
        <Badge variant={row.processed ? 'success' : 'warning'}>
            {row.processed ? 'تمت المعالجة' : 'بانتظار المعالجة'}
        </Badge>
    );
}

function NameCard({ row, hrefFor }: { row: LetterNameRow } & Pick<Props, 'hrefFor'>) {
    return (
        <li className="flex flex-col gap-2 rounded-xl border p-4">
            <div className="flex items-center justify-between gap-2">
                <span className="font-bold">
                    <LtrText>{String(row.serial)}</LtrText> .{' '}
                    <NameCell row={row} hrefFor={hrefFor} />
                </span>
                <ProcessedBadge row={row} />
            </div>
            <div className="flex flex-wrap justify-between gap-2 text-sm text-muted-foreground">
                <LtrText>{dash(row.national_id)}</LtrText>
                <LtrText>{dash(row.phone)}</LtrText>
            </div>
            <span className="text-sm">{dash(row.region)}</span>
            {row.summary && <p className="text-sm">{row.summary}</p>}
        </li>
    );
}

/** The names of a letter: a table from md, cards below it. */
export function LetterNames({ names, hrefFor }: Props) {
    const showProcessed = names.some((row) => row.processed !== undefined);

    return (
        <>
            <ListTable>
                <thead>
                    <tr>
                        <Th className="w-14">الرقم</Th>
                        <Th className="min-w-48">الاسم</Th>
                        <Th>الهوية</Th>
                        <Th>الجوال</Th>
                        <Th>المنطقة</Th>
                        <Th className="min-w-56">ملخص الحالة</Th>
                        {showProcessed && <Th>المعالجة</Th>}
                    </tr>
                </thead>
                <tbody>
                    {names.map((row) => (
                        <tr key={row.request_id} className="border-t">
                            <Td>
                                <LtrText>{String(row.serial)}</LtrText>
                            </Td>
                            <Td>
                                <NameCell row={row} hrefFor={hrefFor} />
                            </Td>
                            <Td>
                                <LtrText>{dash(row.national_id)}</LtrText>
                            </Td>
                            <Td>
                                <LtrText>{dash(row.phone)}</LtrText>
                            </Td>
                            <Td>{dash(row.region)}</Td>
                            <Td>{dash(row.summary)}</Td>
                            {showProcessed && (
                                <Td>
                                    <ProcessedBadge row={row} />
                                </Td>
                            )}
                        </tr>
                    ))}
                </tbody>
            </ListTable>
            <MobileList
                items={names}
                renderItem={(row) => (
                    <NameCard key={row.request_id} row={row} hrefFor={hrefFor} />
                )}
                className="flex flex-col gap-3"
            />
        </>
    );
}
