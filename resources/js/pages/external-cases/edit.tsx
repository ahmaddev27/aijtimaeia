import { Head, Link, useForm } from '@inertiajs/react';
import { ActionIcon } from '@/components/action-icon';
import { FormActions } from '@/components/form-field';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { dashboard } from '@/routes';
import { index, show, update } from '@/routes/external-cases';
import type { BreadcrumbItem } from '@/types';
import { applyCaseChange, CaseSection } from './case-section';
import type { CaseFields, Option } from './types';

type Props = {
    case: {
        id: number;
        number: string;
        person_name: string | null;
        values: CaseFields;
    };
    options: { housing_types: Option[]; currencies: Option[] };
};

export default function EditExternalCase({ case: row, options }: Props) {
    const form = useForm<CaseFields>(row.values);

    useUnsavedChanges(form.isDirty && !form.processing);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'الرئيسية', href: dashboard() },
        { title: 'حالات خارج الهيكل', href: index() },
        { title: `حالة ${row.number}`, href: show(row.id) },
    ];

    const change = (key: keyof CaseFields, value: string) =>
        form.setData((data) => applyCaseChange(data, key, value));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`تعديل الحالة ${row.number}`} />

            <PageContainer>
                <PageHeader
                    title={`تعديل الحالة ${row.number}`}
                    description={`الشخص: ${row.person_name ?? '—'}. بيانات الشخص لا تُعدَّل من هنا، ويمكن تعديل بيانات الحالة فقط.`}
                />

                <form
                    className="grid gap-6"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.put(update(row.id).url, { preserveScroll: true });
                    }}
                >
                    <CaseSection
                        values={form.data}
                        errors={form.errors}
                        housingTypes={options.housing_types}
                        currencies={options.currencies}
                        onChange={change}
                        className="xl:grid-cols-2"
                    />
                    <FormActions sticky>
                        <Button asChild variant="outline" className="min-h-11">
                            <Link href={show(row.id)}>
                                <ActionIcon name="cancel" />
                                إلغاء
                            </Link>
                        </Button>
                        <Button
                            className="min-h-11"
                            icon={actionIcons.save}
                            loading={form.processing}
                        >
                            حفظ التعديلات
                        </Button>
                    </FormActions>
                </form>
            </PageContainer>
        </AppLayout>
    );
}
