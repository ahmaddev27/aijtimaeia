import { Head } from '@inertiajs/react';
import { DatabaseBackup, FileSpreadsheet, ShieldAlert } from 'lucide-react';
import type { ReactNode } from 'react';
import { DownloadButton } from '@/components/download-button';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import AppLayout from '@/layouts/app-layout';
import { dashboard } from '@/routes';
import { excel, index, sql } from '@/routes/admin/data-copy';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'الرئيسية', href: dashboard() },
    { title: 'نسخة من البيانات', href: index() },
];

type CopyOptionProps = {
    title: string;
    description: string;
    action: ReactNode;
};

function CopyOption({ title, description, action }: CopyOptionProps) {
    return (
        <section className="flex flex-col gap-3 rounded-lg border p-4">
            <h2 className="text-lg font-semibold">{title}</h2>
            <p className="text-muted-foreground text-sm">{description}</p>
            <div className="mt-auto">{action}</div>
        </section>
    );
}

export default function DataCopyIndex() {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="نسخة من البيانات" />

            <PageContainer>
                <PageHeader
                    title="نسخة من البيانات"
                    description="تنزيل سجل الهيكل والجداول المرجعية كاملاً. للتنزيل فقط، ولا يوجد استيراد من هذه الصفحة."
                />

                <Alert>
                    <ShieldAlert aria-hidden="true" />
                    <AlertTitle>بيانات شخصية حقيقية</AlertTitle>
                    <AlertDescription>
                        الملفان يحويان بيانات شخصية حقيقية. احفظهما في مكان آمن،
                        ولا ترسلهما بالبريد أو تتركهما على جهاز مشترك، واحذفهما
                        بعد الانتهاء منهما. يُطلب منك تأكيد كلمة المرور قبل
                        التنزيل، وكل تنزيل يُسجَّل في سجل التدقيق.
                    </AlertDescription>
                </Alert>

                <div className="grid gap-4 md:grid-cols-2">
                    <CopyOption
                        title="ملف Excel"
                        description="سبع شيتات: الهيكل، الأدوار التنظيمية، المحافظات، القواطع، المناطق، المهام، اللجان. المحذوفون من الهيكل غير مشمولين."
                        action={
                            <DownloadButton
                                href={excel.url()}
                                newTab
                                icon={FileSpreadsheet}
                                className="w-full sm:w-auto"
                            >
                                تنزيل Excel
                            </DownloadButton>
                        }
                    />
                    <CopyOption
                        title="ملف SQL"
                        description="نسخة طبق الأصل من ثمانية جداول بهيكلها وسجلاتها، المحذوفة منها أيضاً، في ملف مضغوط بصيغة gzip."
                        action={
                            <DownloadButton
                                href={sql.url()}
                                newTab
                                icon={DatabaseBackup}
                                className="w-full sm:w-auto"
                            >
                                تنزيل SQL
                            </DownloadButton>
                        }
                    />
                </div>
            </PageContainer>
        </AppLayout>
    );
}
