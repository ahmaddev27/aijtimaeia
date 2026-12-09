import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { ChangeEvent } from 'react';
import { AppAlert } from '@/components/app-alert';
import { DownloadButton } from '@/components/download-button';
import { FormActions, FormField, FormSection } from '@/components/form-field';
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
import { ImportPreviewPanel } from '@/pages/case-studies/import-preview';
import { create, store, template } from '@/routes/governorate/cases/import';
import type { BreadcrumbItem } from '@/types';

type Props = { max_rows: number; result: CaseImportResult | null };

const TITLE = 'استيراد حالات من إكسل';

const breadcrumbs: BreadcrumbItem[] = [{ title: TITLE, href: create() }];

const okMessage = (rows: number) =>
    `الملف سليم: ${rows} حالة ستُحفظ مقبولة مباشرة.`;

/** The governorate's Excel import: download the template, check the file, then save every row or none. */
export default function ImportGovernorateCases({ max_rows, result }: Props) {
    const [file, setFile] = useState<File | null>(null);
    const [preview, setPreview] = useState<ImportPreview | null>(null);
    const [inputKey, setInputKey] = useState(0);
    const [checking, setChecking] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    const [checkErrors, setCheckErrors] = useState<Record<string, string>>({});
    const form = useForm<{ file: File | null; file_sha256: string }>({
        file: null,
        file_sha256: '',
    });
    const errors = { ...form.errors, ...checkErrors };

    // A new file makes the last check stale: the import needs a check of exactly what it sends.
    const stale = () => {
        setPreview(null);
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
            setPreview(await previewCaseImport(file));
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

        form.transform(() => ({ file, file_sha256: preview.file_sha256 }));
        form.post(store.url(), {
            forceFormData: true,
            onSuccess: () => {
                // The file is imported: a new key empties the file input, so the old check and button cannot be reused.
                setFile(null);
                setPreview(null);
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
                        في كتاب جديد.
                    </AppAlert>
                )}
                {problem && <AppAlert tone="error">{problem}</AppAlert>}

                <FormSection title="الملف">
                    <FormField
                        label="ملف إكسل (xlsx)"
                        htmlFor="import-file"
                        error={errors.file}
                        hint={`حتى 2 ميغابايت و${max_rows} صف. لا يُحفظ الملف على الخادم. فروقات الاسم والجوال والجنس عن الهيكل لا تغيّر الهيكل، وتُسجَّل للمراجعة عند اللجنة.`}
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
                            disabled={checking}
                            onClick={run}
                        >
                            حفظ {preview.summary.rows} حالة
                        </Button>
                    )}
                </FormActions>
            </PageContainer>
        </AppLayout>
    );
}
