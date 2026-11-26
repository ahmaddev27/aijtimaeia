import { Link } from '@inertiajs/react';
import { Amount } from '@/components/amount';
import { ClickableRow, ListTable, Td, Th } from '@/components/list-table';
import { LtrText } from '@/components/ltr-text';
import { MobileList } from '@/components/mobile-list';
import type { PendingRow } from '@/lib/pending';

function RowLink({ row, children }: { row: PendingRow; children: string }) {
    return row.href ? (
        <Link
            href={row.href}
            className="font-medium underline-offset-4 hover:underline"
        >
            {children}
        </Link>
    ) : (
        <span className="font-medium">{children}</span>
    );
}

/** Cards under 768px: the name is the link that opens the study. */
export function PendingCards({ rows }: { rows: PendingRow[] }) {
    return (
        <MobileList
            items={rows}
            renderItem={(row) => (
                <li
                    key={row.id}
                    className="space-y-2 rounded-xl border p-4 text-sm"
                >
                    <p className="text-base font-semibold break-words">
                        <RowLink row={row}>{row.person_name}</RowLink>
                    </p>
                    <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
                        <dt className="text-muted-foreground">رقم الصادر</dt>
                        <dd>
                            <LtrText>{row.number}</LtrText>
                        </dd>
                        <dt className="text-muted-foreground">المبلغ</dt>
                        <dd>
                            <Amount
                                amount={row.amount}
                                currency={row.currency.label}
                            />
                        </dd>
                        <dt className="text-muted-foreground">المحافظة</dt>
                        <dd>{row.governorate ?? '—'}</dd>
                        <dt className="text-muted-foreground">المُنشئ</dt>
                        <dd>{row.creator ?? '—'}</dd>
                        <dt className="text-muted-foreground">التاريخ</dt>
                        <dd>
                            <LtrText>{row.created_on}</LtrText>
                        </dd>
                    </dl>
                </li>
            )}
        />
    );
}

/** A table from 768px up; the whole row opens the study. */
export function PendingTable({ rows }: { rows: PendingRow[] }) {
    return (
        <ListTable>
            <thead>
                <tr>
                    <Th className="w-28">رقم الصادر</Th>
                    <Th className="min-w-56">الاسم</Th>
                    <Th className="w-32 text-end">المبلغ</Th>
                    <Th>المحافظة</Th>
                    <Th className="max-xl:hidden">المُنشئ</Th>
                    <Th>التاريخ</Th>
                </tr>
            </thead>
            <tbody>
                {rows.map((row) => (
                    <ClickableRow key={row.id} href={row.href}>
                        <Td>
                            <LtrText>{row.number}</LtrText>
                        </Td>
                        <Td>
                            <RowLink row={row}>{row.person_name}</RowLink>
                        </Td>
                        <Td className="text-end">
                            <Amount
                                amount={row.amount}
                                currency={row.currency.label}
                            />
                        </Td>
                        <Td>{row.governorate ?? '—'}</Td>
                        <Td className="max-xl:hidden">{row.creator ?? '—'}</Td>
                        <Td>
                            <LtrText>{row.created_on}</LtrText>
                        </Td>
                    </ClickableRow>
                ))}
            </tbody>
        </ListTable>
    );
}
