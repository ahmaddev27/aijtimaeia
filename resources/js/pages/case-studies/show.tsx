import { Head, Link } from '@inertiajs/react';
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
import {
    DetailField,
    DetailGrid,
    DetailSection,
} from '@/components/detail-section';
import { DownloadButton } from '@/components/download-button';
import { LtrText } from '@/components/ltr-text';
import { PageContainer } from '@/components/page-container';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { dashboard } from '@/routes';
import { edit, letter, show } from '@/routes/case-studies';
import { show as showPerson } from '@/routes/persons';
import type { BreadcrumbItem } from '@/types';
import type { CardBudget } from '../disbursements/budget-warning';
import { CorrespondenceButton } from './correspondence-button';
import type { StudyCorrespondence } from './correspondence-button';
import { DeleteStudyDialog } from './delete-study-dialog';
import { RepeatButton } from './repeat-button';
import type { StudyRepeat } from './repeat-button';
import { ReplacePersonButton } from './replace-person-button';

type Money = {
    amount: string | null;
    currency: string | null;
    currency_label: string | null;
};

type PreviousLetter = {
    id: number;
    number: string;
    date: string | null;
    amount: string | null;
    currency_label: string | null;
    status: string;
    status_label: string;
};

type Study = {
    id: number;
    number: string;
    date: string | null;
    amount: string | null;
    currency: string | null;
    currency_label: string | null;
    /** What the governorate proposed in its letter (#373); null when the study came without one. */
    proposed: { amount: string; currency: string; currency_label: string } | null;
    status: string;
    status_label: string;
    person_id: number;
    person: Record<string, string | null>;
    task_title: string | null;
    sender: string | null;
    /** Empty on a study that came from the Excel import. */
    family_size: number | null;
    housing_type: string | null;
    housing_condition: string | null;
    rent: Money | null;
    case_description: string | null;
    signatory: string;
    created_by: string | null;
    created_at: string | null;
    /** `at` is a day; `line` is the name of the «البند» it is charged to. */
    disbursement: {
        at: string | null;
        by: string | null;
        line: string | null;
    } | null;
    rejection: {
        at: string | null;
        by: string | null;
        reason: string | null;
    } | null;
    previous_letters: PreviousLetter[];
};

type Props = {
    study: Study;
    can_print: boolean;
    correspondence: StudyCorrespondence | null;
    repeat: StudyRepeat | null;
    repeat_budget?: CardBudget | null;
    can_update: boolean;
    can_replace_disbursed: boolean;
    can_delete: boolean;
    can_delete_disbursed: boolean;
    status: string | null;
};

const PERSON_FIELDS: [string, string, boolean][] = [
    ['full_name', 'الاسم', false],
    ['national_id', 'الهوية', true],
    ['id_status', 'حالة الهوية', false],
    ['gender', 'الجنس', false],
    ['birth_date', 'تاريخ الميلاد', true],
    ['marital_status', 'الحالة الاجتماعية', false],
    ['phone_primary', 'الجوال', true],
    ['governorate', 'المحافظة', false],
    ['sector', 'القاطع', false],
    ['region', 'المنطقة', false],
    ['address', 'العنوان', false],
];

function PersonSection({ study }: { study: Study }) {
    return (
        <DetailSection title="بيانات الشخص" icon={UserRound}>
            <DetailGrid>
                {PERSON_FIELDS.map(([key, label, numeric]) => (
                    <DetailField
                        key={key}
                        label={label}
                        value={study.person[key]}
                        numeric={numeric}
                    />
                ))}
                <DetailField label="المهمة" value={study.task_title} />
            </DetailGrid>
            <Link
                href={showPerson(study.person_id)}
                className="mt-4 inline-flex min-h-11 items-center text-sm text-primary underline-offset-4 hover:underline"
            >
                فتح صفحة الشخص
            </Link>
        </DetailSection>
    );
}

function LetterSection({ study }: { study: Study }) {
    return (
        <DetailSection title="الكتاب" icon={FileText}>
            <DetailGrid>
                <DetailField label="رقم الصادر" value={study.number} numeric />
                <DetailField label="التاريخ" value={study.date} numeric />
                <DetailField label="الجهة المرسلة" value={study.sender} />
                <DetailField label="الموقّع" value={study.signatory} />
                <DetailField label="أنشأها" value={study.created_by} />
                <DetailField
                    label="تاريخ الإنشاء"
                    value={study.created_at}
                    numeric
                />
            </DetailGrid>
        </DetailSection>
    );
}

function FamilySection({ study }: { study: Study }) {
    const rent = study.rent
        ? `${study.rent.amount} ${study.rent.currency_label ?? ''}`
        : null;

    return (
        <DetailSection title="الأسرة والسكن" icon={Home}>
            <DetailGrid>
                <DetailField
                    label="عدد أفراد الأسرة"
                    value={
                        study.family_size === null
                            ? null
                            : String(study.family_size)
                    }
                    numeric
                />
                <DetailField label="نوع السكن" value={study.housing_type} />
                <DetailField
                    label="حالة السكن"
                    value={study.housing_condition}
                />
                {study.rent && (
                    <DetailField label="قيمة الإيجار" value={rent} numeric />
                )}
            </DetailGrid>
        </DetailSection>
    );
}

