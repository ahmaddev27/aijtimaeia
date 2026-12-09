import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { ChangeEvent } from 'react';
import { ActionIcon } from '@/components/action-icon';
import { AppAlert } from '@/components/app-alert';
import { DownloadButton } from '@/components/download-button';
import { FormActions, FormField, FormSection } from '@/components/form-field';
import { ImportDiffChoices } from '@/components/import-diff-choices';
import { LtrText } from '@/components/ltr-text';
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
    previewImport,
} from '@/lib/case-study-import';
import type {
    ImportPreview,
    ImportResult,
    SenderFields,
} from '@/lib/case-study-import';
import {
    choicesPayload,
    defaultChoices,
    savedRows,
    unchosen,
} from '@/lib/import-diff';
import type { Choices } from '@/lib/import-diff';
import { index } from '@/routes/case-studies';
import { create, store, template } from '@/routes/case-studies/import';
import type { BreadcrumbItem } from '@/types';
import type { CommitteeOption } from './create-sender-field';
import { CreateSenderField } from './create-sender-field';
import { ImportPreviewPanel } from './import-preview';

type Props = {
    committees: CommitteeOption[];
    result: ImportResult | null;
};

const EMPTY_SENDER: SenderFields = {
    sender_type: '',
    sender_committee_id: '',
    sender_name: '',
};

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
                    <LtrText>{result.last_number}</LtrText>.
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

export default function ImportCaseStudies({ committees, result }: Props) {
    const [file, setFile] = useState<File | null>(null);
    const [sender, setSender] = useState<SenderFields>(EMPTY_SENDER);
    const [preview, setPreview] = useState<ImportPreview | null>(null);
    const [choices, setChoices] = useState<Choices>({});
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

    // A new file or a new sender makes the last check stale: the import needs a check of exactly what it sends.
    const stale = () => {
        setPreview(null);
        setChoices({});
        setProblem(null);
        setCheckErrors({});
        form.clearErrors();
    };

    const pick = (event: ChangeEvent<HTMLInputElement>) => {
        stale();
        setFile(event.target.files?.[0] ?? null);
    };

    const check = async () => {
        stale();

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

        try {
            const checked = await previewImport(file, sender);

            setPreview(checked);
            setChoices(defaultChoices(checked.diffs.rows));
        } catch (error) {
            const refused = error instanceof PreviewError ? error : null;

            setCheckErrors(refused?.fields ?? {});
            setProblem(
                refused?.status === 422
                    ? null
                    : previewFailureMessage(refused?.status ?? 0),
            );
        } finally {
            setChecking(false);
        }
    };

    const run = () => {
        if (file === null || preview === null) {
            return;
        }

        form.transform(() => ({
            file,
            file_sha256: preview.file_sha256,
            ...sender,
            choices: choicesPayload(preview.diffs.rows, choices),
        }));
        form.post(store.url(), {
            forceFormData: true,
            onSuccess: () => {
                // The file is imported: a new key empties the file input, so the old check and button cannot be reused.
                setFile(null);
                setPreview(null);
                setChoices({});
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
                    description="ارفع ملف النموذج لإنشاء عدة دراسات دفعة واحدة. يُفحص الملف كله أولاً، وأي خطأ يمنع الاستيراد بالكامل."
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

                <CreateSenderField
                    values={sender}
                    errors={errors}
                    committees={committees}
                    onChange={(next) => {
                        stale();
                        setSender(next);
                    }}
                />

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

                {preview && <ImportPreviewPanel preview={preview} />}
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
                    {preview?.ok && (
                        <Button
                            type="button"
                            className="min-h-11"
                            icon={actionIcons.upload}
                            loading={form.processing}
                            disabled={checking || waiting > 0 || saved === 0}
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
