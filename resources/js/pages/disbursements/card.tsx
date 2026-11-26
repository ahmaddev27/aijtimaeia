import { Head } from '@inertiajs/react';
import { FileText, History } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { DateTimeText } from '@/components/date-time-text';
import { DetailSection } from '@/components/detail-section';
import { DownloadButton } from '@/components/download-button';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import type { ComboboxOption } from '@/lib/combobox';
import { formatAmount } from '@/lib/format';
import type { Currency } from '@/lib/format';
import { letter } from '@/routes/case-studies';
import { index } from '@/routes/disbursements';
import type { BreadcrumbItem } from '@/types';
import { ApproveDialog } from './approve-dialog';
import { ReasonDialog } from './reason-dialog';
import type { ReasonAction } from './reason-dialog';

export type StudyCard = {
    id: number;
    outgoing_number: string;
    person: { name: string; national_id: string };
    amount: string | null;
    currency: Currency | null;
    currencies: ComboboxOption[];
    description: string;
    task_title: string | null;
    family_size: number;
    governorate: string | null;
    status: { value: 'pending' | 'disbursed' | 'rejected'; label: string };
    creator: string | null;
    created_at: string | null;
    letter_date: string;
    disbursed: { by: string | null; at: string | null } | null;
    rejected: {
        by: string | null;
        at: string | null;
        reason: string | null;
    } | null;
    previous_letters: {
        amount: string | null;
        currency: Currency | null;
        status: string;
        status_value: string;
        date: string;
    }[];
    actions: { approve: boolean; reject: boolean; revert: boolean };
    can_print: boolean;
};

/** The amount with its currency, or «—» while the study has none (it is entered at disbursement). */
function money(amount: string | null, currency: Currency | null): string {
    return amount && currency ? formatAmount(Number(amount), currency) : '—';
}

function Row({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="grid gap-1 sm:grid-cols-3">
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="sm:col-span-2">{children || '—'}</dd>
        </div>
    );
}

function Outcome({ card }: { card: StudyCard }) {
    if (card.disbursed) {
        return (
            <Row label="تم الصرف بواسطة">
                {card.disbursed.by ?? '—'} —{' '}
                <DateTimeText value={card.disbursed.at} />
            </Row>
        );
    }

    if (card.rejected) {
        return (
            <>
                <Row label="تم الرفض بواسطة">
                    {card.rejected.by ?? '—'} —{' '}
                    <DateTimeText value={card.rejected.at} />
                </Row>
                <Row label="سبب الرفض">{card.rejected.reason}</Row>
            </>
        );
    }

    return null;
}

function PreviousLetters({ letters }: { letters: StudyCard['previous_letters'] }) {
    if (letters.length === 0) {
        return <p className="text-sm text-muted-foreground">لا توجد كتب سابقة.</p>;
    }

    return (
        <ul className="grid gap-2">
            {letters.map((previous, position) => (
                <li
                    key={position}
                    className="flex flex-wrap items-center justify-between gap-2 rounded-md border p-3 text-sm"
                >
                    <span>{previous.date}</span>
                    <span>
                        {money(previous.amount, previous.currency)}
                    </span>
                    <StatusBadge
                        status={previous.status_value}
                        label={previous.status}
                    />
                </li>
            ))}
        </ul>
    );
}

/** The study card with the action buttons its state and the user's permissions allow. */
export function CaseStudyCard({ card }: { card: StudyCard }) {
    const [approving, setApproving] = useState(false);
    const [reasonFor, setReasonFor] = useState<ReasonAction | null>(null);
    const { actions } = card;

    return (
        <section
            aria-label={`دراسة ${card.outgoing_number}`}
            className="grid gap-4"
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-lg font-bold">
                    رقم الصادر {card.outgoing_number}
                </h2>
                <StatusBadge
                    status={card.status.value}
                    label={card.status.label}
                />
            </div>
            <DetailSection title="بيانات الدراسة" icon={FileText}>
                <dl className="grid gap-3">
                    <Row label="الاسم">{card.person.name}</Row>
                    <Row label="رقم الهوية">{card.person.national_id}</Row>
                    <Row label="المبلغ">
                        {money(card.amount, card.currency)}
                    </Row>
                    <Row label="الوصف">{card.description}</Row>
                    <Row label="المحافظة">{card.governorate}</Row>
                    <Row label="المنشئ">{card.creator}</Row>
                    <Row label="تاريخ الإنشاء">
                        <DateTimeText value={card.created_at} />
                    </Row>
                    <Outcome card={card} />
                </dl>
            </DetailSection>

            <DetailSection title="الكتب السابقة" icon={History}>
                <PreviousLetters letters={card.previous_letters} />
            </DetailSection>

            <div className="flex flex-wrap justify-end gap-2">
                {card.can_print && (
                    <DownloadButton
                        className="min-h-11"
                        variant="secondary"
                        icon={actionIcons.downloadPdf}
                        href={letter.url(card.id)}
                        newTab
                    >
                        تحميل الكتاب PDF
                    </DownloadButton>
                )}
                {actions.revert && (
                    <Button
                        className="min-h-11"
                        variant="outline"
                        icon={actionIcons.revert}
                        onClick={() => setReasonFor('revert')}
                    >
                        تراجع
                    </Button>
                )}
                {actions.reject && (
                    <Button
                        className="min-h-11"
                        variant="soft-destructive"
                        icon={actionIcons.reject}
                        onClick={() => setReasonFor('reject')}
                    >
                        رفض
                    </Button>
                )}
                {actions.approve && (
                    <Button
                        className="min-h-11"
                        icon={actionIcons.disburse}
                        onClick={() => setApproving(true)}
                    >
                        تم الصرف
                    </Button>
                )}
            </div>

            <ApproveDialog
                studyId={card.id}
                outgoingNumber={card.outgoing_number}
                amount={card.amount}
                currency={card.currency}
                currencies={card.currencies}
                open={approving}
                onOpenChange={setApproving}
            />
            <ReasonDialog
                studyId={card.id}
                action={reasonFor}
                onClose={() => setReasonFor(null)}
            />
        </section>
    );
}

export default function DisbursementCard({
    card,
    notice,
}: {
    card: StudyCard;
    notice: string | null;
}) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'الاعتماد والصرف', href: index() },
        { title: card.outgoing_number, href: '#' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`دراسة ${card.outgoing_number}`} />
            <div className="max-w-3xl space-y-4 p-4">
                <PageHeader title="بطاقة الدراسة" />
                {notice && (
                    <p role="status" className="rounded-md border p-3 text-sm">
                        {notice}
                    </p>
                )}
                <CaseStudyCard card={card} />
            </div>
        </AppLayout>
    );
}
