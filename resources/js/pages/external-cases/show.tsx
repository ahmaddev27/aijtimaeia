import { Head, Link, router } from '@inertiajs/react';
import {
    FileText,
    History,
    Home,
    NotebookText,
    UserRound,
    Wallet,
} from 'lucide-react';
import { useState } from 'react';
import { ActionIcon } from '@/components/action-icon';
import { Amount } from '@/components/amount';
import { AppAlert } from '@/components/app-alert';
import { ConfirmDialog } from '@/components/confirm-dialog';
import {
    DetailField,
    DetailGrid,
    DetailSection,
} from '@/components/detail-section';
import { PageContainer } from '@/components/page-container';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { useBusy } from '@/hooks/use-busy';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { dashboard } from '@/routes';
import { show as showBatch } from '@/routes/external-case-batches';
import { destroy, edit, index, letter, show } from '@/routes/external-cases';
import type { BreadcrumbItem } from '@/types';
import { DecisionSection } from './decision-section';
import { PreviousCaseList } from './previous-cases';
import type { PreviousCase, StatusValue } from './types';

type Detail = {
    id: number;
    number: string;
    status: StatusValue;
    letter_date: string | null;
    person: Record<string, string | null>;
    family_size: number;
    housing_type: string | null;
    housing_condition: string | null;
    rent: {
        amount: string | null;
        currency: string | null;
        currency_label: string | null;
    } | null;
    case_description: string;
    amount: string | null;
    currency: string | null;
    currency_label: string | null;
    signatory: string | null;
    created_by: string | null;
    created_at: string | null;
    batch: { id: number; number: string } | null;
    review: {
        at: string | null;
        by: string | null;
        note: string | null;
    } | null;
    disbursement: { at: string | null; by: string | null } | null;
    rejection: {
        at: string | null;
        by: string | null;
        reason: string | null;
    } | null;
};

type Props = {
    case: Detail;
    previous_cases: PreviousCase[];
    can: {
        update: boolean;
        delete: boolean;
        print: boolean;
        review: boolean;
    };
    status: string | null;
};

const PERSON_FIELDS: [string, string, boolean][] = [
    ['full_name', 'الاسم', false],
    ['national_id', 'الهوية', true],
    ['id_status', 'حالة الهوية', false],
    ['gender', 'الجنس', false],
    ['birth_date', 'تاريخ الميلاد', true],
    ['marital_status', 'الحالة الاجتماعية', false],
    ['phone', 'الجوال', true],
    ['governorate', 'المحافظة', false],
    ['address', 'العنوان', false],
];

function PersonBlock({ row }: { row: Detail }) {
    return (
        <DetailSection title="بيانات الشخص" icon={UserRound}>
            <DetailGrid>
                {PERSON_FIELDS.map(([key, label, numeric]) => (
                    <DetailField
                        key={key}
                        label={label}
                        value={row.person[key]}
                        numeric={numeric}
                    />
                ))}
            </DetailGrid>
        </DetailSection>
    );
}

function LetterBlock({ row }: { row: Detail }) {
    return (
        <DetailSection title="الكتاب" icon={FileText}>
            <DetailGrid>
                <DetailField label="رقم الصادر" value={row.number} numeric />
                <DetailField label="التاريخ" value={row.letter_date} numeric />
                <DetailField label="الموقّع" value={row.signatory} />
                <DetailField label="أنشأها" value={row.created_by} />
                <DetailField
                    label="تاريخ الإنشاء"
                    value={row.created_at}
                    numeric
                />
            </DetailGrid>
        </DetailSection>
    );
}

function FamilyBlock({ row }: { row: Detail }) {
    return (
        <DetailSection title="الأسرة والسكن" icon={Home}>
            <DetailGrid>
                <DetailField
                    label="عدد أفراد الأسرة"
                    value={String(row.family_size)}
                    numeric
                />
                <DetailField label="نوع السكن" value={row.housing_type} />
                <DetailField label="حالة السكن" value={row.housing_condition} />
                {row.rent && (
                    <DetailField
                        label="قيمة الإيجار"
                        value={
                            <Amount
                                amount={row.rent.amount}
                                currency={row.rent.currency_label}
                            />
                        }
                    />
                )}
            </DetailGrid>
        </DetailSection>
    );
}

