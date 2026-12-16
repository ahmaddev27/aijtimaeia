import { Head, Link } from '@inertiajs/react';
import { FormSection } from '@/components/form-field';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { edit as editProfile } from '@/routes/profile';
import { edit } from '@/routes/security';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'إعدادات الأمان',
        href: edit(),
    },
];

export default function Security() {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="إعدادات الأمان" />

            <SettingsLayout>
                <FormSection
                    title="كلمة المرور"
                    description="يُحمى حسابك بكلمة المرور، وتُقفل المحاولات الخاطئة المتكررة مؤقتاً."
                >
                    <p className="text-sm text-muted-foreground">
                        لتغيير كلمة المرور افتح{' '}
                        <Link
                            href={editProfile()}
                            className="font-medium text-primary underline-offset-4 hover:underline"
                        >
                            الملف الشخصي
                        </Link>
                        .
                    </p>
                </FormSection>
            </SettingsLayout>
        </AppLayout>
    );
}
