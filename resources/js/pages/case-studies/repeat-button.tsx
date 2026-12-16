import { Link, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { ActionIcon } from '@/components/action-icon';
import { AppAlert } from '@/components/app-alert';
import { FormDialog } from '@/components/form-dialog';
import { LtrText } from '@/components/ltr-text';
import { Button } from '@/components/ui/button';
import { useDialogExit } from '@/hooks/use-dialog-exit';
import { actionIcons } from '@/lib/action-icons';
import type { ComboboxOption } from '@/lib/combobox';
import { create, repeat as repeatRoute, show } from '@/routes/case-studies';
import { lineFields, lineValueOf } from '../disbursements/budget-line';
import { LiveBudgetWarning } from '../disbursements/budget-warning';
import type { CardBudget } from '../disbursements/budget-warning';
import {
    AmountCurrencyFields,
    BudgetLineField,
    missingFields,
    plainAmount,
} from '../disbursements/disbursement-fields';
import type { Errors } from '../disbursements/disbursement-fields';

/** What the study page sends for «صرف جديد» (null when the button must not show). */
export type StudyRepeat = {
    /** `dialog` asks for the money here; `form` opens the filled create form. */
    mode: 'dialog' | 'form';
    complete: boolean;
    today: string;
    source: {
        number: string;
        date: string | null;
        amount: string | null;
        currency: string | null;
        currency_label: string | null;
        budget_fund_id: number | null;
        budget_governorate_id: number | null;
    };
    currencies: ComboboxOption[];
    governorate: string | null;
    /** How many disbursed studies the person had when the page was built: posted back so a stale dialog is refused. */
    disbursed_count: number;
    pending: { id: number; number: string } | null;
};

type Props = {
    studyId: number;
    repeat: StudyRepeat;
    /** Loaded when the dialog opens: undefined until it arrives. */
    budget?: CardBudget | null;
    /** The balance request failed (no answer, 403, 419, 429, 500…): the dialog offers «إعادة المحاولة». */
    loadFailed?: boolean;
    onRetry?: () => void;
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

function filledFormUrl(studyId: number): string {
    return create({ query: { from: studyId } }).url;
}

function PendingWarning({ pending }: { pending: StudyRepeat['pending'] }) {
    if (!pending) {
        return null;
    }

    return (
        <AppAlert tone="warning" title="لهذا الشخص دراسة قيد الانتظار">
            <Link
                href={show(pending.id)}
                className="inline-flex min-h-11 items-center underline underline-offset-4"
            >
                فتح الدراسة&nbsp;<LtrText>{pending.number}</LtrText>
            </Link>
        </AppAlert>
    );
}

/** The keys the dialog shows beside their own field; any other error is shown in the alert. */
const OWN_ERROR_KEYS = [
    'amount',
    'currency',
    'budget_fund_id',
    'budget_governorate_id',
    'status',
];

function otherError(errors: Errors): string | undefined {
    const key = Object.keys(errors).find(
        (name) => !OWN_ERROR_KEYS.includes(name),
    );

    return key === undefined ? undefined : errors[key];
}

function BudgetLoadState({
    failed,
    onRetry,
}: {
    failed: boolean;
    onRetry?: () => void;
}) {
    if (failed) {
        return (
            <AppAlert tone="error" title="تعذّر تحميل رصيد البند">
                <p>لا يمكن تأكيد الصرف قبل تحميل الرصيد.</p>
                <Button
                    type="button"
                    variant="outline"
                    className="mt-2 min-h-11"
                    icon={actionIcons.apply}
                    onClick={onRetry}
                >
                    إعادة المحاولة
                </Button>
            </AppAlert>
        );
    }

    return (
        <p role="status" className="text-sm text-muted-foreground">
            جارٍ تحميل رصيد البند…
        </p>
    );
}

function RepeatForm({
    studyId,
    repeat,
    budget,
    loadFailed = false,
    onRetry,
    open,
    onOpenChange,
}: Props) {
    const { source } = repeat;
    const [amount, setAmount] = useState(plainAmount(source.amount));
    const [currency, setCurrency] = useState(source.currency ?? '');
    const [chosenLine, setChosenLine] = useState<string | null>(null);
    // The source's line is offered again only while it is still an active fund or governorate.
    const line = chosenLine ?? lineValueOf(budget, source);
    const [errors, setErrors] = useState<Errors>({});
    const [processing, setProcessing] = useState(false);

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const missing = missingFields(amount, currency);

        if (processing) {
            return;
        }

        if (missing.amount || missing.currency) {
            setErrors(missing);

            return;
        }

        router.post(
            repeatRoute.url(studyId),
            {
                amount,
                currency,
                ...lineFields(line),
                seen_disbursements: repeat.disbursed_count,
            },
            {
                onStart: () => setProcessing(true),
                onError: (serverErrors) => setErrors(serverErrors),
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <FormDialog
            open={open}
            onOpenChange={(next) => !processing && onOpenChange(next)}
            onSubmit={submit}
            title="صرف جديد لنفس الشخص"
            description={`آخر صرف: ${source.amount ? `${plainAmount(source.amount)} ${source.currency_label ?? ''}` : '—'} بتاريخ ${source.date ?? '—'} (الدراسة ${source.number}). تُنشأ دراسة جديدة بنفس بياناتها وتُصرف فوراً.`}
            submitLabel="تأكيد الصرف"
            submitIcon={actionIcons.disburse}
            processing={processing}
            submitDisabled={budget === undefined}
        >
            <PendingWarning pending={repeat.pending} />
            <p className="text-sm text-muted-foreground">
                تاريخ الصرف الجديد: <LtrText>{repeat.today}</LtrText>
            </p>
            {otherError(errors) && (
                <AppAlert tone="error">{otherError(errors)}</AppAlert>
            )}
            {budget === undefined && (
                <BudgetLoadState failed={loadFailed} onRetry={onRetry} />
            )}
            <AmountCurrencyFields
                amount={amount}
                currency={currency}
                currencies={repeat.currencies}
                errors={errors}
                onAmountChange={setAmount}
                onCurrencyChange={setCurrency}
            />
            <BudgetLineField
                governorate={repeat.governorate}
                budget={budget}
                value={line}
                onChange={setChosenLine}
                error={errors.budget_fund_id ?? errors.budget_governorate_id}
            />
            <LiveBudgetWarning
                budget={budget}
                amount={amount}
                currency={currency}
                line={line}
            />
            <Link
                href={filledFormUrl(studyId)}
                className="inline-flex min-h-11 items-center text-sm text-primary underline-offset-4 hover:underline"
            >
                تعديل البيانات أولاً
            </Link>
        </FormDialog>
    );
}

/** The form is mounted keyed by the opening, so each opening starts from the source study's money. */
export function RepeatDialog(props: Props) {
    const exit = useDialogExit(props.open ? true : null);

    return <RepeatForm key={exit.session} {...props} />;
}

/** `?repeat=1` (the person page's link) opens the dialog at once, or the filled form in form mode. */
function asked(): boolean {
    return new URLSearchParams(window.location.search).get('repeat') === '1';
}

/** «صرف جديد»: the dialog for a complete study of a user who may disburse, the filled create form otherwise. */
export function RepeatButton({
    study,
    repeat,
    budget,
}: {
    study: { id: number };
    repeat: StudyRepeat;
    budget?: CardBudget | null;
}) {
    const dialog = repeat.mode === 'dialog';
    const [open, setOpen] = useState(() => dialog && asked());
    const [loadFailed, setLoadFailed] = useState(false);

    // Opening again starts a fresh load, so an old failure is not shown.
    const changeOpen = (next: boolean) => {
        if (next) {
            setLoadFailed(false);
        }

        setOpen(next);
    };

    useEffect(() => {
        if (!dialog && asked()) {
            router.visit(filledFormUrl(study.id), { replace: true });
        }
    }, [dialog, study.id]);

    // The budget is built on demand: the first opening (also by ?repeat=1) asks for it.
    useEffect(() => {
        if (open && budget === undefined && !loadFailed) {
            // Only these two callbacks run on a failed request (onError is for validation errors), and they run
            // even though the global handlers cancel the event after their toast.
            router.reload({
                only: ['repeat_budget'],
                onHttpException: () => setLoadFailed(true),
                onNetworkError: () => setLoadFailed(true),
            });
        }
    }, [open, budget, loadFailed]);

    return (
        <>
            {dialog ? (
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11"
                    icon={actionIcons.disburse}
                    onClick={() => changeOpen(true)}
                >
                    صرف جديد
                </Button>
            ) : (
                <Button asChild variant="outline" className="min-h-11">
                    <Link href={filledFormUrl(study.id)}>
                        <ActionIcon name="disburse" />
                        صرف جديد
                    </Link>
                </Button>
            )}
            {dialog && (
                <RepeatDialog
                    studyId={study.id}
                    repeat={repeat}
                    budget={budget}
                    loadFailed={loadFailed}
                    onRetry={() => setLoadFailed(false)}
                    open={open}
                    onOpenChange={changeOpen}
                />
            )}
        </>
    );
}
