import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { ChangeEvent } from 'react';
import { ActionIcon } from '@/components/action-icon';
import { AppAlert } from '@/components/app-alert';
import { DatePicker } from '@/components/date-picker';
import { DownloadButton } from '@/components/download-button';
import { FormActions, FormField, FormSection } from '@/components/form-field';
import { ImportDiffChoices } from '@/components/import-diff-choices';
import { LtrText } from '@/components/ltr-text';
import { OptionSelect } from '@/components/option-select';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import {
    MAX_FILE_BYTES,
    modeErrors,
    modeFields,
    PreviewError,
    previewFailureMessage,
    previewImport,
} from '@/lib/case-study-import';
import type {
    ImportMode,
    ImportPreview,
    ImportResult,
    ImportType,
} from '@/lib/case-study-import';
import {
    correctionsField,
    hasCorrections,
    sameCorrections,
    sameFile,
    withCorrection,
} from '@/lib/import-corrections';
import type { AllowedLists, Corrections } from '@/lib/import-corrections';
import {
    choicesPayload,
    keepChoices,
    savedRows,
    unchosen,
} from '@/lib/import-diff';
import type { Choices } from '@/lib/import-diff';
import {
    correctionsWithoutExcluded,
    excludedNote,
    excludeRow,
    exclusionsField,
    hasExclusions,
    refusedFixes,
    restoreRow,
    sameExclusions,
} from '@/lib/import-exclusions';
import type { Exclusions } from '@/lib/import-exclusions';
import { index } from '@/routes/case-studies';
import { create, store, template } from '@/routes/case-studies/import';
import type { BreadcrumbItem } from '@/types';
import { ImportPreviewPanel } from './import-preview';

type Props = {
    result: ImportResult | null;
    /** The types the user may import; «تم الصرف» only with the permission to confirm a disbursement. */
    types: { value: ImportType; label: string }[];
    /** Today in the business zone (Y-m-d): the default day of a disbursed file and its upper limit. */
    today: string;
    /** The values the list columns accept, for the fields that fix a failed cell. */
    allowed: AllowedLists;
};

const STALE_FIXES =
    'غيّرت تصحيحات أو استثناءات بعد آخر فحص. اضغط «إعادة الفحص» قبل الاستيراد.';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'دراسات الحالة', href: index() },
    { title: 'استيراد دراسات حالة', href: create() },
];

function ResultAlert({ result }: { result: ImportResult }) {
    return (
        <AppAlert tone="success" title="تم الاستيراد">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <span>
                    أُنشئت {result.count} دراسة بأرقام صادر من{' '}
                    <LtrText>{result.first_number}</LtrText> إلى{' '}
                    <LtrText>{result.last_number}</LtrText>.{' '}
                    {excludedNote(result.excluded)}
                </span>
                <Button asChild variant="outline" className="min-h-11">
                    <Link
                        href={index({ query: { import_id: result.import_id } })}
                    >
                        <ActionIcon name="view" />
                        عرض دراسات هذا الاستيراد
                    </Link>
                </Button>
            </div>
        </AppAlert>
    );
}

