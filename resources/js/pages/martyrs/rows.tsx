import { Link } from '@inertiajs/react';
import { ClickableRow, ListTable, Td, Th } from '@/components/list-table';
import { LtrText } from '@/components/ltr-text';
import { MobileList } from '@/components/mobile-list';
import { show } from '@/routes/martyrs';
import { IdProblemBadge } from './id-problem';
import { LinkStatusBadge } from './link-status-badge';
import type { MartyrRow } from './types';

const LINK_CLASS =
    'inline-flex min-h-11 min-w-11 items-center font-medium text-primary underline-offset-4 hover:underline';

function Card({ row }: { row: MartyrRow }) {
    return (
        <li className="flex flex-col gap-1 rounded-xl border p-4">
            <div className="flex items-center justify-between gap-2">
                <Link href={show(row.id)} className={LINK_CLASS}>
                    {row.full_name}
                </Link>
                <LinkStatusBadge status={row.link_status} />
            </div>
            <p className="text-sm text-muted-foreground">
                <LtrText>{row.national_id ?? '—'}</LtrText>
                {' · '}
                {row.governorate ?? '—'}
            </p>
            <IdProblemBadge problem={row.id_problem} />
            <p className="text-sm">
                {row.agent_name ?? '—'}{' '}
                <LtrText>{row.agent_phone ?? ''}</LtrText>
            </p>
        </li>
    );
}

function Row({ row }: { row: MartyrRow }) {
    return (
        <ClickableRow href={show.url(row.id)}>
            <Td>
                <Link href={show(row.id)} className={LINK_CLASS}>
                    {row.full_name}
                </Link>
            </Td>
            <Td>
                <LtrText>{row.national_id ?? '—'}</LtrText>
                <IdProblemBadge problem={row.id_problem} />
            </Td>
            <Td>{row.governorate ?? '—'}</Td>
            <Td>{row.rank ?? '—'}</Td>
            <Td>
                <LtrText>{row.martyrdom_date ?? '—'}</LtrText>
            </Td>
            <Td>
                {row.agent_name ?? '—'}
                <br />
                <LtrText>{row.agent_phone ?? ''}</LtrText>
            </Td>
            <Td>
                <LinkStatusBadge status={row.link_status} />
            </Td>
        </ClickableRow>
    );
}

export function MartyrRows({ rows }: { rows: MartyrRow[] }) {
    return (
        <>
            <ListTable>
                <thead>
                    <tr>
                        <Th className="min-w-56">الاسم</Th>
                        <Th>رقم الهوية</Th>
                        <Th>المحافظة</Th>
                        <Th>الصفة</Th>
                        <Th>تاريخ الاستشهاد</Th>
                        <Th>الوكيل</Th>
                        <Th>حالة الرابط</Th>
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row) => (
                        <Row key={row.id} row={row} />
                    ))}
                </tbody>
            </ListTable>
            <MobileList
                items={rows}
                renderItem={(row) => <Card key={row.id} row={row} />}
                className="flex flex-col gap-3"
            />
        </>
    );
}
