import { Head } from '@inertiajs/react';
import { AppAlert } from '@/components/app-alert';
import { FormActions } from '@/components/form-field';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { FileCard } from '@/components/sheet/file-card';
import { CardSkeleton } from '@/components/skeletons';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { formatNumber } from '@/lib/format';
import { COLUMN_LABELS } from '@/lib/saved-lists';
import { STRUCTURE_ROLES } from '@/lib/structure-check';
import type { StructureSummary } from '@/lib/structure-check';
import { ColumnsPanel } from '@/pages/sheet-check/columns-panel';
import { index } from '@/routes/structure-check';
import type { BreadcrumbItem } from '@/types';
import { Results } from './results';
import { useStructureCheck } from './use-structure-check';

type Props = { canExport: boolean; maxBytes: number; maxRows: number };

const TITLE = 'فحص الكشوفات على الهيكل';

const breadcrumbs: BreadcrumbItem[] = [{ title: TITLE, href: index() }];

function announcement(summary: StructureSummary): string {
    return `اكتمل الفحص. مطابق ${formatNumber(summary.ok)}، فيه اختلاف ${formatNumber(summary.differs)}، غير موجود ${formatNumber(summary.missing)}، يحتاج اختيار ${formatNumber(summary.choose)}.`;
}

export default function StructureCheckPage({
    canExport,
    maxBytes,
    maxRows,
}: Props) {
    const check = useStructureCheck(maxBytes);
    const { result, busy } = check;
    const response = result?.response;
    const checked = response && !response.needs_columns ? response : null;
    const megabytes = Math.floor(maxBytes / (1024 * 1024));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={TITLE} />
            <PageContainer>
                <PageHeader
                    title={TITLE}
                    description="ارفع ملف Excel لمقارنة الهوية والاسم والبيانات التنظيمية بما هو مسجل في الهيكل."
                />

                {check.error && <AppAlert tone="error">{check.error}</AppAlert>}

                <FileCard
                    inputKey={check.inputKey}
                    error={check.fileError}
                    hint={`حتى ${megabytes} ميغابايت و${formatNumber(maxRows)} اسم. لا نحتفظ بالملف.`}
                    disabled={busy !== null}
                    onPick={check.pick}
                />

                <p role="status" className="sr-only">
                    {checked && busy !== 'check'
                        ? announcement(checked.summary)
                        : ''}
                </p>

                {busy === 'check' && !result && <CardSkeleton />}

                {result && (
                    <ColumnsPanel
                        key={result.version}
                        roles={STRUCTURE_ROLES}
                        labels={COLUMN_LABELS}
                        response={result.response}
                        busy={busy !== null}
                        namesEveryColumn
                        onApply={check.applyColumns}
                    />
                )}
                {result && checked && (
                    <Results
                        key={result.version}
                        response={checked}
                        version={result.version}
                    />
                )}

                <FormActions sticky flush>
                    <Button
                        type="button"
                        variant={checked ? 'outline' : 'default'}
                        className="min-h-11"
                        icon={actionIcons.search}
                        loading={busy === 'check'}
                        disabled={busy === 'export'}
                        onClick={check.check}
                    >
                        فحص الكشف
                    </Button>
                    {canExport && checked && checked.summary.rows > 0 && (
                        <Button
                            type="button"
                            className="min-h-11"
                            icon={actionIcons.exportExcel}
                            loading={busy === 'export'}
                            disabled={busy === 'check'}
                            onClick={check.download}
                        >
                            تنزيل Excel
                        </Button>
                    )}
                </FormActions>
            </PageContainer>
        </AppLayout>
    );
}
