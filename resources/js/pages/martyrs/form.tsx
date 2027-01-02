import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { ActionIcon } from '@/components/action-icon';
import { FormActions, FormField, RequiredNote } from '@/components/form-field';
import {
    cleanForSubmit,
    EMPTY_MARTYR,
    MARTYR_LIMITS,
} from '@/components/martyrs/form-values';
import { MartyrFields } from '@/components/martyrs/martyr-fields';
import type {
    MartyrFormApi,
    MartyrFormValues,
    MartyrOptions,
} from '@/components/martyrs/types';
import { NumericInput } from '@/components/numeric-input';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { toast } from '@/hooks/use-toast';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { index } from '@/routes/martyrs';
import type { BreadcrumbItem } from '@/types';

type StaffValues = MartyrFormValues & { national_id: string };

type Props = {
    martyr: { id: number } | null;
    values: Partial<StaffValues>;
    options: MartyrOptions;
    submit_url: string;
    method: 'post' | 'put';
    cancel_url: string;
};

const FAILED_MESSAGE = 'لم يُحفظ السجل. راجع الحقول المعلَّمة.';

export default function MartyrStaffForm({
    martyr,
    values,
    options,
    submit_url,
    method,
    cancel_url,
}: Props) {
    const form = useForm<StaffValues>({
        ...EMPTY_MARTYR,
        national_id: '',
        ...values,
    });
    const change: MartyrFormApi['change'] = (key, value) =>
        form.setData((current) => ({ ...current, [key]: value }));
    const title = martyr ? 'تعديل سجل شهيد' : 'إضافة شهيد';
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'بيانات الشهداء', href: index() },
        { title, href: cancel_url },
    ];

    useUnsavedChanges(form.isDirty && !form.processing);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform(cleanForSubmit);
        form[method](submit_url, {
            preserveScroll: true,
            onError: () => toast.error(FAILED_MESSAGE),
        });
    };

    const identity = (
        <FormField
            label="رقم هوية الشهيد"
            htmlFor="martyr-national_id"
            error={form.errors.national_id}
            missing={form.data.national_id === ''}
        >
            <NumericInput
                id="martyr-national_id"
                className="min-h-11 text-start"
                dir="ltr"
                maxLength={MARTYR_LIMITS.nationalId}
                value={form.data.national_id}
                onValueChange={(value) => form.setData('national_id', value)}
            />
        </FormField>
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />
            <PageContainer className="max-w-3xl">
                <PageHeader title={title} />
                <RequiredNote />
                <form onSubmit={submit} className="grid gap-6" noValidate>
                    <MartyrFields
                        api={{
                            values: form.data,
                            errors: form.errors,
                            options,
                            staff: true,
                            change,
                        }}
                        identity={identity}
                    />
                    <FormActions sticky flush>
                        <Button asChild variant="outline" className="min-h-11">
                            <Link href={cancel_url}>
                                <ActionIcon name="cancel" />
                                إلغاء
                            </Link>
                        </Button>
                        <Button
                            type="submit"
                            className="min-h-11"
                            icon={actionIcons.save}
                            loading={form.processing}
                        >
                            حفظ
                        </Button>
                    </FormActions>
                </form>
            </PageContainer>
        </AppLayout>
    );
}
