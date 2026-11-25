import { Head, useForm } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useState } from 'react';
import { AppAlert } from '@/components/app-alert';
import { FormField } from '@/components/form-field';
import { NumericInput } from '@/components/numeric-input';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import type {
    AlertRow,
    Lookups,
    LookupResult,
    Option,
    PersonFields,
} from '@/lib/case-study';
import {
    EMPTY_PERSON,
    lockedFields,
    lookupPerson,
    personFields,
} from '@/lib/case-study';
import type { IdStatus } from '@/lib/national-id';
import { ID_STATUS_LABELS, inspectNationalId } from '@/lib/national-id';
import { dashboard } from '@/routes';
import { create, store, storeWithUpdate } from '@/routes/case-studies';
import type { BreadcrumbItem } from '@/types';
import { CreateAlerts } from './create-alerts';
import { CreatePersonSection } from './create-person-section';
import type { StudyFields } from './create-study-section';
import { CreateStudySection } from './create-study-section';

type Props = {
    prefill: LookupResult | null;
    lookups: Lookups;
    options: {
        genders: Option[];
        marital_statuses: Option[];
        housing_types: Option[];
        currencies: Option[];
    };
    can_update_person: boolean;
    can_create_person: boolean;
};

type Phase = 'idle' | 'loading' | 'found' | 'manual' | 'deleted' | 'error';

type CaseStudyFormData = StudyFields & {
    person_id: number | null;
    person: PersonFields;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'الرئيسية', href: dashboard() },
    { title: 'إنشاء دراسة حالة', href: create() },
];

const EMPTY_STUDY: StudyFields = {
    task_title: '',
    family_size: '',
    housing_type: '',
    housing_condition: '',
    rent_amount: '',
    rent_currency: '',
    case_description: '',
    amount: '',
    currency: '',
};

function initialPhase(prefill: LookupResult | null): Phase {
    return prefill?.state === 'found' ? 'found' : 'idle';
}

