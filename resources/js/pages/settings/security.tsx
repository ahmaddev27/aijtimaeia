import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import { FormSection } from '@/components/form-field';
import TwoFactorRecoveryCodes from '@/components/two-factor-recovery-codes';
import TwoFactorSetupModal from '@/components/two-factor-setup-modal';
import { Button } from '@/components/ui/button';
import { useTwoFactorAuth } from '@/hooks/use-two-factor-auth';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { actionIcons } from '@/lib/action-icons';
import { edit } from '@/routes/security';
import { disable, enable } from '@/routes/two-factor';
import type { BreadcrumbItem } from '@/types';

type Props = {
    canManageTwoFactor?: boolean;
    requiresConfirmation?: boolean;
    twoFactorEnabled?: boolean;
};

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'إعدادات الأمان',
        href: edit(),
    },
];

export default function Security({
    canManageTwoFactor = false,
    requiresConfirmation = false,
    twoFactorEnabled = false,
}: Props) {
    const {
        qrCodeSrc,
        hasSetupData,
        manualSetupKey,
        clearSetupData,
        fetchSetupData,
        recoveryCodesList,
        fetchRecoveryCodes,
        errors,
    } = useTwoFactorAuth();
    const [showSetupModal, setShowSetupModal] = useState<boolean>(false);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="إعدادات الأمان" />

            <SettingsLayout>
                {canManageTwoFactor && (
                    <FormSection
                        title="التحقق بخطوتين"
                        description="إدارة إعدادات التحقق بخطوتين. هو إلزامي لكل مستخدم غير مُعفى."
                    >
                        {twoFactorEnabled ? (
                            <div className="flex flex-col items-start justify-start space-y-4">
                                <p className="text-sm text-muted-foreground">
                                    سيُطلب منك رمز آمن عند كل دخول، تجده في تطبيق
                                    المصادقة على هاتفك.
                                </p>

                                <div className="relative inline">
                                    <Form {...disable.form()}>
                                        {({ processing }) => (
                                            <Button
                                                variant="soft-destructive"
                                                type="submit"
                                                icon={actionIcons.reset2fa}
                                                loading={processing}
                                            >
                                                تعطيل التحقق بخطوتين
                                            </Button>
                                        )}
                                    </Form>
                                </div>

                                <TwoFactorRecoveryCodes
                                    recoveryCodesList={recoveryCodesList}
                                    fetchRecoveryCodes={fetchRecoveryCodes}
                                    errors={errors}
                                />
                            </div>
                        ) : (
                            <div className="flex flex-col items-start justify-start space-y-4">
                                <p className="text-sm text-muted-foreground">
                                    عند تفعيل التحقق بخطوتين سيُطلب منك رمز عند
                                    كل دخول، تجده في تطبيق المصادقة على هاتفك.
                                </p>

                                <div>
                                    {hasSetupData ? (
                                        <Button
                                            icon={actionIcons.requireTwoFactor}
                                            onClick={() =>
                                                setShowSetupModal(true)
                                            }
                                        >
                                            متابعة الإعداد
                                        </Button>
                                    ) : (
                                        <Form
                                            {...enable.form()}
                                            onSuccess={() =>
                                                setShowSetupModal(true)
                                            }
                                        >
                                            {({ processing }) => (
                                                <Button
                                                    type="submit"
                                                    icon={
                                                        actionIcons.requireTwoFactor
                                                    }
                                                    loading={processing}
                                                >
                                                    تفعيل التحقق بخطوتين
                                                </Button>
                                            )}
                                        </Form>
                                    )}
                                </div>
                            </div>
                        )}

                        <TwoFactorSetupModal
                            isOpen={showSetupModal}
                            onClose={() => setShowSetupModal(false)}
                            requiresConfirmation={requiresConfirmation}
                            twoFactorEnabled={twoFactorEnabled}
                            qrCodeSrc={qrCodeSrc}
                            manualSetupKey={manualSetupKey}
                            clearSetupData={clearSetupData}
                            fetchSetupData={fetchSetupData}
                            errors={errors}
                        />
                    </FormSection>
                )}
            </SettingsLayout>
        </AppLayout>
    );
}
