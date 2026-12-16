import { Link } from '@inertiajs/react';
import { Amount } from '@/components/amount';
import { ListTable, Td, Th } from '@/components/list-table';
import { LtrText } from '@/components/ltr-text';
import { MobileList } from '@/components/mobile-list';
import { Badge } from '@/components/ui/badge';
import type {
    LetterName,
    LetterResult,
} from '@/pages/governorate/letters/types';

export type LetterNameRow = LetterName & {
    /** Only the committee side knows whether the request was already handled. */
    processed?: boolean;
};

type Props = {
    names: LetterNameRow[];
    /** Where a name leads; without it the names are plain text (the governorate's own view). */
    hrefFor?: (name: LetterNameRow) => string;
    /** Where a name's study opens, for a viewer who may open studies; null for a row without one. */
    studyHrefFor?: (name: LetterNameRow) => string | null;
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

const RESULT_VARIANTS = {
    pending: 'warning',
    approved: 'success',
    changed: 'success',
    rejected: 'danger',
} as const;

function ProposedCell({ row }: { row: LetterNameRow }) {
    return row.proposed ? (
        <Amount
            amount={row.proposed.amount}
            currency={row.proposed.currency_label}
        />
    ) : (
        <>—</>
    );
}

function ResultBadge({ result }: { result?: LetterResult | null }) {
    return result ? (
        <Badge variant={RESULT_VARIANTS[result.status]}>{result.label}</Badge>
    ) : (
        <>—</>
    );
}

function StudyLink({ href }: { href?: string | null }) {
    return href ? (
        <Link
            href={href}
            className="inline-flex min-h-11 min-w-11 items-center font-medium text-primary underline-offset-4 hover:underline"
        >
            فتح الدراسة
        </Link>
    ) : (
        <>—</>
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

type CardProps = Pick<Props, 'hrefFor'> & {
    row: LetterNameRow;
    studyHref: string | null;
};

function NameCard({ row, hrefFor, studyHref }: CardProps) {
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
            {row.proposed && (
                <p className="text-sm">
                    المبلغ المقترح: <ProposedCell row={row} />
                </p>
            )}
            {row.result && <ResultBadge result={row.result} />}
            {studyHref && <StudyLink href={studyHref} />}
        </li>
    );
}

/** The names of a letter: a table from md, cards below it. */
export function LetterNames({ names, hrefFor, studyHrefFor }: Props) {
    const showProcessed = names.some((row) => row.processed !== undefined);
    const showProposed = names.some((row) => row.proposed);
    const showResult = names.some((row) => row.result);
    const showStudy = names.some((row) => row.study_id);
    const studyHref = (row: LetterNameRow) => studyHrefFor?.(row) ?? null;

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
                        {showProposed && <Th>المبلغ المقترح</Th>}
                        {showResult && <Th>قرار اللجنة</Th>}
                        {showProcessed && <Th>المعالجة</Th>}
                        {showStudy && <Th>الدراسة</Th>}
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
                            {showProposed && (
                                <Td>
                                    <ProposedCell row={row} />
                                </Td>
                            )}
                            {showResult && (
                                <Td>
                                    <ResultBadge result={row.result} />
                                </Td>
                            )}
                            {showProcessed && (
                                <Td>
                                    <ProcessedBadge row={row} />
                                </Td>
                            )}
                            {showStudy && (
                                <Td>
                                    <StudyLink href={studyHref(row)} />
                                </Td>
                            )}
                        </tr>
                    ))}
                </tbody>
            </ListTable>
            <MobileList
                items={names}
                renderItem={(row) => (
                    <NameCard
                        key={row.request_id}
                        row={row}
                        hrefFor={hrefFor}
                        studyHref={studyHref(row)}
                    />
                )}
                className="flex flex-col gap-3"
            />
        </>
    );
}

/** What the letter proposes in all, one total per currency; nothing for a letter sent without proposals. */
export function ProposedTotalsLine({ totals }: { totals?: string[] }) {
    if (!totals || totals.length === 0) {
        return null;
    }

    return (
        <p className="mt-3 text-sm font-bold">
            مجموع المبلغ المقترح: {totals.join(' - ')}
        </p>
    );
}
