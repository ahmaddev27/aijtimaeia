import { Head } from '@inertiajs/react';
import { FileText, History } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { DateTimeText } from '@/components/date-time-text';
import {
    DetailField,
    DetailGrid,
    DetailSection,
} from '@/components/detail-section';
import { DownloadButton } from '@/components/download-button';
import { LtrText } from '@/components/ltr-text';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import type { ComboboxOption } from '@/lib/combobox';
import { formatAmount } from '@/lib/format';
import type { Currency } from '@/lib/format';
import { cn } from '@/lib/utils';
import { letter } from '@/routes/case-studies';
import { index } from '@/routes/disbursements';
import { letter as externalLetter } from '@/routes/external-cases';
import type { BreadcrumbItem } from '@/types';
import { ApproveDialog } from './approve-dialog';
import type { ProposedAmount } from './approve-dialog';
import type { CardBudget } from './budget-warning';
import { ReasonDialog } from './reason-dialog';
import type { ReasonAction } from './reason-dialog';

export type CardSection = 'structure' | 'external';

export type StudyCard = {
    /** Absent on a study; «external» on a humanitarian case, disbursed by a confirmation only. */
    section?: CardSection;
    id: number;
    outgoing_number: string;
    person: { name: string; national_id: string };
    amount: string | null;
    currency: Currency | null;
    /** What the governorate proposed in its letter; null for a study made another way. */
    proposed?: ProposedAmount | null;
    currencies: ComboboxOption[];
    description: string | null;
    task_title: string | null;
    family_size: number | null;
    governorate: string | null;
    status: { value: string; label: string };
    /** The batch (كشف) of a humanitarian case, as «number/year». */
    batch?: string | null;
    /** Why a humanitarian case has no buttons yet. */
    hint?: string | null;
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
    /** What is left of the governorate's budget per currency; null unless the viewer can disburse this letter. */
    budget?: CardBudget | null;
    can_print: boolean;
};

/** The amount with its currency, or «—» while the study has none (it is entered at disbursement). */
function money(amount: string | null, currency: Currency | null): string {
    return amount && currency ? formatAmount(Number(amount), currency) : '—';
}

/** What the card calls its subject: a study of the structure or a humanitarian case. */
function noun(card: StudyCard): string {
    return card.section === 'external' ? 'حالة' : 'دراسة';
}

function Outcome({ card }: { card: StudyCard }) {
    if (card.disbursed) {
        return (
            <DetailField
                label="تم الصرف بواسطة"
                value={
                    <>
                        {card.disbursed.by ?? '—'} —{' '}
                        <DateTimeText value={card.disbursed.at} />
                    </>
                }
            />
        );
    }

    if (card.rejected) {
        return (
            <>
                <DetailField
                    label="تم الرفض بواسطة"
                    value={
                        <>
                            {card.rejected.by ?? '—'} —{' '}
                            <DateTimeText value={card.rejected.at} />
                        </>
                    }
                />
                <DetailField
                    label="سبب الرفض"
                    value={card.rejected.reason}
                    wide
                />
            </>
        );
    }

    return null;
}

/** The warning never blocks the disbursement: it only tells the approver the letter is more than the budget left. */
function BudgetNote({ budget }: { budget: StudyCard['budget'] }) {
    if (!budget) {
        return null;
    }

    return (
        <div className="mt-3 space-y-1 text-sm">
            {budget.warning && (
                <p
                    role="alert"
                    className="rounded-md border border-amber-500 bg-amber-50 p-3 text-amber-900 dark:bg-amber-950 dark:text-amber-100"
                >
                    {budget.warning}
                </p>
            )}
            <p role="note" className="text-muted-foreground">
                المتبقي من موازنة المحافظة:{' '}
                {budget.remaining.map((row, index) => (
                    <span key={row.currency}>
                        {index > 0 && ' — '}
                        <LtrText>{row.remaining}</LtrText> {row.label}
                    </span>
                ))}
            </p>
        </div>
    );
}

function PreviousLetters({
    letters,
}: {
    letters: StudyCard['previous_letters'];
}) {
    if (letters.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">لا توجد كتب سابقة.</p>
        );
    }

    return (
        <ul className="grid gap-2">
            {letters.map((previous, position) => (
                <li
                    key={position}
                    className="flex flex-wrap items-center justify-between gap-2 rounded-md border p-3 text-sm"
                >
                    <span>{previous.date}</span>
                    <span>{money(previous.amount, previous.currency)}</span>
                    <StatusBadge
                        status={previous.status_value}
                        label={previous.status}
                    />
                </li>
            ))}
        </ul>
    );
}

type DecisionProps = {
    actions: StudyCard['actions'];
    onApprove: () => void;
    onDecide: (action: ReasonAction) => void;
};

