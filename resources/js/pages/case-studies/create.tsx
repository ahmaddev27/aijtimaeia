import { Head, router, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { AppAlert } from '@/components/app-alert';
import { DatePicker } from '@/components/date-picker';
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
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { useCloseNames } from '@/hooks/use-close-names';
import { useMediaQuery } from '@/hooks/use-media-query';
import {
    leaveWithoutWarning,
    useUnsavedChanges,
} from '@/hooks/use-unsaved-changes';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import type {
    AlertRow,
    LookupFailure,
    Lookups,
    LookupResult,
    Option,
    PersonFields,
} from '@/lib/case-study';
import {
    classifyLookupError,
    EMPTY_PERSON,
    lockedFields,
    LOOKUP_MESSAGES,
    lookupPerson,
    lookupPersonById,
    personFields,
} from '@/lib/case-study';
import type { CloseName, TypedDifference } from '@/lib/close-names';
import { applyTyped, mergeTyped } from '@/lib/close-names';
import { todayIso } from '@/lib/date-input';
import type { IdStatus } from '@/lib/national-id';
import { ID_STATUS_LABELS, inspectNationalId } from '@/lib/national-id';
import { dashboard, login } from '@/routes';
import { create, store, storeWithUpdate } from '@/routes/case-studies';
import type { BreadcrumbItem } from '@/types';
import { ChosenNameNotice } from './chosen-name-notice';
import { CloseNamesPanel } from './close-names-panel';
import { CreateAlerts } from './create-alerts';
import { CreatePersonSection } from './create-person-section';
import type { CommitteeOption, SenderFields } from './create-sender-field';
import { CreateSenderField } from './create-sender-field';
import type { StudyFields } from './create-study-section';
import { CreateStudySection } from './create-study-section';
import { PersonSummary } from './person-summary';

/** `?from=<id>` (#337): the fields and the sending party of an earlier study the form opens filled from. */
type Source = {
    id: number;
    number: string;
    study: StudyFields;
    sender: SenderFields;
};

type Props = {
    prefill: LookupResult | null;
    source: Source | null;
    lookups: Lookups;
    options: {
        genders: Option[];
        marital_statuses: Option[];
        housing_types: Option[];
        currencies: Option[];
        committees: CommitteeOption[];
    };
    can_update_person: boolean;
    can_create_person: boolean;
};

type Phase = 'idle' | 'loading' | 'found' | 'manual' | 'deleted' | 'error';

type CaseStudyFormData = StudyFields &
    SenderFields & {
        person_id: number | null;
        person: PersonFields;
        study_date: string;
    };

/** What the user had typed before choosing a close name, so «ليس هو» can put it back. */
type Draft = {
    person: PersonFields;
    idInput: string;
    taskTitle: string;
    differences: TypedDifference[];
};

/** Tailwind's `xl`: from here the close names have a column beside the person's fields. */
const WIDE_SCREEN = '(min-width: 1280px)';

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
};

const EMPTY_SENDER: SenderFields = {
    sender_type: '',
    sender_committee_id: '',
    sender_name: '',
};

function initialPhase(prefill: LookupResult | null): Phase {
    return prefill?.state === 'found' ? 'found' : 'idle';
}

const CHOICE_DROPPED =
    'تغيّرت بيانات الشخص أثناء جلب الاسم. اختره من القائمة من جديد.';

const PERSON_FIELD = 'input:not([disabled]), [role="combobox"]:not([disabled])';

