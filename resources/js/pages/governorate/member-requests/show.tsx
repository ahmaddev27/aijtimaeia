import { Head, Link } from '@inertiajs/react';
import { Home, NotebookText, UserRound, Wallet } from 'lucide-react';
import { ActionIcon } from '@/components/action-icon';
import { Amount } from '@/components/amount';
import {
    DetailField,
    DetailGrid,
    DetailSection,
} from '@/components/detail-section';
import { PageContainer } from '@/components/page-container';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { CURRENCY_LABELS, formatDate, formatDateTime } from '@/lib/format';
import { index, show } from '@/routes/governorate/member-requests';
import type { BreadcrumbItem } from '@/types';
import { RequestStatusBadge } from './request-status-badge';
import type { MemberRequestDetail } from './types';

type Props = { memberRequest: MemberRequestDetail };

function PersonBlock({ row }: { row: MemberRequestDetail }) {
    return (
        <DetailSection title="بيانات مقدّم الطلب" icon={UserRound}>
            <DetailGrid>
                <DetailField label="الاسم" value={row.full_name} />
                <DetailField label="الهوية" value={row.national_id} numeric />
                <DetailField label="الجوال" value={row.phone} numeric />
                <DetailField label="المنطقة" value={row.region} />
                <DetailField label="الجنس" value={row.gender_label} />
                <DetailField
                    label="تاريخ الميلاد"
                    value={formatDate(row.birth_date)}
                    numeric
                />
                <DetailField
                    label="الحالة الاجتماعية"
                    value={row.marital_status_label}
                />
                <DetailField label="العنوان" value={row.address} />
                <DetailField label="المهمة" value={row.task_title} />
            </DetailGrid>
        </DetailSection>
    );
}

function HousingBlock({ row }: { row: MemberRequestDetail }) {
    const currency = row.rent_currency && CURRENCY_LABELS[row.rent_currency];

    return (
        <DetailSection title="الأسرة والسكن" icon={Home}>
            <DetailGrid>
                <DetailField
                    label="عدد أفراد الأسرة"
                    value={String(row.family_size)}
                    numeric
                />
                <DetailField label="نوع السكن" value={row.housing_type_label} />
                <DetailField label="حالة السكن" value={row.housing_condition} />
                <DetailField
                    label="قيمة الإيجار"
                    value={
                        row.rent_amount ? (
                            <Amount
                                amount={row.rent_amount}
                                currency={currency}
                            />
                        ) : null
                    }
                />
            </DetailGrid>
        </DetailSection>
    );
}

function StatusBlock({ row }: { row: MemberRequestDetail }) {
    return (
        <DetailSection title="حالة الطلب" icon={Wallet}>
            <DetailGrid>
                <DetailField
                    label="الحالة"
                    value={
                        <RequestStatusBadge
                            status={row.status}
                            label={row.status_label}
                        />
                    }
                />
                <DetailField
                    label="تاريخ الطلب"
                    value={formatDateTime(row.created_at)}
                    numeric
                />
                <DetailField
                    label="تاريخ المراجعة"
                    value={formatDateTime(row.reviewed_at)}
                    numeric
                />
                <DetailField
                    label="سبب الرفض"
                    value={row.rejection_reason}
                    wide
                />
            </DetailGrid>
        </DetailSection>
    );
}

export default function MemberRequestShow({ memberRequest: row }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'طلبات الرابط', href: index() },
        { title: row.full_name, href: show(row.id) },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`طلب ${row.full_name}`} />

            <PageContainer>
                <div className="flex flex-wrap items-center gap-x-3 gap-y-3">
                    <h1 className="text-xl font-bold tracking-tight">
                        طلب {row.full_name}
                    </h1>
                    <RequestStatusBadge
                        status={row.status}
                        label={row.status_label}
                    />
                    <Button
                        asChild
                        variant="outline"
                        className="min-h-11 w-full sm:ms-auto sm:w-auto"
                    >
                        <Link href={index()}>
                            <ActionIcon name="back" />
                            العودة إلى القائمة
                        </Link>
                    </Button>
                </div>

                <div className="grid gap-4 lg:grid-cols-2">
                    <PersonBlock row={row} />
                    <HousingBlock row={row} />
                    <StatusBlock row={row} />
                    <DetailSection
                        title="وصف الحالة"
                        icon={NotebookText}
                        className="lg:col-span-2"
                    >
                        <p className="whitespace-pre-line">
                            {row.case_description ?? '—'}
                        </p>
                    </DetailSection>
                </div>
            </PageContainer>
        </AppLayout>
    );
}