/** The decision buttons: primary first. On a phone they sit fixed above the tab bar so they are always in reach. */
function DecisionBar({ actions, onApprove, onDecide }: DecisionProps) {
    return (
        <div className="fixed inset-x-0 bottom-[calc(4rem+env(safe-area-inset-bottom))] z-10 flex flex-wrap items-center gap-2 border-t bg-background/95 p-3 backdrop-blur md:static md:z-auto md:border-0 md:bg-transparent md:p-0 md:backdrop-blur-none">
            {actions.approve && (
                <Button
                    className="min-h-11"
                    icon={actionIcons.disburse}
                    onClick={onApprove}
                >
                    تم الصرف
                </Button>
            )}
            {actions.reject && (
                <Button
                    className="min-h-11"
                    variant="soft-destructive"
                    icon={actionIcons.reject}
                    onClick={() => onDecide('reject')}
                >
                    رفض
                </Button>
            )}
            {actions.revert && (
                <Button
                    className="min-h-11"
                    variant="outline"
                    icon={actionIcons.revert}
                    onClick={() => onDecide('revert')}
                >
                    تراجع
                </Button>
            )}
        </div>
    );
}

/** Outgoing number, status, amount and name at the top, with the decision beside them. */
function Summary({ card, children }: { card: StudyCard; children: ReactNode }) {
    return (
        <div className="flex flex-wrap items-center justify-between gap-4 rounded-lg border bg-card p-4 shadow md:p-5 xl:col-span-2">
            <div className="grid gap-1">
                <div className="flex flex-wrap items-center gap-2">
                    <h2 className="text-lg font-bold">
                        رقم الصادر{' '}
                        <bdi dir="ltr" className="tabular-nums">
                            {card.outgoing_number}
                        </bdi>
                    </h2>
                    <StatusBadge
                        status={card.status.value}
                        label={card.status.label}
                    />
                </div>
                <p className="text-muted-foreground">
                    {card.person.name || '—'}
                </p>
                <bdi
                    dir="ltr"
                    className="text-start text-2xl font-bold tabular-nums"
                >
                    {money(card.amount, card.currency)}
                </bdi>
            </div>
            {children}
        </div>
    );
}

/** The study card with the action buttons its state and the user's permissions allow. */
export function CaseStudyCard({ card }: { card: StudyCard }) {
    const [approving, setApproving] = useState(false);
    const [reasonFor, setReasonFor] = useState<ReasonAction | null>(null);
    const external = card.section === 'external';
    const onApprove = () => setApproving(true);
    const { actions } = card;
    const decidable = actions.approve || actions.reject || actions.revert;

    return (
        <section
            aria-label={`${noun(card)} ${card.outgoing_number}`}
            className={cn(
                'grid items-start gap-4 xl:grid-cols-2',
                decidable && 'max-md:pb-20',
            )}
        >
            <Summary card={card}>
                {decidable && (
                    <DecisionBar
                        actions={actions}
                        onApprove={onApprove}
                        onDecide={setReasonFor}
                    />
                )}
            </Summary>
            <DetailSection title={`بيانات ${noun(card)}`} icon={FileText}>
                <DetailGrid>
                    <DetailField
                        label="رقم الهوية"
                        value={card.person.national_id}
                        numeric
                    />
                    <DetailField
                        label="المبلغ"
                        value={money(card.amount, card.currency)}
                    />
                    {card.proposed && (
                        <DetailField
                            label="المبلغ المقترح من المحافظة"
                            value={`${card.proposed.amount} ${card.proposed.currency_label}`}
                        />
                    )}
                    <DetailField label="المحافظة" value={card.governorate} />
                    {external && (
                        <DetailField label="الكشف" value={card.batch ?? '—'} />
                    )}
                    <DetailField label="المنشئ" value={card.creator} />
                    <DetailField
                        label="تاريخ الإنشاء"
                        value={<DateTimeText value={card.created_at} />}
                    />
                    <DetailField label="الوصف" value={card.description} wide />
                    <Outcome card={card} />
                </DetailGrid>
                <BudgetNote budget={card.budget} />
                {card.hint && (
                    <p
                        role="note"
                        className="mt-3 text-sm text-muted-foreground"
                    >
                        {card.hint}
                    </p>
                )}
            </DetailSection>

            <DetailSection title="الكتب السابقة" icon={History}>
                <PreviousLetters letters={card.previous_letters} />
            </DetailSection>

            {card.can_print && (
                <div className="xl:col-span-2">
                    <DownloadButton
                        className="min-h-11"
                        variant="secondary"
                        icon={actionIcons.downloadPdf}
                        href={(external ? externalLetter : letter).url(card.id)}
                        newTab
                    >
                        تحميل الكتاب PDF
                    </DownloadButton>
                </div>
            )}

            <ApproveDialog
                studyId={card.id}
                outgoingNumber={card.outgoing_number}
                amount={card.amount}
                currency={card.currency}
                proposed={card.proposed}
                currencies={card.currencies}
                budget={card.budget}
                governorate={card.governorate}
                section={card.section}
                summary={money(card.amount, card.currency)}
                open={approving}
                onOpenChange={setApproving}
            />
            <ReasonDialog
                studyId={card.id}
                section={card.section}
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
    const title = noun(card);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${title} ${card.outgoing_number}`} />
            <PageContainer>
                <PageHeader title={`بطاقة ${title}`} />
                {notice && (
                    <p role="status" className="rounded-md border p-3 text-sm">
                        {notice}
                    </p>
                )}
                <CaseStudyCard card={card} />
            </PageContainer>
        </AppLayout>
    );
}
