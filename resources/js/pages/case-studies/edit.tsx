import { Head, Link, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { ActionIcon } from '@/components/action-icon';
import { AppAlert } from '@/components/app-alert';
import { FormActions } from '@/components/form-field';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import type { Option } from '@/lib/case-study';
import { focusFirstErrorSoon } from '@/lib/form-errors';
import { dashboard } from '@/routes';
import { edit, show, update } from '@/routes/case-studies';
import type { BreadcrumbItem } from '@/types';
import type { Errors } from '../disbursements/disbursement-fields';
import type { CommitteeOption, SenderFields } from './create-sender-field';
import { CreateSenderField } from './create-sender-field';
import type { StudyFields } from './create-study-section';
import { CreateStudySection } from './create-study-section';
import { DisbursedNotice } from './disbursed-notice';
import { editPayload, moneyFields, moneyProblems } from './disbursement-money';
import type {
    EditDisbursement,
    EditFields,
    MoneyFields,
} from './disbursement-money';
import { DisbursementSection } from './disbursement-section';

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
    disbursement: EditDisbursement | null;
    status?: string | null;
};

export default function EditCaseStudy({
    study,
    options,
    disbursement,
    status,
}: Props) {
    // The money as the page opened with it: a refused save brings newer props, and comparing with those would send
    // money nobody touched.
    const [read] = useState(disbursement);
    const form = useForm<EditFields>(
        read?.can_edit
            ? { ...study.values, ...moneyFields(read) }
            : study.values,
    );
    const [problems, setProblems] = useState<Errors>({});
    const refusalBox = useRef<HTMLDivElement>(null);
    const errors: Errors = { ...(form.errors as Errors), ...problems };
    // A refusal of the whole save: no field carries it, so it stands at the top of the form.
    const refusal = errors.status ?? errors.disbursement_seen;

    useUnsavedChanges(form.isDirty && !form.processing);

    useEffect(() => {
        refusalBox.current?.scrollIntoView({ block: 'center' });
    }, [form.errors]);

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

    const changeMoney = (money: Partial<MoneyFields>) => {
        setProblems({});
        form.setData((data) => ({ ...data, ...money }));
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const typedDay = new FormData(event.currentTarget).get('disbursed_on');
        const found = moneyProblems(read, form.data, String(typedDay ?? ''));
        setProblems(found ?? {});

        if (found) {
            focusFirstErrorSoon();

            return;
        }

        form.transform((data) => editPayload(data, read));
        form.put(update(study.id).url, { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`تعديل دراسة الحالة ${study.number}`} />

            <PageContainer>
                <PageHeader
                    title={`تعديل دراسة الحالة ${study.number}`}
                    description={`الشخص: ${study.person_name ?? '—'}. عند الحفظ تُحدَّث بيانات الشخص في الكتاب من سجله الحالي.`}
                />

                {status && <AppAlert tone="success">{status}</AppAlert>}

                <form className="grid gap-6" onSubmit={submit}>
                    {refusal && (
                        <div ref={refusalBox}>
                            <AppAlert tone="error">
                                <p>{refusal}</p>
                                {/* An installed app window has no reload button of its own. */}
                                <Button
                                    asChild
                                    variant="outline"
                                    className="mt-2 min-h-11"
                                >
                                    <Link href={edit(study.id)}>
                                        <ActionIcon name="apply" />
                                        إعادة تحميل الصفحة
                                    </Link>
                                </Button>
                            </AppAlert>
                        </div>
                    )}
                    {disbursement && (
                        <DisbursedNotice letter={disbursement.letter} />
                    )}
                    <CreateSenderField
                        values={form.data}
                        errors={errors}
                        committees={options.committees}
                        onChange={(sender) =>
                            form.setData((data) => ({ ...data, ...sender }))
                        }
                    />
                    <CreateStudySection
                        values={form.data}
                        errors={errors}
                        housingTypes={options.housing_types}
                        currencies={options.currencies}
                        onChange={change}
                        optional
                        className="xl:grid-cols-2"
                    />
                    {read && (
                        <DisbursementSection
                            disbursement={read}
                            values={form.data}
                            currencies={options.currencies}
                            errors={errors}
                            onChange={changeMoney}
                        />
                    )}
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