export default function CreateCaseStudy({
    prefill,
    source,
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
        ...EMPTY_SENDER,
        study_date: todayIso(),
        task_title: found?.task_title ?? '',
        ...(source ? { ...source.study, ...source.sender } : {}),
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
    const [withUpdate, setWithUpdate] = useState(false);
    const [draft, setDraft] = useState<Draft | null>(null);
    const [choosing, setChoosing] = useState<number | null>(null);
    const wide = useMediaQuery(WIDE_SCREEN);
    const closeNames = useCloseNames(
        form.data.person.full_name,
        phase === 'manual',
    );

    // A chosen person arrives later: what is on the form then counts, not what was there at the click.
    const latest = useRef({ data: form.data, idInput });
    useEffect(() => {
        latest.current = { data: form.data, idInput };
    });

    const searching = useRef<AbortController | null>(null);
    const personRef = useRef<HTMLDivElement>(null);
    const formRef = useRef<HTMLFormElement>(null);
    const focusPerson = useRef(false);

    // After the fields unlock by the button, bring the person section into view and focus its first field.
    useEffect(() => {
        if (!editOpen || !focusPerson.current) {
            return;
        }

        focusPerson.current = false;
        const section = personRef.current;
        const calm = window.matchMedia?.(
            '(prefers-reduced-motion: reduce)',
        ).matches;

        section?.scrollIntoView({
            block: 'start',
            behavior: calm ? 'auto' : 'smooth',
        });
        section
            ?.querySelector<HTMLElement>(PERSON_FIELD)
            ?.focus({ preventScroll: true });
    }, [editOpen]);

    useUnsavedChanges(form.isDirty && !form.processing);

    const existing = form.data.person_id !== null;
    const locked = editOpen
        ? new Set<keyof PersonFields>()
        : lockedFields(stored);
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

    const applyResult = (
        result: LookupResult,
        typedId: string,
        overrides: Partial<CaseStudyFormData> = {},
    ) => {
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
                ...overrides,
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
        if (phase === 'loading' || idInput === '') {
            return;
        }

        searching.current?.abort();
        const request = new AbortController();
        searching.current = request;
        setPhase('loading');

        try {
            applyResult(await lookupPerson(idInput, request.signal), idInput);
        } catch (error) {
            reportLookupFailure(classifyLookupError(error));
        }
    };

    const reportLookupFailure = (failure: LookupFailure) => {
        if (failure === 'aborted') {
            return;
        }

        if (failure === 'expired') {
            leaveWithoutWarning(() => router.visit(login()));

            return;
        }

        setPhase('error');
        setMessage(LOOKUP_MESSAGES[failure]);
    };

    const applyChoice = (result: LookupResult, asked: PersonFields) => {
        if (result.state !== 'found' || !result.person) {
            setMessage(result.message);

            return;
        }

        const { data, idInput } = latest.current;
        const typed = data.person;

        // Another name may be on the form by now; it must not be attached to the clicked person.
        if (typed !== asked) {
            setMessage(CHOICE_DROPPED);

            return;
        }

        const stored = personFields(result.person);
        const merged = mergeTyped(stored, typed);

        setDraft({
            person: typed,
            idInput,
            taskTitle: data.task_title,
            differences: merged.differences,
        });
        setIdInput(stored.national_id);
        applyResult(result, idInput, {
            person: merged.person,
            task_title: data.task_title || (result.task_title ?? ''),
        });
    };

    const choose = async (row: CloseName) => {
        searching.current?.abort();
        const request = new AbortController();
        searching.current = request;
        const asked = form.data.person;
        setChoosing(row.id);

        try {
            const result = await lookupPersonById(row.id, request.signal);
            applyChoice(result, asked);
        } catch (error) {
            const failure = classifyLookupError(error);

            if (failure === 'throttled' || failure === 'failed') {
                setMessage(LOOKUP_MESSAGES[failure]);
            } else {
                reportLookupFailure(failure);
            }
        } finally {
            setChoosing(null);
        }
    };

    const backToTyped = () => {
        if (draft === null) {
            return;
        }

        setDraft(null);
        setStored(null);
        setPrevious([]);
        setPending([]);
        setMessage(null);
        setEditOpen(false);
        setPhase('manual');
        setIdInput(draft.idInput);
        form.setData((data) => ({
            ...data,
            person_id: null,
            person: draft.person,
            task_title: draft.taskTitle,
        }));
    };

    const takeTyped = () => {
        if (draft === null) {
            return;
        }

        setEditOpen(true);
        form.setData((data) => ({
            ...data,
            person: applyTyped(data.person, draft.person, draft.differences),
        }));
    };

    const takeName = () => {
        if (draft === null) {
            return;
        }

        setEditOpen(true);
        setPerson('full_name', draft.person.full_name);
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

    const submit = (update: boolean) => {
        setWithUpdate(update);
        // The typed text, not the state: a half-typed day is refused by the server, never replaced by an earlier one.
        const typedDay = formRef.current
            ? new FormData(formRef.current).get('study_date')
            : null;
        form.transform((data) => ({
            ...data,
            study_date: String(typedDay ?? data.study_date),
        }));
        form.post((update ? storeWithUpdate() : store()).url, {
            preserveScroll: true,
        });
    };

    const canEditPerson = can_update_person && existing;
    const governorateName = lookups.governorates.find(
        (item) => item.id === form.data.person.governorate_id,
    )?.name;

    let nameAside: ReactNode = null;

    if (draft !== null) {
        nameAside = (
            <ChosenNameNotice
                typed={draft.person}
                storedName={stored?.full_name ?? ''}
                differences={draft.differences}
                lookups={lookups}
                options={options}
                onBack={backToTyped}
                onTakeTyped={canEditPerson ? takeTyped : undefined}
                onTakeName={canEditPerson ? takeName : undefined}
            />
        );
    } else if (phase === 'manual') {
        nameAside = (
            <CloseNamesPanel
                {...closeNames}
                governorates={lookups.governorates}
                choosing={choosing}
                onChoose={(row) => void choose(row)}
            />
        );
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="إنشاء دراسة حالة" />

            <PageContainer>
                <PageHeader
                    title="إنشاء دراسة حالة"
                    description="ابحث برقم الهوية ثم أكمل بيانات الدراسة، أو أدخل شخصاً بلا هوية يدوياً."
                />

                {source && (
                    <AppAlert tone="info">
                        البيانات معبّأة من الدراسة{' '}
                        <bdi dir="ltr" className="tabular-nums">
                            {source.number}
                        </bdi>
                        . راجعها ثم احفظ لإنشاء دراسة جديدة.
                    </AppAlert>
                )}

                <div className="grid items-start gap-6 xl:grid-cols-2">
                    <FormSection
                        title="البحث برقم الهوية"
                        description="أدخل رقم الهوية لتعبئة بيانات الشخص وتنبيه الكتب السابقة."
                    >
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
                                    icon={actionIcons.search}
                                    loading={phase === 'loading'}
                                    disabled={existing || idInput === ''}
                                    onClick={() => void search()}
                                >
                                    بحث
                                </Button>
                            </div>
                        </FormField>
                        {phase === 'idle' && (
                            <div>
                                <Button
                                    type="button"
                                    variant="secondary"
                                    className="min-h-11"
                                    icon={actionIcons.edit}
                                    onClick={enterByHand}
                                >
                                    شخص بلا هوية: إدخال يدوي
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
                            <AppAlert
                                tone="warning"
                                title="رقم الهوية غير سليم"
                            >
                                حالة الهوية: {ID_STATUS_LABELS[typedStatus]}.
                                يمكنك المتابعة وسيُسجَّل الرقم كما أُدخل.
                            </AppAlert>
                        )}
                        {blocked && (
                            <AppAlert tone="error">
                                إضافة شخص جديد تتطلب صلاحية «إضافة شخص».
                            </AppAlert>
                        )}
                    </FormSection>
                    {ready && (
                        <div className="grid gap-6">
                            <PersonSummary
                                person={form.data.person}
                                governorate={governorateName}
                            />
                            <CreateAlerts
                                previous={previous}
                                pending={pending}
                            />
                        </div>
                    )}
                </div>

                {ready && (
                    <>
                        <form
                            ref={formRef}
                            className="grid items-start gap-6 xl:grid-cols-2"
                            onSubmit={(event) => {
                                event.preventDefault();
                                submit(false);
                            }}
                        >
                            <RequiredNote className="xl:col-span-2" />
                            <div ref={personRef}>
                                <FormSection title="بيانات الشخص">
                                    {canEditPerson && (
                                        <div className="flex items-center gap-2">
                                            <Checkbox
                                                id="open-person-edit"
                                                checked={editOpen}
                                                onCheckedChange={(checked) =>
                                                    setEditOpen(
                                                        checked === true,
                                                    )
                                                }
                                            />
                                            <Label htmlFor="open-person-edit">
                                                فتح كل حقول الشخص للتعديل
                                            </Label>
                                            {editOpen && (
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    icon={actionIcons.cancel}
                                                    onClick={() =>
                                                        setEditOpen(false)
                                                    }
                                                >
                                                    إلغاء التعديل
                                                </Button>
                                            )}
                                        </div>
                                    )}
                                    <CreatePersonSection
                                        values={form.data.person}
                                        errors={form.errors}
                                        locked={locked}
                                        existing={existing}
                                        nameEditable={
                                            editOpen && draft !== null
                                        }
                                        nameAside={wide ? null : nameAside}
                                        lookups={lookups}
                                        genders={options.genders}
                                        maritalStatuses={
                                            options.marital_statuses
                                        }
                                        onChange={setPerson}
                                    />
                                </FormSection>
                            </div>

                            <div className="grid min-w-0 gap-6">
                                {wide && nameAside}
                                <FormSection title="التاريخ">
                                    <FormField
                                        label="تاريخ الدراسة"
                                        htmlFor="study-date"
                                        error={form.errors.study_date}
                                        hint="تاريخ اليوم ما لم تختر يوماً سابقاً."
                                    >
                                        <DatePicker
                                            id="study-date"
                                            name="study_date"
                                            notAfterToday
                                            value={form.data.study_date}
                                            onValueChange={(study_date) =>
                                                form.setData((data) => ({
                                                    ...data,
                                                    study_date,
                                                }))
                                            }
                                        />
                                    </FormField>
                                </FormSection>
                                <CreateSenderField
                                    values={form.data}
                                    errors={form.errors}
                                    committees={options.committees}
                                    onChange={(sender) =>
                                        form.setData((data) => ({
                                            ...data,
                                            ...sender,
                                        }))
                                    }
                                />
                            </div>

                            <CreateStudySection
                                values={form.data}
                                errors={form.errors}
                                housingTypes={options.housing_types}
                                currencies={options.currencies}
                                onChange={setStudy}
                            />

                            <FormActions sticky className="xl:col-span-2">
                                {canEditPerson && (
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        className="min-h-11"
                                        icon={
                                            editOpen
                                                ? actionIcons.save
                                                : actionIcons.edit
                                        }
                                        loading={form.processing && withUpdate}
                                        disabled={form.processing}
                                        onClick={() => {
                                            if (editOpen) {
                                                submit(true);

                                                return;
                                            }

                                            focusPerson.current = true;
                                            setEditOpen(true);
                                        }}
                                    >
                                        {editOpen
                                            ? 'حفظ التعديلات وإنشاء دراسة حالة'
                                            : 'تعديل بيانات الشخص'}
                                    </Button>
                                )}
                                <Button
                                    className="min-h-11"
                                    icon={actionIcons.createCaseStudy}
                                    loading={form.processing && !withUpdate}
                                    disabled={blocked || form.processing}
                                >
                                    إنشاء دراسة حالة
                                </Button>
                                {canEditPerson && (
                                    <p className="basis-full text-xs text-muted-foreground">
                                        «إنشاء دراسة حالة» يحفظ الدراسة فقط،
                                        والزر الآخر يحدّث بيانات الشخص معها.
                                    </p>
                                )}
                            </FormActions>
                        </form>
                    </>
                )}
            </PageContainer>
        </AppLayout>
    );
}
