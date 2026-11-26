import { Link } from '@inertiajs/react';
import {
    ClickableRow,
    ListTable,
    LtrText,
    Td,
    Th,
} from '@/components/list-table';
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

function Amount({ row }: { row: PendingRow }) {
    return (
        <LtrText>
            {row.amount} {row.currency.label}
        </LtrText>
    );
}

/** Cards under 768px: the name is the link that opens the study. */
export function PendingCards({ rows }: { rows: PendingRow[] }) {
    return (
        <ul className="space-y-3 md:hidden">
            {rows.map((row) => (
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
                            <Amount row={row} />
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
            ))}
        </ul>
    );
}

/** A table from 768px up; the whole row opens the study. */
export function PendingTable({ rows }: { rows: PendingRow[] }) {
    return (
        <ListTable>
            <thead>
                <tr>
                    <Th>رقم الصادر</Th>
                    <Th className="w-1/3">الاسم</Th>
                    <Th>المبلغ</Th>
                    <Th>المحافظة</Th>
                    <Th>المُنشئ</Th>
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
                        <Td>
                            <Amount row={row} />
                        </Td>
                        <Td>{row.governorate ?? '—'}</Td>
                        <Td>{row.creator ?? '—'}</Td>
                        <Td>
                            <LtrText>{row.created_on}</LtrText>
                        </Td>
                    </ClickableRow>
                ))}
            </tbody>
        </ListTable>
    );
}
