import { router } from '@inertiajs/react';
import { useState } from 'react';
import { FormField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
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
        <div className="grid gap-4">
            <dl className="grid gap-1 text-sm">
                <div>
                    <dt className="inline text-muted-foreground">
                        القيمة الحالية:{' '}
                    </dt>
                    <dd className="inline">{review.existing_value ?? '—'}</dd>
                </div>
                <div>
                    <dt className="inline text-muted-foreground">
                        القيمة الواردة:{' '}
                    </dt>
                    <dd className="inline">{review.incoming_value ?? '—'}</dd>
                </div>
            </dl>

            <FormField
                label="الإجراء"
                htmlFor="resolution"
                error={errors.resolution}
            >
                <Select value={resolution} onValueChange={setResolution}>
                    <SelectTrigger id="resolution">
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
                    htmlFor="value"
                    error={errors.value}
                    required
                >
                    <Input
                        id="value"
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

            <FormField label="ملاحظة" htmlFor="note" error={errors.note}>
                <Input
                    id="note"
                    value={note}
                    maxLength={500}
                    onChange={(event) => setNote(event.target.value)}
                />
            </FormField>

            <DialogFooter>
                <Button variant="outline" onClick={onClose}>
                    إلغاء
                </Button>
                <Button onClick={submit} disabled={busy || resolution === ''}>
                    تأكيد
                </Button>
            </DialogFooter>
        </div>
    );
}

export function ResolveDialog({ review, resolutions, onClose }: Props) {
    return (
        <Dialog
            open={review !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>حل بند المراجعة</DialogTitle>
                    <DialogDescription>
                        {review?.type.label}
                        {review?.field_label ? ` — ${review.field_label}` : ''}
                    </DialogDescription>
                </DialogHeader>
                {review && (
                    <ResolveForm
                        key={review.id}
                        review={review}
                        resolutions={resolutions}
                        onClose={onClose}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
