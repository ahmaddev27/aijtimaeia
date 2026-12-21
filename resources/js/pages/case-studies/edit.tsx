import { Head, Link, useForm } from '@inertiajs/react';
import { ActionIcon } from '@/components/action-icon';
import { FormActions } from '@/components/form-field';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import type { Option } from '@/lib/case-study';
import { dashboard } from '@/routes';
import { show, update } from '@/routes/case-studies';
import type { BreadcrumbItem } from '@/types';
import type { CommitteeOption, SenderFields } from './create-sender-field';
import { CreateSenderField } from './create-sender-field';
import type { StudyFields } from './create-study-section';
import { CreateStudySection } from './create-study-section';

type Props = {
    study: {
        id: number;
        number: string;
        person_name: string | null;
        values: StudyFields & SenderFields;
    };
    options: {
        housing_types: Option[];
        currencies: Option[];
        committees: CommitteeOption[];
    };
};

export default function EditCaseStudy({ study, options }: Props) {
    const form = useForm<StudyFields & SenderFields>(study.values);

    useUnsavedChanges(form.isDirty && !form.processing);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'الرئيسية', href: dashboard() },
        { title: `دراسة ${study.number}`, href: show(study.id) },
    ];

    const change = (key: keyof StudyFields, value: string) =>
        form.setData((data) => ({
            ...data,
            [key]: value,
            ...(key === 'housing_type' && value !== 'rented'
                ? { rent_amount: '', rent_currency: '' }
                : {}),
        }));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`تعديل دراسة الحالة ${study.number}`} />

            <PageContainer>
                <PageHeader
                    title={`تعديل دراسة الحالة ${study.number}`}
                    description={`الشخص: ${study.person_name ?? '—'}. التعديل هنا لبيانات الدراسة فقط، وعند الحفظ تُحدَّث بيانات الشخص في الكتاب من سجله الحالي.`}
                />

                <form
                    className="grid gap-6"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.put(update(study.id).url, {
                            preserveScroll: true,
                        });
                    }}
                >
                    <CreateSenderField
                        values={form.data}
                        errors={form.errors}
                        committees={options.committees}
                        onChange={(sender) =>
                            form.setData((data) => ({ ...data, ...sender }))
                        }
                    />
                    <CreateStudySection
                        values={form.data}
                        errors={form.errors}
                        housingTypes={options.housing_types}
                        currencies={options.currencies}
                        onChange={change}
                        optional
                        className="xl:grid-cols-2"
                    />
                    <FormActions sticky>
                        <Button asChild variant="outline" className="min-h-11">
                            <Link href={show(study.id)}>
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