export default function CreateCaseStudy({
    prefill,
    lookups,
    options,
    can_update_person,
    can_create_person,
}: Props) {
    const found = prefill?.state === 'found' ? prefill : null;
    const storedAtStart = found?.person ? personFields(found.person) : null;

    const form = useForm<CaseStudyFormData>({
        person_id: found?.person?.id ?? null,
        person: storedAtStart ?? EMPTY_PERSON,
        ...EMPTY_STUDY,
        task_title: found?.task_title ?? '',
    });
    const [phase, setPhase] = useState<Phase>(initialPhase(prefill));
    const [stored, setStored] = useState<PersonFields | null>(storedAtStart);
    const [message, setMessage] = useState<string | null>(
        prefill?.message ?? null,
    );
    const [previous, setPrevious] = useState<AlertRow[]>(
        found?.previous_letters ?? [],
    );
    const [pending, setPending] = useState<AlertRow[]>(found?.pending ?? []);
    const [idInput, setIdInput] = useState(storedAtStart?.national_id ?? '');
    const [editOpen, setEditOpen] = useState(false);

    const existing = form.data.person_id !== null;
    const locked = editOpen ? new Set<keyof PersonFields>() : lockedFields(stored);
    const typedStatus: IdStatus = inspectNationalId(idInput);
    const showIdWarning =
        phase === 'manual' && typedStatus !== 'valid' && idInput !== '';
    const blocked = phase === 'manual' && !can_create_person;
    const ready = phase === 'found' || phase === 'manual';

    const setPerson = <K extends keyof PersonFields>(
        key: K,
        value: PersonFields[K],
    ) =>
        form.setData((data) => ({
            ...data,
            person: { ...data.person, [key]: value },
        }));

    const setStudy = (key: keyof StudyFields, value: string) =>
        form.setData((data) => ({
            ...data,
            [key]: value,
            ...(key === 'housing_type' && value !== 'rented'
                ? { rent_amount: '', rent_currency: '' }
                : {}),
        }));

    const applyResult = (result: LookupResult, typedId: string) => {
        setMessage(result.message);
        setPrevious(result.previous_letters ?? []);
        setPending(result.pending ?? []);
        setEditOpen(false);

        if (result.state === 'found' && result.person) {
            const fields = personFields(result.person);
            setStored(fields);
            setPhase('found');
            form.setData((data) => ({
                ...data,
                person_id: result.person?.id ?? null,
                person: fields,
                task_title: result.task_title ?? '',
            }));

            return;
        }

        setStored(null);
        setPhase(result.state === 'deleted' ? 'deleted' : 'manual');
        form.setData((data) => ({
            ...data,
            person_id: null,
            person: { ...EMPTY_PERSON, national_id: typedId },
        }));
    };

    const search = async () => {
        setPhase('loading');

        try {
            applyResult(await lookupPerson(idInput), idInput);
        } catch {
            setPhase('error');
            setMessage('تعذّر البحث، حاول مرة أخرى.');
        }
    };

    const enterByHand = () => {
        setStored(null);
        setPrevious([]);
        setPending([]);
        setMessage(null);
        setEditOpen(false);
        setPhase('manual');
        form.setData((data) => ({
            ...data,
            person_id: null,
            person: { ...EMPTY_PERSON, national_id: idInput },
        }));
    };

    const submit = (withUpdate: boolean) =>
        form.post((withUpdate ? storeWithUpdate() : store()).url, {
            preserveScroll: true,
        });

    const canEditPerson = can_update_person && existing;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="إنشاء دراسة حالة" />

            <div className="max-w-3xl space-y-6 p-4">
                <PageHeader
                    title="إنشاء دراسة حالة"
                    description="أدخل رقم الهوية لتعبئة بيانات الشخص وتنبيه الكتب السابقة، أو أدخل البيانات يدوياً."
                />

                <section className="grid gap-3">
                    <FormField
                        label="رقم الهوية"
                        htmlFor="national-id"
                        error={form.errors['person.national_id']}
                    >
                        <div className="flex gap-2">
                            <NumericInput
                                id="national-id"
                                dir="ltr"
                                className="min-h-11 text-start"
                                value={idInput}
                                disabled={existing}
                                onValueChange={setIdInput}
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
                                disabled={
                                    existing ||
                                    idInput === '' ||
                                    phase === 'loading'
                                }
                                onClick={() => void search()}
                            >
                                <Search />
                                بحث
                            </Button>
                        </div>
                    </FormField>
                    {phase === 'idle' && (
                        <div>
                            <Button
                                type="button"
                                variant="link"
                                className="px-0"
                                onClick={enterByHand}
                            >
                                الشخص بلا هوية: إدخال البيانات يدوياً
                            </Button>
                        </div>
                    )}
                    {message && (
                        <AppAlert
                            tone={phase === 'found' ? 'warning' : 'info'}
                        >
                            {message}
                        </AppAlert>
                    )}
                    {showIdWarning && (
                        <AppAlert tone="warning" title="رقم الهوية غير سليم">
                            حالة الهوية: {ID_STATUS_LABELS[typedStatus]}. يمكنك
                            المتابعة وسيُسجَّل الرقم كما أُدخل.
                        </AppAlert>
                    )}
                    {blocked && (
                        <AppAlert tone="error">
                            إضافة شخص جديد تتطلب صلاحية إضافة الأشخاص.
                        </AppAlert>
                    )}
                    <CreateAlerts previous={previous} pending={pending} />
                </section>

                {ready && (
                    <form
                        className="space-y-8"
                        onSubmit={(event) => {
                            event.preventDefault();
                            submit(editOpen && canEditPerson);
                        }}
                    >
                        <div className="space-y-4">
                            <h2 className="text-lg font-semibold">
                                بيانات الشخص
                            </h2>
                            {canEditPerson && (
                                <div className="flex items-center gap-2">
                                    <Checkbox
                                        id="open-person-edit"
                                        checked={editOpen}
                                        onCheckedChange={(checked) =>
                                            setEditOpen(checked === true)
                                        }
                                    />
                                    <Label htmlFor="open-person-edit">
                                        فتح كل حقول الشخص للتعديل
                                    </Label>
                                </div>
                            )}
                            <CreatePersonSection
                                values={form.data.person}
                                errors={form.errors}
                                locked={locked}
                                existing={existing}
                                lookups={lookups}
                                genders={options.genders}
                                maritalStatuses={options.marital_statuses}
                                onChange={setPerson}
                            />
                        </div>

                        <div className="space-y-4">
                            <h2 className="text-lg font-semibold">
                                الأسرة والسكن ووصف الحالة والمبلغ
                            </h2>
                            <CreateStudySection
                                values={form.data}
                                errors={form.errors}
                                housingTypes={options.housing_types}
                                currencies={options.currencies}
                                onChange={setStudy}
                            />
                        </div>

                        <div className="flex flex-wrap gap-3">
                            {editOpen && canEditPerson ? (
                                <Button
                                    className="min-h-11"
                                    disabled={form.processing}
                                >
                                    تعديل البيانات وإنشاء دراسة حالة
                                </Button>
                            ) : (
                                <Button
                                    className="min-h-11"
                                    disabled={form.processing || blocked}
                                >
                                    إنشاء دراسة حالة
                                </Button>
                            )}
                        </div>
                    </form>
                )}
            </div>
        </AppLayout>
    );
}
