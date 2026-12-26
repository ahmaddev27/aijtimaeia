import { Head } from '@inertiajs/react';
import { AppAlert } from '@/components/app-alert';
import { FormActions, FormField, FormSection } from '@/components/form-field';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { CardSkeleton } from '@/components/skeletons';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { formatNumber } from '@/lib/format';
import type { SheetSummary } from '@/lib/sheet-check';
import { index as caseStudiesIndex } from '@/routes/case-studies';
import { index } from '@/routes/sheet-check';
import type { BreadcrumbItem } from '@/types';
import { ColumnsPanel } from './columns-panel';
import { Results } from './results';
import { Summary } from './summary';
import { useSheetCheck } from './use-sheet-check';

type Props = { canExport: boolean; maxBytes: number; maxRows: number };

const TITLE = 'فحص الكشوفات';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'دراسات الحالة', href: caseStudiesIndex() },
    { title: TITLE, href: index() },
];

function announcement(summary: SheetSummary): string {
    return `اكتمل الفحص. استلم ${formatNumber(summary.received)}، لم يستلم ${formatNumber(summary.not_received)}، يحتاج تأكيد ${formatNumber(summary.review)}، غير موجود ${formatNumber(summary.not_found)}.`;
}

export default function SheetCheckPage({
    canExport,
    maxBytes,
    maxRows,
}: Props) {
    const sheet = useSheetCheck(maxBytes);
    const { result, busy, pending } = sheet;
    const response = result?.response;
    const checked = response && !response.needs_columns ? response : null;
    const megabytes = Math.floor(maxBytes / (1024 * 1024));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={TITLE} />
            <PageContainer>
                <PageHeader
                    title={TITLE}
                    description="ارفع ملف Excel فيه أسماء أو أرقام هويات، لتعرف من استلم ومن لم يستلم."
                />

                {sheet.error && <AppAlert tone="error">{sheet.error}</AppAlert>}

                <FormSection title="الملف">
                    <FormField
                        label="ملف Excel"
                        htmlFor="sheet-file"
                        error={sheet.fileError}
                        hint={`حتى ${megabytes} ميغابايت و${formatNumber(maxRows)} اسم. لا نحتفظ بالملف.`}
                        required
                    >
                        <Input
                            key={sheet.inputKey}
                            id="sheet-file"
                            type="file"
                            accept=".xlsx"
                            className="min-h-11"
                            disabled={busy !== null}
                            onChange={(event) =>
                                sheet.pick(event.target.files?.[0] ?? null)
                            }
                        />
                    </FormField>
                </FormSection>

                <p role="status" className="sr-only">
                    {checked && busy !== 'check'
                        ? announcement(checked.summary)
                        : ''}
                </p>

                {busy === 'check' && !result && <CardSkeleton />}

                {result && (
                    <ColumnsPanel
                        key={result.version}
                        response={result.response}
                        busy={busy !== null}
                        onApply={sheet.applyColumns}
                    />
                )}
                {result && checked && (
                    <>
                        <Summary
                            summary={checked.summary}
                            ignored={checked.ignored}
                            version={result.version}
                        />
                        <Results
                            rows={checked.rows}
                            summary={checked.summary}
                            choices={sheet.choices}
                            disabled={busy !== null}
                            onChoose={sheet.choose}
                        />
                    </>
                )}

                <FormActions sticky>
                    {pending > 0 && canExport && (
                        <p className="text-sm text-muted-foreground">
                            حدّث النتيجة قبل التنزيل ليطابق الملف ما تراه.
                        </p>
                    )}
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11"
                        icon={actionIcons.search}
                        loading={busy === 'check'}
                        disabled={busy === 'export'}
                        onClick={sheet.check}
                    >
                        فحص الكشف
                    </Button>
                    {pending > 0 && (
                        <Button
                            type="button"
                            className="min-h-11"
                            icon={actionIcons.apply}
                            loading={busy === 'check'}
                            disabled={busy === 'export'}
                            onClick={sheet.check}
                        >
                            تحديث النتيجة ({pending})
                        </Button>
                    )}
                    {canExport && checked && checked.rows.length > 0 && (
                        <Button
                            type="button"
                            className="min-h-11"
                            icon={actionIcons.exportExcel}
                            loading={busy === 'export'}
                            disabled={busy === 'check' || pending > 0}
                            onClick={sheet.download}
                        >
                            تنزيل Excel
                        </Button>
                    )}
                </FormActions>
            </PageContainer>
        </AppLayout>
    );
}
