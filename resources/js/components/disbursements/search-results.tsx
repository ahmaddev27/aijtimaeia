import { Link } from '@inertiajs/react';
import { Amount } from '@/components/amount';
import { ClickableRow, ListTable, Td, Th } from '@/components/list-table';
import { LtrText } from '@/components/ltr-text';
import { MobileList } from '@/components/mobile-list';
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

/** Cards under 768px: the name is the link that opens the study. */
export function SearchResultCards({ rows }: { rows: SearchRow[] }) {
    return (
        <MobileList
            items={rows}
            renderItem={(row) => (
                <li
                    key={row.id}
                    className="space-y-2 rounded-lg border p-4 text-sm"
                >
                    <p className="text-base font-bold break-words">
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
                            <Amount
                                amount={row.amount}
                                currency={row.currency?.label ?? null}
                            />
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
            )}
        />
    );
}

/** A table from 768px up; the whole row opens the study. */
export function SearchResultTable({ rows }: { rows: SearchRow[] }) {
    return (
        <ListTable>
            <thead>
                <tr>
                    <Th className="w-28">رقم الصادر</Th>
                    <Th className="min-w-56">الاسم</Th>
                    <Th className="w-32 text-end">المبلغ</Th>
                    <Th className="w-28">الحالة</Th>
                    <Th>رقم الهوية</Th>
                    <Th>تاريخ الكتاب</Th>
                </tr>
            </thead>
            <tbody>
                {rows.map((row) => (
                    <ClickableRow key={row.id} href={row.href}>
                        <Td>
                            <LtrText>{row.number}</LtrText>
                        </Td>
                        <Td>
                            <NameLink row={row} />
                        </Td>
                        <Td className="text-end">
                            <Amount
                                amount={row.amount}
                                currency={row.currency?.label ?? null}
                            />
                        </Td>
                        <Td>
                            <StatusBadge
                                status={row.status.value}
                                label={row.status.label}
                            />
                        </Td>
                        <Td>
                            <LtrText>{row.national_id}</LtrText>
                        </Td>
                        <Td>
                            <LtrText>{row.letter_date}</LtrText>
                        </Td>
                    </ClickableRow>
                ))}
            </tbody>
        </ListTable>
    );
}