function Outcome({ row }: { row: Detail }) {
    const disbursed = row.disbursement !== null;
    const outcome = row.disbursement ?? row.rejection;

    return (
        <>
            {row.review && (
                <>
                    <DetailField
                        label="تاريخ المراجعة"
                        value={row.review.at}
                        numeric
                    />
                    <DetailField label="راجعها" value={row.review.by} />
                    <DetailField
                        label="ملاحظة المراجعة"
                        value={row.review.note}
                        wide
                    />
                </>
            )}
            {outcome && (
                <>
                    <DetailField
                        label={disbursed ? 'تاريخ الصرف' : 'تاريخ الرفض'}
                        value={outcome.at}
                        numeric
                    />
                    <DetailField
                        label={
                            disbursed ? 'تم الصرف بواسطة' : 'تم الرفض بواسطة'
                        }
                        value={outcome.by}
                    />
                </>
            )}
            {row.rejection && (
                <DetailField
                    label="سبب الرفض"
                    value={row.rejection.reason}
                    wide
                />
            )}
        </>
    );
}

function AmountBlock({ row }: { row: Detail }) {
    return (
        <DetailSection title="المبلغ والحالة" icon={Wallet}>
            <DetailGrid>
                <DetailField
                    label="المبلغ"
                    value={
                        <Amount
                            amount={row.amount}
                            currency={row.currency_label}
                        />
                    }
                />
                <DetailField
                    label="الحالة"
                    value={
                        <StatusBadge
                            status={row.status.value}
                            label={row.status.label}
                        />
                    }
                />
                {row.batch && (
                    <DetailField
                        label="الكشف"
                        value={
                            <Link
                                href={showBatch(row.batch.id)}
                                className="text-primary underline-offset-4 hover:underline"
                            >
                                <bdi dir="ltr" className="tabular-nums">
                                    {row.batch.number}
                                </bdi>
                            </Link>
                        }
                    />
                )}
                <Outcome row={row} />
            </DetailGrid>
        </DetailSection>
    );
}

export default function ExternalCaseShow({
    case: row,
    previous_cases,
    can,
    status,
}: Props) {
    const [confirmDelete, setConfirmDelete] = useState(false);
    const removal = useBusy();
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'الرئيسية', href: dashboard() },
        { title: 'حالات خارج الهيكل', href: index() },
        { title: `حالة ${row.number}`, href: show(row.id) },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`حالة خارج الهيكل ${row.number}`} />

            <PageContainer>
                {status && <AppAlert tone="success">{status}</AppAlert>}

                <div className="flex flex-wrap items-center gap-x-3 gap-y-3">
                    <h1 className="text-xl font-bold tracking-tight">
                        حالة خارج الهيكل{' '}
                        <bdi dir="ltr" className="tabular-nums">
                            {row.number}
                        </bdi>
                    </h1>
                    <StatusBadge
                        status={row.status.value}
                        label={row.status.label}
                    />
                    <div className="flex w-full flex-wrap gap-2 sm:ms-auto sm:w-auto">
                        {can.print && (
                            <Button
                                asChild
                                variant="outline"
                                className="min-h-11"
                            >
                                <a
                                    href={letter(row.id).url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    <ActionIcon name="print" />
                                    طباعة الكتاب
                                </a>
                            </Button>
                        )}
                        {can.update && (
                            <Button
                                asChild
                                variant="outline"
                                className="min-h-11"
                            >
                                <Link href={edit(row.id)}>
                                    <ActionIcon name="edit" />
                                    تعديل
                                </Link>
                            </Button>
                        )}
                        {can.delete && (
                            <Button
                                variant="soft-destructive"
                                className="min-h-11"
                                icon={actionIcons.delete}
                                onClick={() => setConfirmDelete(true)}
                            >
                                حذف
                            </Button>
                        )}
                    </div>
                </div>

                <div className="grid gap-4 lg:grid-cols-2">
                    <PersonBlock row={row} />
                    <LetterBlock row={row} />
                    <FamilyBlock row={row} />
                    <AmountBlock row={row} />
                    {can.review && (
                        <DecisionSection
                            id={row.id}
                            status={row.status.value}
                            note={row.review?.note ?? null}
                        />
                    )}
                    <DetailSection
                        title="وصف الحالة"
                        icon={NotebookText}
                        className="lg:col-span-2"
                    >
                        <p className="whitespace-pre-line">
                            {row.case_description}
                        </p>
                    </DetailSection>
                    <DetailSection
                        title="الحالات السابقة"
                        icon={History}
                        className="lg:col-span-2"
                    >
                        {previous_cases.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                لا توجد حالات سابقة.
                            </p>
                        ) : (
                            <PreviousCaseList cases={previous_cases} />
                        )}
                    </DetailSection>
                </div>
            </PageContainer>
            <ConfirmDialog
                open={confirmDelete}
                onOpenChange={setConfirmDelete}
                onConfirm={() =>
                    router.delete(destroy.url(row.id), removal.handlers)
                }
                processing={removal.busy}
                title="حذف الحالة"
                description="ستُحذف الحالة ويبقى رقم الصادر محجوزاً ولا يُعاد استخدامه."
                confirmLabel="حذف"
                destructive
            />
        </AppLayout>
    );
}
