import { Deferred, Head, Link, router } from '@inertiajs/react';
import { FileDown, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { AppAlert } from '@/components/app-alert';
import type { PagedHistory } from '@/components/audit-history-list';
import { AuditHistoryList } from '@/components/audit-history-list';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DownloadButton } from '@/components/download-button';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useBusy } from '@/hooks/use-busy';
import AppLayout from '@/layouts/app-layout';
import { dashboard } from '@/routes';
import { destroy, edit, letter, show } from '@/routes/case-studies';
import { show as showPerson } from '@/routes/persons';
import type { BreadcrumbItem } from '@/types';

type Money = { amount: string; currency: string | null; currency_label: string | null };

type Study = {
    id: number;
    number: string;
    date: string | null;
    amount: string;
    currency_label: string;
    status: string;
    status_label: string;
    person_id: number;
    person: Record<string, string | null>;
    task_title: string | null;
    family_size: number;
    housing_type: string;
    housing_condition: string | null;
    rent: Money | null;
    case_description: string;
    recipient: string;
    signatory: string;
    created_by: string | null;
    created_at: string | null;
    disbursement: { at: string | null; by: string | null } | null;
    rejection: { at: string | null; by: string | null; reason: string | null } | null;
};

type Props = {
    study: Study;
    history?: PagedHistory;
    can_print: boolean;
    can_update: boolean;
    can_delete: boolean;
    status: string | null;
};

const PERSON_LABELS: [string, string][] = [
    ['full_name', 'الاسم'],
    ['national_id', 'الهوية'],
    ['id_status', 'حالة الهوية'],
    ['gender', 'الجنس'],
    ['birth_date', 'تاريخ الميلاد'],
    ['marital_status', 'الحالة الاجتماعية'],
    ['phone_primary', 'الجوال'],
    ['governorate', 'المحافظة'],
    ['sector', 'القاطع'],
    ['region', 'المنطقة'],
    ['address', 'العنوان'],
];

function Field({ label, value }: { label: string; value: string | null | undefined }) {
    return (
        <div className="flex flex-col gap-1">
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="font-medium">{value || '—'}</dd>
        </div>
    );
}

export default function CaseStudyShow({
    study,
    history,
    can_print,
    can_update,
    can_delete,
    status,
}: Props) {
    const [confirmDelete, setConfirmDelete] = useState(false);
    const removal = useBusy();
    const pending = study.status === 'pending';
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'الرئيسية', href: dashboard() },
        { title: `دراسة ${study.number}`, href: show(study.id) },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`دراسة الحالة ${study.number}`} />

            <div className="max-w-4xl space-y-6 p-4">
                {status && <AppAlert tone="success">{status}</AppAlert>}

                <PageHeader
                    title={`دراسة الحالة ${study.number}`}
                    description={`تاريخ الكتاب: ${study.date ?? '—'}`}
                    actions={
                        <>
                            <Badge variant="secondary">{study.status_label}</Badge>
                            {can_print && (
                                <DownloadButton
                                    className="min-h-11"
                                    href={letter(study.id).url}
                                >
                                    <FileDown />
                                    تحميل الكتاب PDF
                                </DownloadButton>
                            )}
                        </>
                    }
                />

                <div data-slot="study-actions" className="flex flex-wrap gap-2">
                    {pending && can_update && (
                        <Button asChild variant="outline" className="min-h-11">
                            <Link href={edit(study.id)}>
                                <Pencil />
                                تعديل
                            </Link>
                        </Button>
                    )}
                    {pending && can_delete && (
                        <Button
                            variant="destructive"
                            className="min-h-11"
                            onClick={() => setConfirmDelete(true)}
                        >
                            <Trash2 />
                            حذف
                        </Button>
                    )}
                </div>

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">بيانات الشخص</h2>
                    <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {PERSON_LABELS.map(([key, label]) => (
                            <Field key={key} label={label} value={study.person[key]} />
                        ))}
                        <Field label="المهمة" value={study.task_title} />
                    </dl>
                    <Link
                        href={showPerson(study.person_id)}
                        className="text-sm text-primary underline-offset-4 hover:underline"
                    >
                        فتح صفحة الشخص
                    </Link>
                </section>

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">الأسرة والسكن</h2>
                    <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <Field label="عدد أفراد الأسرة" value={String(study.family_size)} />
                        <Field label="نوع السكن" value={study.housing_type} />
                        <Field label="حالة السكن" value={study.housing_condition} />
                        {study.rent && (
                            <Field
                                label="قيمة الإيجار"
                                value={`${study.rent.amount} ${study.rent.currency_label ?? ''}`}
                            />
                        )}
                    </dl>
                </section>

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">وصف الحالة والمبلغ</h2>
                    <p className="whitespace-pre-line">{study.case_description}</p>
                    <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <Field label="المبلغ" value={`${study.amount} ${study.currency_label}`} />
                        <Field label="المرسل إليه" value={study.recipient} />
                        <Field label="الموقّع" value={study.signatory} />
                        <Field label="أنشأها" value={study.created_by} />
                        <Field label="تاريخ الإنشاء" value={study.created_at} />
                    </dl>
                </section>

                {study.disbursement && (
                    <AppAlert tone="success" title="تم الصرف">
                        {study.disbursement.at} {study.disbursement.by}
                    </AppAlert>
                )}
                {study.rejection && (
                    <AppAlert tone="error" title="مرفوضة">
                        {study.rejection.at} {study.rejection.by}: {study.rejection.reason}
                    </AppAlert>
                )}

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">سجل التعديلات</h2>
                    <Deferred data="history" fallback={<Skeleton className="h-24 w-full" />}>
                        {history && (
                            <AuditHistoryList history={history} prop="history" param="history_page" />
                        )}
                    </Deferred>
                </section>
            </div>
            <ConfirmDialog
                open={confirmDelete}
                onOpenChange={setConfirmDelete}
                onConfirm={() =>
                    router.delete(destroy.url(study.id), removal.handlers)
                }
                processing={removal.busy}
                title="حذف دراسة الحالة"
                description="ستُحذف الدراسة ويبقى رقم الصادر محجوزاً ولا يُعاد استخدامه."
                confirmLabel="حذف"
                destructive
            />
        </AppLayout>
    );
}
