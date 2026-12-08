import { Head, Link } from '@inertiajs/react';
import { ListOrdered } from 'lucide-react';
import { AppAlert } from '@/components/app-alert';
import {
    DetailField,
    DetailGrid,
    DetailSection,
} from '@/components/detail-section';
import { DownloadButton } from '@/components/download-button';
import { ListTable, Td, Th } from '@/components/list-table';
import { LtrText } from '@/components/ltr-text';
import { MobileList } from '@/components/mobile-list';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { dashboard } from '@/routes';
import { excel, index, pdf, show } from '@/routes/external-case-batches';
import { show as showCase } from '@/routes/external-cases';
import type { BreadcrumbItem } from '@/types';
import { Totals } from './totals';
import type { BatchHeader } from './types';

type CaseRow = {
    serial: number;
    id: number;
    person_name: string | null;
    national_id: string | null;
    family_size: number;
    amount_text: string;
    outgoing: string;
};

type Props = {
    batch: BatchHeader;
    cases: CaseRow[];
    can: { print: boolean; export: boolean };
    status: string | null;
};

function CaseCard({ row }: { row: CaseRow }) {
    return (
        <li className="flex flex-col gap-1 rounded-xl border p-4">
            <Link
                href={showCase(row.id)}
                className="inline-flex min-h-11 items-center font-bold text-primary underline-offset-4 hover:underline"
            >
                {row.serial}. {row.person_name ?? '—'}
            </Link>
            <div className="flex flex-wrap justify-between gap-2 text-sm text-muted-foreground">
                <LtrText>{row.national_id ?? '—'}</LtrText>
                <span>
                    عدد الأفراد: <LtrText>{String(row.family_size)}</LtrText>
                </span>
            </div>
            <div className="flex flex-wrap justify-between gap-2 text-sm">
                <span>{row.amount_text}</span>
                <LtrText>{row.outgoing}</LtrText>
            </div>
        </li>
    );
}

export default function ExternalCaseBatchShow({
    batch,
    cases,
    can,
    status,
}: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'الرئيسية', href: dashboard() },
        { title: 'كشوف الحالات الإنسانية', href: index() },
        { title: `كشف ${batch.number}`, href: show(batch.id) },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`كشف ${batch.number}`} />
            <PageContainer>
                {status && <AppAlert tone="success">{status}</AppAlert>}

                <PageHeader
                    title={`كشف ${batch.number}`}
                    actions={
                        <>
                            {can.print && (
                                <DownloadButton
                                    href={pdf.url(batch.id)}
                                    newTab
                                    variant="outline"
                                    icon={actionIcons.print}
                                    className="min-h-11"
                                >
                                    طباعة PDF
                                </DownloadButton>
                            )}
                            {can.export && (
                                <DownloadButton
                                    href={excel.url(batch.id)}
                                    variant="outline"
                                    icon={actionIcons.exportExcel}
                                    className="min-h-11"
                                >
                                    تصدير Excel
                                </DownloadButton>
                            )}
                        </>
                    }
                />

                <DetailSection title="بيانات الكشف" icon={ListOrdered}>
                    <DetailGrid>
                        <DetailField
                            label="رقم الكشف"
                            value={batch.number}
                            numeric
                        />
                        <DetailField
                            label="المحافظة"
                            value={batch.governorate}
                        />
                        <DetailField label="أنشأه" value={batch.created_by} />
                        <DetailField
                            label="تاريخ الإنشاء"
                            value={batch.created_at}
                            numeric
                        />
                        <DetailField
                            label="عدد الحالات"
                            value={String(batch.cases_count)}
                            numeric
                        />
                        <DetailField
                            label="المجموع"
                            value={<Totals totals={batch.totals} />}
                        />
                    </DetailGrid>
                </DetailSection>

                <ListTable>
                    <thead>
                        <tr>
                            <Th className="w-12">م</Th>
                            <Th className="min-w-56">الاسم</Th>
                            <Th>رقم الهوية</Th>
                            <Th>عدد الأفراد</Th>
                            <Th>المبلغ</Th>
                            <Th>رقم الصادر</Th>
                        </tr>
                    </thead>
                    <tbody>
                        {cases.map((row) => (
                            <tr key={row.id}>
                                <Td>{row.serial}</Td>
                                <Td>
                                    <Link
                                        href={showCase(row.id)}
                                        className="inline-flex min-h-11 items-center text-primary underline-offset-4 hover:underline"
                                    >
                                        {row.person_name ?? '—'}
                                    </Link>
                                </Td>
                                <Td>
                                    <LtrText>{row.national_id ?? '—'}</LtrText>
                                </Td>
                                <Td>
                                    <LtrText>{String(row.family_size)}</LtrText>
                                </Td>
                                <Td>{row.amount_text}</Td>
                                <Td>
                                    <LtrText>{row.outgoing}</LtrText>
                                </Td>
                            </tr>
                        ))}
                    </tbody>
                </ListTable>
                <MobileList
                    items={cases}
                    renderItem={(row) => <CaseCard key={row.id} row={row} />}
                    className="flex flex-col gap-3"
                />
            </PageContainer>
        </AppLayout>
    );
}
