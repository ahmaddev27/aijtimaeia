import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { ChangeEvent } from 'react';
import { AppAlert } from '@/components/app-alert';
import { DownloadButton } from '@/components/download-button';
import { FormActions, FormField, FormSection } from '@/components/form-field';
import { ImportDiffChoices } from '@/components/import-diff-choices';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import {
    MAX_FILE_BYTES,
    PreviewError,
    previewFailureMessage,
} from '@/lib/case-study-import';
import type { ImportPreview } from '@/lib/case-study-import';
import { previewCaseImport } from '@/lib/governorate-cases';
import type { CaseImportResult } from '@/lib/governorate-cases';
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
import { ImportPreviewPanel } from '@/pages/case-studies/import-preview';
import { create, store, template } from '@/routes/governorate/cases/import';
import type { BreadcrumbItem } from '@/types';

type Props = {
    max_rows: number;
    result: CaseImportResult | null;
    /** The values the list columns accept, for the fields that fix a failed cell. */
    allowed: AllowedLists;
};

const STALE_FIXES =
    'غيّرت تصحيحات أو استثناءات بعد آخر فحص. اضغط «إعادة الفحص» قبل الحفظ.';

const TITLE = 'استيراد حالات من إكسل';

const breadcrumbs: BreadcrumbItem[] = [{ title: TITLE, href: create() }];

const okMessage = (rows: number) =>
    `الملف سليم: ${rows} حالة ستُحفظ مقبولة مباشرة.`;

/** The governorate's Excel import: download the template, check the file, then save every row or none. */
export default function ImportGovernorateCases({
    max_rows,
    result,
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
    const form = useForm<{ file: File | null; file_sha256: string }>({
        file: null,
        file_sha256: '',
    });
    const errors = { ...form.errors, ...checkErrors };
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

    const runCheck = async (fixes: Corrections, rows: Exclusions) => {
        if (file === null || file.size > MAX_FILE_BYTES) {
            setCheckErrors({
                file:
                    file === null
                        ? 'اختر ملف إكسل.'
                        : 'حجم الملف يتجاوز 2 ميغابايت.',
            });

            return;
        }

        setChecking(true);
        setProblem(null);
        setCheckErrors({});

        try {
            const plan = await previewCaseImport(file, fixes, rows);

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
            <Head title={TITLE} />
            <PageContainer>
                <PageHeader
                    title={TITLE}
                    description="ارفع ملف النموذج لإضافة عدة حالات دفعة واحدة. يُفحص الملف كله أولاً، وأي خطأ يمنع الحفظ بالكامل. تُحفظ الحالات مقبولة مباشرة."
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

                {result && (
                    <AppAlert tone="success" title="تمت الإضافة">
                        أُضيفت {result.count} حالة وهي مقبولة، ويمكن اختيارها
                        في كتاب جديد. {excludedNote(result.excluded)}
                    </AppAlert>
                )}
                {problem && <AppAlert tone="error">{problem}</AppAlert>}

                <FormSection title="الملف">
                    <FormField
                        label="ملف إكسل (xlsx)"
                        htmlFor="import-file"
                        error={errors.file}
                        hint={`حتى 2 ميغابايت و${max_rows} صف. لا يُحفظ الملف على الخادم. الصف المختلف عن الهيكل تختار له: بياناتنا، أو التخطي. الهيكل لا يتغيّر من هذه الشاشة، والفرق في الاسم أو الجوال أو الجنس يصل إلى مراجعة البيانات عند اللجنة.`}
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
                        okMessage={okMessage}
                        correcting={{
                            allowed,
                            corrections,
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
                            حفظ {saved} حالة
                        </Button>
                    )}
                </FormActions>
            </PageContainer>
        </AppLayout>
    );
}
