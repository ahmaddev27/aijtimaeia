import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { AppAlert } from '@/components/app-alert';
import { FormActions, FormField, FormSection } from '@/components/form-field';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { FileCard } from '@/components/sheet/file-card';
import { CardSkeleton } from '@/components/skeletons';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { formatNumber } from '@/lib/format';
import { COLUMN_LABELS, LIST_ROLES } from '@/lib/saved-lists';
import type { Preview } from '@/lib/saved-lists';
import { ColumnsPanel } from '@/pages/sheet-check/columns-panel';
import { create, index } from '@/routes/saved-lists';
import type { BreadcrumbItem } from '@/types';
import { PreviewSummary } from './preview-summary';
import { useListUpload } from './use-list-upload';

type Props = { maxBytes: number; maxRows: number };

type Upload = ReturnType<typeof useListUpload>;

const TITLE = 'كشف جديد';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'الكشوفات المحفوظة', href: index() },
    { title: TITLE, href: create() },
];

const canSave = (preview: Preview): boolean =>
    !preview.needs_columns &&
    preview.summary.rows > 0 &&
    preview.saved_in === null;

function ListName({ upload }: { upload: Upload }) {
    return (
        <FormSection title="الكشف">
            <FormField
                label="اسم الكشف"
                htmlFor="list-name"
                error={upload.errors.name}
                required
            >
                <Input
                    id="list-name"
                    value={upload.name}
                    maxLength={150}
                    autoComplete="off"
                    placeholder="مثال: كشف 2026"
                    className="min-h-11"
                    disabled={upload.busy === 'save'}
                    onChange={(event) => upload.rename(event.target.value)}
                />
            </FormField>
        </FormSection>
    );
}

/** The buttons, with what stops them or went wrong right above, where the user is looking. */
function ListActions({
    upload,
    columnsDirty,
    onSave,
}: {
    upload: Upload;
    columnsDirty: boolean;
    onSave: () => void;
}) {
    const { busy, errors } = upload;
    const preview = upload.result?.preview;

    return (
        <FormActions sticky flush>
            {errors.general && (
                <div className="w-full">
                    <AppAlert tone="error">{errors.general}</AppAlert>
                </div>
            )}
            {busy === 'save' && (
                <p role="status" className="w-full text-sm font-medium">
                    يجري الحفظ. قد يستغرق دقيقة أو أكثر، لا تغلق الصفحة.
                </p>
            )}
            {columnsDirty && busy !== 'preview' && (
                <p role="status" className="w-full text-sm font-medium">
                    غيّرت الورقة أو الأعمدة. اضغط «افحص حسب اختياري» أولاً.
                </p>
            )}
            <Button
                type="button"
                variant={preview ? 'outline' : 'default'}
                className="min-h-11"
                icon={actionIcons.search}
                loading={busy === 'preview'}
                disabled={busy === 'save' || columnsDirty}
                onClick={upload.check}
            >
                فحص الأسماء
            </Button>
            {preview && canSave(preview) && (
                <Button
                    type="button"
                    className="min-h-11"
                    icon={actionIcons.save}
                    loading={busy === 'save'}
                    disabled={busy === 'preview' || columnsDirty}
                    onClick={onSave}
                >
                    حفظ الكشف
                </Button>
            )}
        </FormActions>
    );
}

export default function SavedListCreate({ maxBytes, maxRows }: Props) {
    const upload = useListUpload(maxBytes);
    const [columnsDirty, setColumnsDirty] = useState(false);
    const { result, busy, errors } = upload;
    const preview = result?.preview;
    const megabytes = Math.floor(maxBytes / (1024 * 1024));

    const save = () => {
        if (!upload.nameMissing()) {
            void upload.save();
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={TITLE} />
            <PageContainer>
                <PageHeader
                    title={TITLE}
                    description="ارفع ملف Excel فيه الأسماء، وافحصه، ثم احفظه باسم."
                />

                <ListName upload={upload} />
                <FileCard
                    inputKey={upload.inputKey}
                    error={errors.file}
                    hint={`حتى ${megabytes} ميغابايت و${formatNumber(maxRows)} اسم. لا نحتفظ بالملف. الصفوف المخفية بالتصفية تُقرأ أيضاً.`}
                    disabled={busy !== null}
                    onPick={upload.pick}
                />

                {busy === 'preview' && (
                    <p role="status" className="text-sm">
                        يجري فحص الأسماء، انتظر قليلاً.
                    </p>
                )}
                {busy === 'preview' && !result && <CardSkeleton />}

                {result && (
                    <ColumnsPanel
                        key={result.version}
                        title="الأعمدة"
                        roles={LIST_ROLES}
                        labels={COLUMN_LABELS}
                        response={result.preview}
                        busy={busy !== null}
                        namesEveryColumn
                        onApply={upload.applyColumns}
                        onDraft={setColumnsDirty}
                    />
                )}
                {result && preview && !preview.needs_columns && (
                    <PreviewSummary
                        preview={preview}
                        version={result.version}
                    />
                )}

                <ListActions
                    upload={upload}
                    columnsDirty={columnsDirty}
                    onSave={save}
                />
            </PageContainer>
        </AppLayout>
    );
}
