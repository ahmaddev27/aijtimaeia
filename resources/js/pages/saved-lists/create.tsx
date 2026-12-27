import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { AppAlert } from '@/components/app-alert';
import { ConfirmDialog } from '@/components/confirm-dialog';
import {
    FormActions,
    FormField,
    FormGrid,
    FormSection,
} from '@/components/form-field';
import { OptionSelect } from '@/components/option-select';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { FileCard } from '@/components/sheet/file-card';
import { CardSkeleton } from '@/components/skeletons';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { formatNumber } from '@/lib/format';
import { columnLabels, LIST_ROLES } from '@/lib/saved-lists';
import type { KindOption, ListKind, Preview } from '@/lib/saved-lists';
import { ColumnsPanel } from '@/pages/sheet-check/columns-panel';
import { create, index } from '@/routes/saved-lists';
import type { BreadcrumbItem } from '@/types';
import { ColumnsCheck } from './columns-check';
import { PreviewSummary } from './preview-summary';
import { useListUpload } from './use-list-upload';

type Props = { maxBytes: number; maxRows: number; kinds: KindOption[] };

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

type FieldsProps = { upload: Upload; kinds: KindOption[] };

function ListFields({ upload, kinds }: FieldsProps) {
    return (
        <FormSection title="الكشف">
            <FormGrid>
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
                <FormField
                    label="نوع الكشف"
                    htmlFor="list-kind"
                    error={upload.errors.kind}
                    hint="النوع لا يتغير بعد الحفظ"
                    required
                >
                    <OptionSelect
                        id="list-kind"
                        label="نوع الكشف"
                        className="w-full min-w-0"
                        value={upload.kind}
                        emptyLabel={null}
                        disabled={upload.busy !== null}
                        options={kinds}
                        onValueChange={(value) =>
                            upload.chooseKind(value as ListKind)
                        }
                    />
                </FormField>
            </FormGrid>
        </FormSection>
    );
}

function SaveConfirmation({
    preview,
    dateLabel,
    open,
    saving,
    onOpenChange,
    onConfirm,
}: {
    preview: Preview;
    dateLabel: string;
    open: boolean;
    saving: boolean;
    onOpenChange: (open: boolean) => void;
    onConfirm: () => void;
}) {
    const [columnsConfirmed, setColumnsConfirmed] = useState(false);
    const [wasOpen, setWasOpen] = useState(open);

    // The tick answers for one opening only: reset while rendering, so a stale one is never painted.
    if (open !== wasOpen) {
        setWasOpen(open);
        setColumnsConfirmed(false);
    }

    const { added, linked, waiting, ignored } = preview.summary;

    return (
        <ConfirmDialog
            open={open}
            onOpenChange={onOpenChange}
            onConfirm={onConfirm}
            processing={saving}
            title="حفظ الكشف؟"
            description={`سيُضاف إلى الهيكل: ${formatNumber(added)}. سيُربط بسجلات موجودة: ${formatNumber(linked)}. سيبقى بانتظار التأكيد: ${formatNumber(waiting)}. أسطر لم تُقرأ: ${formatNumber(ignored)}.`}
            confirmLabel={
                added > 0
                    ? `حفظ وإضافة ${formatNumber(added)} إلى الهيكل`
                    : 'حفظ الكشف'
            }
            confirmDisabled={!columnsConfirmed}
        >
            <ColumnsCheck
                columns={preview.columns}
                dateLabel={dateLabel}
                checked={columnsConfirmed}
                onCheckedChange={setColumnsConfirmed}
            />
            {saving && (
                <p role="status" className="text-sm font-medium">
                    يجري الحفظ. قد يستغرق دقيقة أو أكثر، لا تغلق الصفحة.
                </p>
            )}
        </ConfirmDialog>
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
        <FormActions sticky>
            {errors.general && (
                <div className="w-full">
                    <AppAlert tone="error">{errors.general}</AppAlert>
                </div>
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

export default function SavedListCreate({ maxBytes, maxRows, kinds }: Props) {
    const upload = useListUpload(maxBytes);
    const [confirming, setConfirming] = useState(false);
    const [columnsDirty, setColumnsDirty] = useState(false);
    const { result, busy, errors } = upload;
    const preview = result?.preview;
    const megabytes = Math.floor(maxBytes / (1024 * 1024));
    const dateLabel =
        kinds.find((kind) => kind.value === upload.kind)?.date_label ??
        'التاريخ';

    const askToSave = () => {
        if (!upload.nameMissing()) {
            setConfirming(true);
        }
    };

    const save = () => void upload.save().then(() => setConfirming(false));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={TITLE} />
            <PageContainer>
                <PageHeader
                    title={TITLE}
                    description="ارفع ملف Excel فيه الأسماء، وافحصه، ثم احفظه باسم."
                />

                <ListFields upload={upload} kinds={kinds} />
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
                        labels={columnLabels(dateLabel)}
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
                        missingDate={
                            upload.kind === 'martyrs' &&
                            preview.columns.chosen.date === null
                                ? dateLabel
                                : null
                        }
                    />
                )}

                <ListActions
                    upload={upload}
                    columnsDirty={columnsDirty}
                    onSave={askToSave}
                />

                {preview && (
                    <SaveConfirmation
                        preview={preview}
                        dateLabel={dateLabel}
                        open={confirming}
                        saving={busy === 'save'}
                        onOpenChange={setConfirming}
                        onConfirm={save}
                    />
                )}
            </PageContainer>
        </AppLayout>
    );
}
