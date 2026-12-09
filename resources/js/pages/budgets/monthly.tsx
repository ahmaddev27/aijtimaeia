import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { FormField } from '@/components/form-field';
import { NumericInput } from '@/components/numeric-input';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { useBusy } from '@/hooks/use-busy';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { index } from '@/routes/budgets';
import { edit, update } from '@/routes/budgets/monthly';
import type { BreadcrumbItem } from '@/types';
import {
    buildAmounts,
    changesExisting,
    initialValues,
} from './monthly-payload';
import { PeriodSelect } from './period-select';
import type { PeriodQuery } from './period-select';
import type { BudgetPeriod, GridLine, PeriodOptions } from './types';

type Props = {
    period: BudgetPeriod;
    options: PeriodOptions;
    grid: GridLine[];
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'موازنات المحافظات', href: index() },
    { title: 'موازنة شهر', href: edit.url() },
];

function AmountRows({
    grid,
    values,
    errors,
    onChange,
}: {
    grid: GridLine[];
    values: Record<string, string>;
    errors: Record<string, string>;
    onChange: (key: string, value: string) => void;
}) {
    return (
        <ul className="divide-y rounded-lg border">
            {grid.map((line) => (
                <li
                    key={line.key}
                    className="grid gap-2 p-3 md:grid-cols-2 md:items-start"
                >
                    <FormField
                        label={line.name}
                        htmlFor={`monthly-${line.key}`}
                        error={errors[`amounts.${line.key}`]}
                        wide
                    >
                        <NumericInput
                            id={`monthly-${line.key}`}
                            decimal
                            maxLength={13}
                            value={values[line.key] ?? ''}
                            onValueChange={(value) =>
                                onChange(line.key, value)
                            }
                        />
                    </FormField>
                </li>
            ))}
        </ul>
    );
}

function MonthlyForm({ period, grid }: Omit<Props, 'options'>) {
    const { errors } = usePage().props;
    const [values, setValues] = useState(() => initialValues(grid));
    const [note, setNote] = useState('');
    const [processing, setProcessing] = useState(false);
    const noteRequired = changesExisting(grid, values);

    const submit = () =>
        router.put(
            update.url(),
            {
                year: period.year,
                month: period.month,
                currency: period.currency,
                amounts: buildAmounts(grid, values),
                note,
            },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => setNote(''),
            },
        );

    return (
        <form
            aria-label="موازنة شهر"
            className="space-y-4"
            onSubmit={(event) => {
                event.preventDefault();
                submit();
            }}
        >
            <AmountRows
                grid={grid}
                values={values}
                errors={errors}
                onChange={(key, value) =>
                    setValues((all) => ({ ...all, [key]: value }))
                }
            />
            <FormField
                label="سبب التعديل"
                htmlFor="monthly-note"
                error={errors.note}
                required={noteRequired}
                hint="مطلوب عند تعديل مبلغ شهري سبق إدخاله."
            >
                <Textarea
                    id="monthly-note"
                    maxLength={500}
                    value={note}
                    onChange={(event) => setNote(event.target.value)}
                />
            </FormField>
            <Button
                type="submit"
                className="min-h-11"
                icon={actionIcons.save}
                loading={processing}
            >
                حفظ الموازنة
            </Button>
        </form>
    );
}

export default function MonthlyBudget({ period, options, grid }: Props) {
    const { busy, handlers } = useBusy();
    const visit = (next: PeriodQuery) =>
        router.get(edit.url(), next, { ...handlers });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="موازنة شهر" />
            <PageContainer>
                <PageHeader
                    title="موازنة شهر"
                    description={`المبلغ الشهري لكل محافظة وصندوق لشهر ${period.month_name} ${period.year} بعملة ${period.currency_label}.`}
                />
                <PeriodSelect
                    idPrefix="monthly"
                    period={period}
                    options={options}
                    disabled={busy}
                    onChange={visit}
                />
                <MonthlyForm
                    key={`${period.year}-${period.month}-${period.currency}`}
                    period={period}
                    grid={grid}
                />
            </PageContainer>
        </AppLayout>
    );
}
