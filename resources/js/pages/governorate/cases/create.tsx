import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { AppAlert } from '@/components/app-alert';
import { FormActions, FormField, FormSection } from '@/components/form-field';
import { NumericInput } from '@/components/numeric-input';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import type { Option } from '@/lib/case-study';
import { PreviewError, previewFailureMessage } from '@/lib/case-study-import';
import { lookupCase } from '@/lib/governorate-cases';
import type { CaseLookup } from '@/lib/governorate-cases';
import { CreateStudySection } from '@/pages/case-studies/create-study-section';
import type { StudyFields } from '@/pages/case-studies/create-study-section';
import { PersonSection } from '@/pages/governorate/cases/person-section';
import type { CasePersonFields } from '@/pages/governorate/cases/person-section';
import { create, store } from '@/routes/governorate/cases';
import type { BreadcrumbItem } from '@/types';

type Props = {
    genders: Option[];
    marital_statuses: Option[];
    housing_types: Option[];
    currencies: Option[];
};

type FormValues = StudyFields & CasePersonFields & { national_id: string };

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
    corrected_national_id: '',
    task_title: '',
    family_size: '',
    housing_type: '',
    housing_condition: '',
    rent_amount: '',
    rent_currency: '',
    case_description: '',
};

/** What the lookup puts in the form; empty for someone outside the registry, so nothing stays from an earlier id. */
function personFields(
    found: CaseLookup,
): CasePersonFields & Pick<StudyFields, 'task_title'> {
    const known = found.outside ? null : found;

    return {
        full_name: known?.full_name ?? '',
        gender: known?.gender ?? '',
        birth_date: known?.birth_date ?? '',
        marital_status: known?.marital_status ?? '',
        phone_primary: known?.phone_primary ?? '',
        address: known?.address ?? '',
        corrected_national_id: '',
        task_title: known?.task_title ?? '',
    };
}

/**
 * For someone of the registry only what the account changed is sent, so a value the committee corrected while the form
 * was open is not put back to the old one.
 */
function payload(data: FormValues, person: CaseLookup | null) {
    if (person === null || person.outside) {
        return { ...data, outside: true };
    }

    const shown = Object.entries(personFields(person)).filter(
        ([key]) => key !== 'task_title',
    );
    const unchanged = shown
        .filter(([key, value]) => data[key as keyof FormValues] === value)
        .map(([key]) => key);

    return {
        ...Object.fromEntries(
            Object.entries(data).filter(([key]) => !unchanged.includes(key)),
        ),
        outside: false,
    };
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
            form.setData((data) => ({ ...data, ...personFields(found) }));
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

    const submit = () => {
        form.transform((data) => payload(data, person));
        form.post(store.url());
    };
    const errors = form.errors as Record<string, string | undefined>;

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
                        <PersonSection
                            values={form.data}
                            errors={errors}
                            outside={person.outside}
                            uncheckedId={person.outside && person.unchecked_id}
                            genders={props.genders}
                            maritalStatuses={props.marital_statuses}
                            onChange={(key, value) => change(key, value)}
                        />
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
