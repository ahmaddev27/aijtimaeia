import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { FormDialog } from '@/components/form-dialog';
import { FormField } from '@/components/form-field';
import { NumericInput } from '@/components/numeric-input';
import { quota as quotaRoute } from '@/routes/admin/intake-tickets';
import type { OverviewRow } from './types';

type Props = {
    open: boolean;
    row: OverviewRow;
    period: string;
    onClose: () => void;
};

export function QuotaDialog({ open, row, period, onClose }: Props) {
    const { errors } = usePage().props;
    const [value, setValue] = useState(String(row.quota));
    const [processing, setProcessing] = useState(false);

    const submit = () => {
        router.put(
            quotaRoute.url(),
            {
                governorate_id: row.id,
                period,
                quota: value === '' ? null : Number(value),
            },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: onClose,
            },
        );
    };

    return (
        <FormDialog
            open={open}
            onOpenChange={(next) => !next && onClose()}
            title={`حصة ${row.name}`}
            description={`لا تقل الحصة عن المولّد هذا الشهر (${row.generated}).`}
            processing={processing}
            onSubmit={(event) => {
                event.preventDefault();
                submit();
            }}
        >
            <FormField
                label="الحصة الشهرية"
                htmlFor="intake-quota"
                error={errors.quota ?? errors.period}
                required
            >
                <NumericInput
                    id="intake-quota"
                    value={value}
                    maxLength={5}
                    onValueChange={setValue}
                />
            </FormField>
        </FormDialog>
    );
}
