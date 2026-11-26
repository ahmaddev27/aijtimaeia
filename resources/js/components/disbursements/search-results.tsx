import { Link } from '@inertiajs/react';
import {
    ClickableRow,
    ListTable,
    LtrText,
    Td,
    Th,
} from '@/components/list-table';
import { StatusBadge } from '@/components/status-badge';
import type { SearchRow } from '@/lib/disbursement-search';

function NameLink({ row }: { row: SearchRow }) {
    return (
        <Link
            href={row.href}
            className="font-medium underline-offset-4 hover:underline"
        >
            {row.person_name}
        </Link>
    );
}

function Amount({ row }: { row: SearchRow }) {
    return (
        <LtrText>
            {row.amount} {row.currency.label}
        </LtrText>
    );
}

/** Cards under 768px: the name is the link that opens the study. */
export function SearchResultCards({ rows }: { rows: SearchRow[] }) {
    return (
        <ul className="space-y-3 md:hidden">
            {rows.map((row) => (
                <li
                    key={row.id}
                    className="space-y-2 rounded-lg border p-4 text-sm"
                >
                    <p className="text-base font-semibold break-words">
                        <NameLink row={row} />
                    </p>
                    <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
                        <dt className="text-muted-foreground">رقم الهوية</dt>
                        <dd>
                            <LtrText>{row.national_id}</LtrText>
                        </dd>
                        <dt className="text-muted-foreground">رقم الصادر</dt>
                        <dd>
                            <LtrText>{row.number}</LtrText>
                        </dd>
                        <dt className="text-muted-foreground">تاريخ الكتاب</dt>
                        <dd>
                            <LtrText>{row.letter_date}</LtrText>
                        </dd>
                        <dt className="text-muted-foreground">المبلغ</dt>
                        <dd>
                            <Amount row={row} />
                        </dd>
                        <dt className="text-muted-foreground">الحالة</dt>
                        <dd>
                            <StatusBadge
                                status={row.status.value}
                                label={row.status.label}
                            />
                        </dd>
                    </dl>
                </li>
            ))}
        </ul>
    );
}

/** A table from 768px up; the whole row opens the study. */
export function SearchResultTable({ rows }: { rows: SearchRow[] }) {
    return (
        <ListTable>
            <thead>
                <tr>
                    <Th className="w-1/3">الاسم</Th>
                    <Th>رقم الهوية</Th>
                    <Th>رقم الصادر</Th>
                    <Th>تاريخ الكتاب</Th>
                    <Th>المبلغ</Th>
                    <Th>الحالة</Th>
                </tr>
            </thead>
            <tbody>
                {rows.map((row) => (
                    <ClickableRow key={row.id} href={row.href}>
                        <Td>
                            <NameLink row={row} />
                        </Td>
                        <Td>
                            <LtrText>{row.national_id}</LtrText>
                        </Td>
                        <Td>
                            <LtrText>{row.number}</LtrText>
                        </Td>
                        <Td>
                            <LtrText>{row.letter_date}</LtrText>
                        </Td>
                        <Td>
                            <Amount row={row} />
                        </Td>
                        <Td>
                            <StatusBadge
                                status={row.status.value}
                                label={row.status.label}
                            />
                        </Td>
                    </ClickableRow>
                ))}
            </tbody>
        </ListTable>
    );
}