export default function ImportCaseStudies({
    result,
    types,
    today,
    allowed,
}: Props) {
    const [file, setFile] = useState<File | null>(null);
    const [preview, setPreview] = useState<ImportPreview | null>(null);
    const [choices, setChoices] = useState<Choices>({});
    // What the user typed into the fields, and what the last check was made with: the save sends the second.
    const [corrections, setCorrections] = useState<Corrections>({});
    const [checked, setChecked] = useState<Corrections>({});
    // The rows left out, and the rows the last check left out: the save sends the second.
    const [excluded, setExcluded] = useState<Exclusions>([]);
    const [checkedExcluded, setCheckedExcluded] = useState<Exclusions>([]);
    const [inputKey, setInputKey] = useState(0);
    const [checking, setChecking] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    const [checkErrors, setCheckErrors] = useState<Record<string, string>>({});
    const [mode, setMode] = useState<ImportMode>({
        type: '',
        disbursedOn: today,
    });
    const form = useForm<{ file: File | null; file_sha256: string }>({
        file: null,
        file_sha256: '',
    });
    const errors: Record<string, string | undefined> = {
        ...form.errors,
        ...checkErrors,
    };
    const waiting = preview ? unchosen(preview.diffs.rows, choices) : 0;
    const saved = preview
        ? savedRows(preview.summary.rows, preview.diffs.rows, choices)
        : 0;
    // What a row left out was typed for is ignored, so it never makes the check stale.
    const sent = correctionsWithoutExcluded(corrections, excluded);
    const changed =
        !sameCorrections(sent, checked) ||
        !sameExclusions(excluded, checkedExcluded);

    const canRecheck =
        hasCorrections(corrections) || hasExclusions(excluded) || changed;

    // A new check, file or choice makes the last check stale: the import needs a check of exactly what it sends.
    const stale = () => {
        setPreview(null);
        setChoices({});
        setChecked({});
        setCheckedExcluded([]);
        setProblem(null);
        setCheckErrors({});
        form.clearErrors();
    };

    // The typed fixes belong to the file they were typed for: they go only when a different file is chosen.
    const pick = (event: ChangeEvent<HTMLInputElement>) => {
        const next = event.target.files?.[0] ?? null;

        stale();

        if (!sameFile(file, next)) {
            setCorrections({});
            setExcluded([]);
        }

        setFile(next);
    };

    // The check holds for the type and the day it was made with: changing either makes it stale.
    const choose = (next: ImportMode) => {
        stale();
        setMode(next);
    };

    const runCheck = async (fixes: Corrections, rows: Exclusions) => {
        const problems = {
            ...modeErrors(mode, today),
            ...(file === null ? { file: 'اختر ملف إكسل.' } : {}),
            ...(file !== null && file.size > MAX_FILE_BYTES
                ? { file: 'حجم الملف يتجاوز 2 ميغابايت.' }
                : {}),
        };

        if (file === null || Object.keys(problems).length > 0) {
            setCheckErrors(problems);

            return;
        }

        setChecking(true);
        setProblem(null);
        setCheckErrors({});

        try {
            const plan = await previewImport(file, mode, fixes, rows);

            setPreview(plan);
            const earlier = preview?.diffs.rows ?? [];

            setChoices((before) =>
                keepChoices(before, earlier, plan.diffs.rows),
            );
            setChecked(fixes);
            setCheckedExcluded(rows);
        } catch (error) {
            const refused = error instanceof PreviewError ? error : null;

            setCheckErrors(refused?.fields ?? {});
            setProblem(
                refused?.status === 422
                    ? refusedFixes(refused.fields)
                    : previewFailureMessage(refused?.status ?? 0),
            );
        } finally {
            setChecking(false);
        }
    };

    // Both buttons read the file with the cells fixed on the page, so typed fixes survive a new check.
    const recheck = () => runCheck(sent, excluded);
    const check = recheck;

    const run = () => {
        if (file === null || preview === null) {
            return;
        }

        form.transform(() => ({
            file,
            file_sha256: preview.file_sha256,
            import_token: preview.import_token,
            ...modeFields(mode),
            choices: choicesPayload(preview.diffs.rows, choices),
            ...correctionsField(checked),
            ...exclusionsField(checkedExcluded),
        }));
        form.post(store.url(), {
            forceFormData: true,
            onSuccess: () => {
                // The file is imported: a new key empties the file input, so the old check and button cannot be reused.
                setFile(null);
                setPreview(null);
                setChoices({});
                setCorrections({});
                setChecked({});
                setExcluded([]);
                setCheckedExcluded([]);
                setInputKey((key) => key + 1);
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="استيراد دراسات حالة" />
            <PageContainer>
                <PageHeader
                    title="استيراد دراسات حالة"
                    description="اختر نوع الملف ثم ارفع ملف النموذج لإنشاء عدة دراسات دفعة واحدة. الجهة المرسلة عمود في الملف لكل صف. يُفحص الملف كله أولاً، وأي خطأ يمنع الاستيراد بالكامل."
                    actions={
                        <DownloadButton
                            variant="outline"
                            icon={actionIcons.exportExcel}
                            href={template.url()}
                        >
                            تحميل النموذج
                        </DownloadButton>
                    }
                />

                {result && <ResultAlert result={result} />}
                {problem && <AppAlert tone="error">{problem}</AppAlert>}

                <FormSection title="نوع الملف">
                    <FormField
                        label="نوع الملف"
                        htmlFor="import-type"
                        error={errors.import_type}
                        hint="«غير مصروفة»: دراسات تنتظر القرار. «تم الصرف»: دراسات صُرفت فعلاً، وتدخل في الكشف الشهري بتاريخ الصرف."
                        required
                    >
                        <OptionSelect
                            id="import-type"
                            label="نوع الملف"
                            value={mode.type}
                            emptyLabel={null}
                            options={types}
                            onValueChange={(value) =>
                                choose({
                                    ...mode,
                                    type: value as ImportMode['type'],
                                })
                            }
                        />
                    </FormField>
                    {mode.type === 'disbursed' && (
                        <FormField
                            label="تاريخ الصرف"
                            htmlFor="import-disbursed-on"
                            error={errors.disbursed_on}
                            hint="يوم واحد لكل الملف، وهو الذي يحدد شهر الكشف."
                            required
                        >
                            <DatePicker
                                id="import-disbursed-on"
                                notAfterToday
                                value={mode.disbursedOn}
                                onValueChange={(value) =>
                                    choose({ ...mode, disbursedOn: value })
                                }
                            />
                        </FormField>
                    )}
                </FormSection>

                <FormSection title="الملف">
                    <FormField
                        label="ملف إكسل (xlsx)"
                        htmlFor="import-file"
                        error={errors.file}
                        hint="حتى 2 ميغابايت و500 صف. لا يُحفظ الملف على الخادم."
                        required
                    >
                        <Input
                            key={inputKey}
                            id="import-file"
                            type="file"
                            accept=".xlsx"
                            className="min-h-11"
                            onChange={pick}
                        />
                    </FormField>
                </FormSection>

                {preview && (
                    <ImportPreviewPanel
                        preview={preview}
                        correcting={{
                            allowed,
                            corrections,
                            confirmsId: true,
                            onCorrect: (row, key, text) =>
                                setCorrections((before) =>
                                    withCorrection(before, row, key, text),
                                ),
                            exclusion: {
                                rows: excluded,
                                onExclude: (row) =>
                                    setExcluded((before) =>
                                        excludeRow(before, row),
                                    ),
                                onRestore: (row) =>
                                    setExcluded((before) =>
                                        restoreRow(before, row),
                                    ),
                            },
                        }}
                    />
                )}
                {preview && changed && (
                    <AppAlert tone="warning">{STALE_FIXES}</AppAlert>
                )}
                {preview?.ok && (
                    <ImportDiffChoices
                        diffs={preview.diffs}
                        choices={choices}
                        onChange={setChoices}
                    />
                )}

                <FormActions sticky>
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11"
                        icon={actionIcons.search}
                        loading={checking}
                        disabled={form.processing}
                        onClick={check}
                    >
                        فحص الملف
                    </Button>
                    {preview && canRecheck && (
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11"
                            icon={actionIcons.search}
                            loading={checking}
                            disabled={form.processing}
                            onClick={recheck}
                        >
                            إعادة الفحص
                        </Button>
                    )}
                    {preview?.ok && (
                        <Button
                            type="button"
                            className="min-h-11"
                            icon={actionIcons.upload}
                            loading={form.processing}
                            disabled={
                                checking ||
                                changed ||
                                waiting > 0 ||
                                saved === 0
                            }
                            onClick={run}
                        >
                            استيراد {saved} دراسة
                        </Button>
                    )}
                </FormActions>
            </PageContainer>
        </AppLayout>
    );
}
