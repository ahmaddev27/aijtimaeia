import { router } from '@inertiajs/react';
import { useId, useState } from 'react';
import { FormDialog } from '@/components/form-dialog';
import { FormField } from '@/components/form-field';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { actionIcons } from '@/lib/action-icons';
import { resolve } from '@/routes/admin/data-reviews';
import type { DataReviewItem, Option } from './types';

type Props = {
    review: DataReviewItem | null;
    resolutions: Option[];
    onClose: () => void;
};

/** Without a person the only allowed action is dismiss (the server enforces it too). */
function allowedResolutions(review: DataReviewItem, all: Option[]): Option[] {
    return review.person === null
        ? all.filter((option) => option.value === 'dismissed')
        : all;
}

function ResolveForm({
    review,
    resolutions,
    onClose,
}: Props & { review: DataReviewItem }) {
    const uid = useId();
    const options = allowedResolutions(review, resolutions);
    const [resolution, setResolution] = useState(options[0]?.value ?? '');
    const [value, setValue] = useState('');
    const [note, setNote] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);

    const submit = () => {
        router.put(
            resolve.url(review.id),
            {
                resolution,
                value: resolution === 'manual_edit' ? value : null,
                note: note || null,
            },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onError: setErrors,
                onSuccess: onClose,
            },
        );
    };

    return (
        <FormDialog
            open
            onOpenChange={(open) => !open && onClose()}
            title="حل بند المراجعة"
            description={`${review.type.label}${review.field_label ? ` — ${review.field_label}` : ''}`}
            submitLabel="تأكيد"
            submitIcon={actionIcons.resolveReview}
            processing={busy}
            submitDisabled={resolution === ''}
            onSubmit={(event) => {
                event.preventDefault();
                submit();
            }}
        >
            <dl className="grid gap-3 sm:grid-cols-2">
                <div className="rounded-md border bg-muted/40 p-3">
                    <dt className="text-xs text-muted-foreground">
                        القيمة الحالية
                    </dt>
                    <dd className="mt-1 text-sm font-medium break-words">
                        <bdi>{review.existing_value ?? '—'}</bdi>
                    </dd>
                </div>
                <div className="rounded-md border bg-muted/40 p-3">
                    <dt className="text-xs text-muted-foreground">
                        القيمة الواردة
                    </dt>
                    <dd className="mt-1 text-sm font-medium break-words">
                        <bdi>{review.incoming_value ?? '—'}</bdi>
                    </dd>
                </div>
            </dl>

            <FormField
                label="الإجراء"
                htmlFor={`${uid}-resolution`}
                error={errors.resolution}
            >
                <Select value={resolution} onValueChange={setResolution}>
                    <SelectTrigger id={`${uid}-resolution`} className="w-full">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {options.map((option) => (
                            <SelectItem key={option.value} value={option.value}>
                                {option.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </FormField>

            {resolution === 'manual_edit' && (
                <FormField
                    label="القيمة الصحيحة"
                    htmlFor={`${uid}-value`}
                    error={errors.value}
                    required
                >
                    <Input
                        id={`${uid}-value`}
                        value={value}
                        maxLength={500}
                        onChange={(event) => setValue(event.target.value)}
                    />
                </FormField>
            )}
            {resolution === 'use_incoming' && errors.value && (
                <p role="alert" className="text-sm text-destructive">
                    {errors.value}
                </p>
            )}

            <FormField label="ملاحظة" htmlFor={`${uid}-note`} error={errors.note}>
                <Input
                    id={`${uid}-note`}
                    value={note}
                    maxLength={500}
                    onChange={(event) => setNote(event.target.value)}
                />
            </FormField>
        </FormDialog>
    );
}

export function ResolveDialog({ review, resolutions, onClose }: Props) {
    if (review === null) {
        return null;
    }

    return (
        <ResolveForm
            key={review.id}
            review={review}
            resolutions={resolutions}
            onClose={onClose}
        />
    );
}
