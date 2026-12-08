import { router } from '@inertiajs/react';
import { useState } from 'react';
import { FormDialog } from '@/components/form-dialog';
import { FormField } from '@/components/form-field';
import { NumericInput } from '@/components/numeric-input';
import { Button } from '@/components/ui/button';
import { useClipboard } from '@/hooks/use-clipboard';
import { toast } from '@/hooks/use-toast';
import { actionIcons } from '@/lib/action-icons';
import { joinCodes, maxGeneratable, parseCount } from '@/lib/intake-codes';
import { postJson, requestMessage } from '@/lib/intake-requests';
import { generate as generateRoute } from '@/routes/admin/intake-tickets';
import type { OverviewRow } from './types';

type Props = {
    open: boolean;
    row: OverviewRow;
    period: string;
    serverLimit: number;
    onClose: () => void;
};

/** Asks for a count, then shows the new numbers at once with a copy-all button: they are fetched as JSON, not kept. */
export function GenerateDialog({
    open,
    row,
    period,
    serverLimit,
    onClose,
}: Props) {
    const max = maxGeneratable(row.allowance, serverLimit);
    const [value, setValue] = useState(
        max > 0 ? String(Math.min(max, 10)) : '',
    );
    const [codes, setCodes] = useState<string[] | null>(null);
    const [error, setError] = useState<string | undefined>();
    const [processing, setProcessing] = useState(false);
    const [, copy] = useClipboard();
    const count = parseCount(value);

    const generate = async () => {
        setProcessing(true);
        setError(undefined);

        try {
            const result = await postJson<{ codes: string[] }>(
                generateRoute.url(),
                { governorate_id: row.id, period, count },
            );

            setCodes(result.codes);
            router.reload({ only: ['overview', 'batches', 'tickets'] });
        } catch (failure) {
            setError(requestMessage(failure));
        } finally {
            setProcessing(false);
        }
    };

    const copyAll = async () => {
        if (await copy(joinCodes(codes ?? []))) {
            toast.success('نُسخت الأرقام.');

            return;
        }

        toast.error('تعذّر النسخ، انسخ الأرقام يدوياً.');
    };

    return (
        <FormDialog
            open={open}
            onOpenChange={(next) => !next && onClose()}
            title={`توليد تذاكر ${row.name}`}
            description={
                codes
                    ? 'هذه الأرقام الجديدة. يمكن عرض أي رقم فعّال لاحقاً من القائمة.'
                    : row.allowance === null
                      ? 'تُسجَّل التذاكر الجديدة كدفعة في سجل التوليد.'
                      : `المسموح لك بتوليده: ${row.allowance}.`
            }
            processing={processing}
            submitLabel={codes ? 'تم' : 'توليد'}
            submitIcon={codes ? actionIcons.confirm : actionIcons.ticket}
            submitDisabled={!codes && (count === null || count > max)}
            onSubmit={(event) => {
                event.preventDefault();

                if (codes) {
                    onClose();

                    return;
                }

                void generate();
            }}
        >
            {codes ? (
                <div className="grid gap-3">
                    <ul
                        dir="ltr"
                        className="grid max-h-64 grid-cols-2 gap-2 overflow-y-auto rounded-md border p-3 font-mono text-base tabular-nums sm:grid-cols-3"
                    >
                        {codes.map((code) => (
                            <li key={code}>{code}</li>
                        ))}
                    </ul>
                    <Button
                        type="button"
                        variant="outline"
                        icon={actionIcons.copy}
                        onClick={() => void copyAll()}
                    >
                        نسخ الكل
                    </Button>
                </div>
            ) : (
                <FormField
                    label="عدد التذاكر"
                    htmlFor="intake-count"
                    error={error}
                    hint={`حتى ${max} تذكرة في الطلب الواحد.`}
                    required
                >
                    <NumericInput
                        id="intake-count"
                        value={value}
                        maxLength={3}
                        onValueChange={setValue}
                    />
                </FormField>
            )}
        </FormDialog>
    );
}
