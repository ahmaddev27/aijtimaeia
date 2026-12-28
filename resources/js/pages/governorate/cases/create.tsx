import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { AppAlert } from '@/components/app-alert';
import { FormActions, FormField, FormSection } from '@/components/form-field';
import { NumericInput } from '@/components/numeric-input';
import { OptionSelect } from '@/components/option-select';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import type { Option } from '@/lib/case-study';
import { PreviewError, previewFailureMessage } from '@/lib/case-study-import';
import { lookupCase } from '@/lib/governorate-cases';
import type { CaseLookup, RegistryCasePerson } from '@/lib/governorate-cases';
import { CreateStudySection } from '@/pages/case-studies/create-study-section';
import type { StudyFields } from '@/pages/case-studies/create-study-section';
import { OutsidePersonSection } from '@/pages/governorate/cases/outside-person-section';
import type { OutsidePersonFields } from '@/pages/governorate/cases/outside-person-section';
import { create, store } from '@/routes/governorate/cases';
import type { BreadcrumbItem } from '@/types';

type Props = {
    genders: Option[];
    marital_statuses: Option[];
    housing_types: Option[];
    currencies: Option[];
};

type FormValues = StudyFields & OutsidePersonFields & { national_id: string };

const TITLE = 'إضافة حالة';

const breadcrumbs: BreadcrumbItem[] = [{ title: TITLE, href: create() }];

const EMPTY: FormValues = {
    national_id: '',
    full_name: '',
    gender: '',
    birth_date: '',
    marital_status: '',
    phone_primary: '',
    address: '',
    task_title: '',
    family_size: '',
    housing_type: '',
    housing_condition: '',
    rent_amount: '',
    rent_currency: '',
    case_description: '',
};

function RegistryPerson({ person }: { person: RegistryCasePerson }) {
    const rows: [string, string | null][] = [
        ['الاسم', person.full_name],
        ['الجنس', person.gender],
        ['تاريخ الميلاد', person.birth_date],
        ['الحالة الاجتماعية', person.marital_status],
        ['العنوان', person.address],
        ['الجوال', person.phone_primary],
    ];

    return (
        <FormSection title="بيانات الشخص من الهيكل">
            <dl className="grid gap-3 sm:grid-cols-2">
                {rows.map(([label, value]) => (
                    <div key={label} className="rounded-md border p-3">
                        <dt className="text-xs text-muted-foreground">
                            {label}
                        </dt>
                        <dd className="break-words">{value || '—'}</dd>
                    </div>
                ))}
            </dl>
        </FormSection>
    );
}

/** The governorate adds a case by national id: the registry fills the person, or the account types someone it lacks. */
export default function CreateGovernorateCase(props: Props) {
    const form = useForm<FormValues>(EMPTY);
    const [person, setPerson] = useState<CaseLookup | null>(null);
    const [checking, setChecking] = useState(false);
    const [idError, setIdError] = useState<string | null>(null);
    const [problem, setProblem] = useState<string | null>(null);

    const change = (key: keyof FormValues, value: string) => {
        form.setData(key, value);

        if (key === 'national_id') {
            // Another id is another person: the old lookup no longer applies.
            setPerson(null);
            setIdError(null);
        }
    };

    const find = async () => {
        setIdError(null);
        setProblem(null);
        setChecking(true);

        try {
            const found = await lookupCase(form.data.national_id);

            setPerson(found);
            form.setData(
                'task_title',
                found.outside ? '' : (found.task_title ?? ''),
            );
        } catch (error) {
            const refused = error instanceof PreviewError ? error : null;

            setPerson(null);
            setIdError(refused?.fields.national_id ?? null);
            setProblem(
                refused?.status === 422
                    ? null
                    : previewFailureMessage(refused?.status ?? 0),
            );
        } finally {
            setChecking(false);
        }
    };

    const submit = () => form.post(store.url());
    const errors = form.errors as Record<string, string | undefined>;
    const missing = person && !person.outside ? person.missing : [];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={TITLE} />
            <PageContainer>
                <PageHeader
                    title={TITLE}
                    description="اكتب رقم الهوية لتُعبَّأ بيانات الشخص من الهيكل، أو اكتبها إن كان من خارجه، ثم أكمل بيانات الحالة. تُحفظ الحالة مقبولة مباشرة ويمكن اختيارها في كتاب جديد."
                />
                {problem && <AppAlert tone="error">{problem}</AppAlert>}

                <FormSection title="رقم الهوية">
                    <FormField
                        label="رقم الهوية"
                        htmlFor="case-national-id"
                        error={idError ?? errors.national_id}
                        hint="رقم من 9 خانات، لفرد من هيكل محافظتك أو من خارج الهيكل."
                        required
                    >
                        <NumericInput
                            id="case-national-id"
                            className="min-h-11"
                            maxLength={9}
                            value={form.data.national_id}
                            onValueChange={(value) =>
                                change('national_id', value)
                            }
                        />
                    </FormField>
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11"
                        icon={actionIcons.search}
                        loading={checking}
                        disabled={form.data.national_id.length !== 9}
                        onClick={find}
                    >
                        عرض بيانات الشخص
                    </Button>
                </FormSection>

                {person && (
                    <>
                        {person.outside ? (
                            <OutsidePersonSection
                                values={form.data}
                                errors={errors}
                                uncheckedId={person.unchecked_id}
                                genders={props.genders}
                                maritalStatuses={props.marital_statuses}
                                onChange={(key, value) => change(key, value)}
                            />
                        ) : (
                            <RegistryPerson person={person} />
                        )}
                        {missing.length > 0 && (
                            <FormSection title="بيانات ناقصة في الهيكل">
                                {missing.includes('gender') && (
                                    <FormField
                                        label="الجنس"
                                        htmlFor="case-gender"
                                        error={errors.gender}
                                        required
                                    >
                                        <OptionSelect
                                            id="case-gender"
                                            value={form.data.gender}
                                            options={props.genders}
                                            onValueChange={(value) =>
                                                change('gender', value)
                                            }
                                        />
                                    </FormField>
                                )}
                                {missing.includes('marital_status') && (
                                    <FormField
                                        label="الحالة الاجتماعية"
                                        htmlFor="case-marital-status"
                                        error={errors.marital_status}
                                        required
                                    >
                                        <OptionSelect
                                            id="case-marital-status"
                                            value={form.data.marital_status}
                                            options={props.marital_statuses}
                                            onValueChange={(value) =>
                                                change('marital_status', value)
                                            }
                                        />
                                    </FormField>
                                )}
                            </FormSection>
                        )}
                        <CreateStudySection
                            values={form.data}
                            errors={errors}
                            housingTypes={props.housing_types}
                            currencies={props.currencies}
                            taskHint={
                                person.outside
                                    ? 'اختياري: عمل الشخص أو مهمته.'
                                    : 'تُعبَّأ من مهمة الشخص في الهيكل ويمكن تعديلها.'
                            }
                            onChange={(key, value) => change(key, value)}
                        />
                    </>
                )}

                <FormActions sticky>
                    {person && (
                        <Button
                            type="button"
                            className="min-h-11"
                            icon={actionIcons.save}
                            loading={form.processing}
                            onClick={submit}
                        >
                            حفظ الحالة
                        </Button>
                    )}
                </FormActions>
            </PageContainer>
        </AppLayout>
    );
}
