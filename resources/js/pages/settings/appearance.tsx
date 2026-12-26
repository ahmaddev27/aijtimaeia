import { Head } from '@inertiajs/react';
import AppearanceTabs from '@/components/appearance-tabs';
import { FormSection } from '@/components/form-field';
import { PwaAppSection } from '@/components/pwa-app-section';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { edit as editAppearance } from '@/routes/appearance';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'إعدادات المظهر',
        href: editAppearance(),
    },
];

export default function Appearance() {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="إعدادات المظهر" />

            <SettingsLayout>
                <FormSection
                    title="إعدادات المظهر"
                    description="غيّر مظهر النظام في حسابك"
                >
                    <AppearanceTabs />
                </FormSection>
                <PwaAppSection />
            </SettingsLayout>
        </AppLayout>
    );
}