function AmountSection({ study }: { study: Study }) {
    const outcome = study.disbursement ?? study.rejection;

    return (
        <DetailSection title="المبلغ والحالة" icon={Wallet}>
            <DetailGrid>
                <DetailField
                    label="المبلغ"
                    value={
                        <Amount
                            amount={study.amount}
                            currency={study.currency_label}
                        />
                    }
                />
                {study.disbursement && (
                    <DetailField label="البند" value={study.disbursement.line} />
                )}
                <DetailField
                    label="الحالة"
                    value={
                        <StatusBadge
                            status={study.status}
                            label={study.status_label}
                        />
                    }
                />
                {study.proposed && (
                    <DetailField
                        label="المبلغ المقترح من المحافظة"
                        value={
                            <Amount
                                amount={study.proposed.amount}
                                currency={study.proposed.currency_label}
                            />
                        }
                    />
                )}
                {outcome && (
                    <>
                        <DetailField
                            label={
                                study.disbursement
                                    ? 'تاريخ الصرف'
                                    : 'تاريخ الرفض'
                            }
                            value={outcome.at}
                            numeric
                        />
                        <DetailField
                            label={
                                study.disbursement
                                    ? 'تم الصرف بواسطة'
                                    : 'تم الرفض بواسطة'
                            }
                            value={outcome.by}
                        />
                    </>
                )}
                {study.rejection && (
                    <DetailField
                        label="سبب الرفض"
                        value={study.rejection.reason}
                        wide
                    />
                )}
            </DetailGrid>
        </DetailSection>
    );
}

function PreviousLetters({ letters }: { letters: PreviousLetter[] }) {
    if (letters.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">لا توجد كتب سابقة.</p>
        );
    }

    return (
        <ul className="grid gap-2">
            {letters.map((previous) => (
                <li
                    key={previous.id}
                    className="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-md border p-3 text-sm"
                >
                    <Link
                        href={show(previous.id)}
                        className="font-medium text-primary underline-offset-4 hover:underline"
                    >
                        <bdi dir="ltr" className="tabular-nums">
                            {previous.number}
                        </bdi>
                    </Link>
                    <LtrText>{previous.date}</LtrText>
                    <Amount
                        amount={previous.amount}
                        currency={previous.currency_label}
                    />
                    <StatusBadge
                        status={previous.status}
                        label={previous.status_label}
                    />
                </li>
            ))}
        </ul>
    );
}

export default function CaseStudyShow({
    study,
    can_print,
    correspondence,
    repeat,
    repeat_budget,
    can_update,
    can_replace_disbursed,
    can_delete,
    can_delete_disbursed,
    status,
}: Props) {
    const [confirmDelete, setConfirmDelete] = useState(false);

    // A rejected study stays closed until the rejection is reverted (CaseStudyStatus::isEditable).
    const editable = study.status !== 'rejected';
    // Any status may be deleted; a disbursed study also needs the permission to revert a disbursement.
    const deletable =
        can_delete && (study.status !== 'disbursed' || can_delete_disbursed);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'الرئيسية', href: dashboard() },
        { title: `دراسة ${study.number}`, href: show(study.id) },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`دراسة الحالة ${study.number}`} />

            <PageContainer>
                {status && <AppAlert tone="success">{status}</AppAlert>}

                <div
                    data-slot="study-header"
                    className="flex flex-wrap items-center gap-x-3 gap-y-3"
                >
                    <h1 className="text-xl font-bold tracking-tight">
                        دراسة الحالة{' '}
                        <bdi dir="ltr" className="tabular-nums">
                            {study.number}
                        </bdi>
                    </h1>
                    <StatusBadge
                        status={study.status}
                        label={study.status_label}
                    />
                    <div
                        data-slot="study-actions"
                        className="flex w-full flex-wrap gap-2 sm:ms-auto sm:w-auto"
                    >
                        {can_print && (
                            <DownloadButton
                                className="min-h-11"
                                icon={actionIcons.downloadPdf}
                                href={letter(study.id).url}
                            >
                                تحميل الكتاب PDF
                            </DownloadButton>
                        )}
                        {correspondence && (
                            <CorrespondenceButton
                                study={study}
                                correspondence={correspondence}
                            />
                        )}
                        {repeat && <RepeatButton
                                study={study}
                                repeat={repeat}
                                budget={repeat_budget}
                            />}
                        {editable &&
                            can_update &&
                            (study.status !== 'disbursed' ||
                                can_replace_disbursed) && (
                                <ReplacePersonButton
                                    studyId={study.id}
                                    person={{
                                        id: study.person_id,
                                        name: study.person.full_name ?? '—',
                                    }}
                                />
                            )}
                        {editable && can_update && (
                            <Button
                                asChild
                                variant="outline"
                                className="min-h-11"
                            >
                                <Link href={edit(study.id)}>
                                    <ActionIcon name="edit" />
                                    تعديل
                                </Link>
                            </Button>
                        )}
                        {deletable && (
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
                    <PersonSection study={study} />
                    <LetterSection study={study} />
                    <FamilySection study={study} />
                    <AmountSection study={study} />
                    <DetailSection
                        title="وصف الحالة"
                        icon={NotebookText}
                        className="lg:col-span-2"
                    >
                        <p className="whitespace-pre-line">
                            {study.case_description || (
                                <span className="text-muted-foreground">
                                    —
                                </span>
                            )}
                        </p>
                    </DetailSection>
                    <DetailSection
                        title="الكتب السابقة"
                        icon={History}
                        className="lg:col-span-2"
                    >
                        <PreviousLetters letters={study.previous_letters} />
                    </DetailSection>
                </div>
            </PageContainer>
            <DeleteStudyDialog
                study={study}
                open={confirmDelete}
                onOpenChange={setConfirmDelete}
            />
        </AppLayout>
    );
}
