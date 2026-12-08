import { Head, Link, router, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { ActionIcon } from '@/components/action-icon';
import { AppAlert } from '@/components/app-alert';
import {
    FormActions,
    FormField,
    FormSection,
    RequiredNote,
} from '@/components/form-field';
import { NumericInput } from '@/components/numeric-input';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import {
    leaveWithoutWarning,
    useUnsavedChanges,
} from '@/hooks/use-unsaved-changes';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { dashboard, login } from '@/routes';
import { create as createCaseStudy } from '@/routes/case-studies';
import { create, index, store } from '@/routes/external-cases';
import type { BreadcrumbItem } from '@/types';
import { applyCaseChange, CaseSection } from './case-section';
import {
    EMPTY_CASE,
    emptyPerson,
    failureMessage,
    LookupRefused,
    lookupNationalId,
    personData,
} from './lookup';
import { PersonSection } from './person-section';
import { PreviousCasesAlert } from './previous-cases';
import type {
    CaseFields,
    CaseFormData,
    CaseOptions,
    GovernorateScope,
    LookupResult,
    NamedItem,
    PersonData,
    PreviousCase,
} from './types';

type Props = {
    lookups: { governorates: NamedItem[] };
    options: CaseOptions;
    governorate: GovernorateScope;
};

type Phase = 'idle' | 'loading' | 'blocked' | 'ready' | 'error';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'الرئيسية', href: dashboard() },
    { title: 'حالات خارج الهيكل', href: index() },
    { title: 'إضافة حالة', href: create() },
];

export default function CreateExternalCase({
    lookups,
    options,
    governorate,
}: Props) {
    const form = useForm<CaseFormData>({
        national_id: '',
        person: emptyPerson(governorate),
        ...EMPTY_CASE,
    });
    const [phase, setPhase] = useState<Phase>('idle');
    const [message, setMessage] = useState<string | null>(null);
    const [structure, setStructure] = useState(false);
    const [previous, setPrevious] = useState<PreviousCase[]>([]);
    const [idInput, setIdInput] = useState('');
    const searching = useRef<AbortController | null>(null);

    useUnsavedChanges(form.isDirty && !form.processing);

    const reset = (value: string) => {
        searching.current?.abort();
        setIdInput(value);
        setPhase('idle');
        setMessage(null);
        setStructure(false);
        setPrevious([]);
        form.setData({
            national_id: '',
            person: emptyPerson(governorate),
            ...EMPTY_CASE,
        });
    };

    const apply = (result: LookupResult, typedId: string) => {
        setMessage(result.message);
        setStructure(result.state === 'structure');

        if (result.state === 'structure' || result.state === 'other_governorate') {
            setPhase('blocked');

            return;
        }

        const found = result.state === 'found';

        setPrevious(found ? result.previous_cases : []);
        setPhase('ready');
        form.setData((data) => ({
            ...data,
            national_id: typedId,
            person: found
                ? personData(result.person, governorate)
                : emptyPerson(governorate),
        }));
    };

    const fail = (error: unknown) => {
        if (error instanceof LookupRefused && [401, 419].includes(error.status)) {
            leaveWithoutWarning(() => router.visit(login()));

            return;
        }

        const text = failureMessage(error);

        if (text !== null) {
            setPhase('error');
            setMessage(text);
        }
    };

    const search = async () => {
        if (phase === 'loading' || idInput === '') {
            return;
        }

        searching.current?.abort();
        const request = new AbortController();
        searching.current = request;
        setPhase('loading');
        setMessage(null);

        try {
            apply(await lookupNationalId(idInput, request.signal), idInput);
        } catch (error) {
            fail(error);
        }
    };

    const setPerson = <K extends keyof PersonData>(
        key: K,
        value: PersonData[K],
    ) =>
        form.setData((data) => ({
            ...data,
            person: { ...data.person, [key]: value },
        }));

    const setCase = (key: keyof CaseFields, value: string) =>
        form.setData((data) => applyCaseChange(data, key, value));

    const ready = phase === 'ready';

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="إضافة حالة خارج الهيكل" />

            <PageContainer>
                <PageHeader
                    title="إضافة حالة خارج الهيكل"
                    description="أدخل رقم الهوية أولاً، وتظهر بقية البيانات بعد التحقق منه."
                />

                <FormSection
                    title="البحث برقم الهوية"
                    description="يتأكد النظام أن الشخص ليس من أعضاء الهيكل وينبّه إلى الحالات السابقة."
                >
                    <FormField
                        label="رقم الهوية"
                        htmlFor="national-id"
                        error={form.errors.national_id}
                    >
                        <div className="flex gap-2">
                            <NumericInput
                                id="national-id"
                                dir="ltr"
                                className="min-h-11 text-start"
                                value={idInput}
                                onValueChange={reset}
                                onKeyDown={(event) => {
                                    if (event.key === 'Enter') {
                                        event.preventDefault();
                                        void search();
                                    }
                                }}
                            />
                            <Button
                                type="button"
                                className="min-h-11"
                                icon={actionIcons.search}
                                loading={phase === 'loading'}
                                disabled={idInput === ''}
                                onClick={() => void search()}
                            >
                                بحث
                            </Button>
                        </div>
                    </FormField>
                    {message && (
                        <AppAlert
                            tone={
                                phase === 'blocked' || phase === 'error'
                                    ? 'error'
                                    : 'info'
                            }
                        >
                            {message}
                        </AppAlert>
                    )}
                    {structure && (
                        <Button asChild variant="outline" className="min-h-11">
                            <Link href={createCaseStudy()}>
                                <ActionIcon name="createCaseStudy" />
                                الانتقال إلى إنشاء دراسة حالة
                            </Link>
                        </Button>
                    )}
                </FormSection>

                {ready && (
                    <>
                        <PreviousCasesAlert cases={previous} />
                        <form
                            className="grid items-start gap-6 xl:grid-cols-2"
                            onSubmit={(event) => {
                                event.preventDefault();
                                form.post(store().url, { preserveScroll: true });
                            }}
                        >
                            <RequiredNote className="xl:col-span-2" />
                            <FormSection title="بيانات الشخص">
                                <PersonSection
                                    values={form.data.person}
                                    errors={form.errors}
                                    governorates={lookups.governorates}
                                    scope={governorate}
                                    genders={options.genders}
                                    maritalStatuses={options.marital_statuses}
                                    onChange={setPerson}
                                />
                            </FormSection>
                            <CaseSection
                                values={form.data}
                                errors={form.errors}
                                housingTypes={options.housing_types}
                                currencies={options.currencies}
                                onChange={setCase}
                            />
                            <FormActions sticky className="xl:col-span-2">
                                <Button
                                    className="min-h-11"
                                    icon={actionIcons.save}
                                    loading={form.processing}
                                >
                                    حفظ الحالة
                                </Button>
                            </FormActions>
                        </form>
                    </>
                )}
            </PageContainer>
        </AppLayout>
    );
}
