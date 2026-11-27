import { Transition } from '@headlessui/react';
import { Form, Head, usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import { AppAlert } from '@/components/app-alert';
import { FormField, FormSection } from '@/components/form-field';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { actionIcons } from '@/lib/action-icons';
import { edit } from '@/routes/profile';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'الملف الشخصي',
        href: edit(),
    },
];

export default function Profile({
    mustChangePassword,
}: {
    mustChangePassword: boolean;
}) {
    const { auth } = usePage().props;
    const passwordInput = useRef<HTMLInputElement>(null);
    const currentPasswordInput = useRef<HTMLInputElement>(null);

    useEffect(() => {
        if (mustChangePassword) {
            currentPasswordInput.current?.focus();
        }
    }, [mustChangePassword]);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="الملف الشخصي" />

            <SettingsLayout
                notice={
                    mustChangePassword && (
                        <AppAlert
                            tone="warning"
                            title="مطلوب تغيير كلمة المرور"
                        >
                            هذا أول دخول لك أو أعاد مدير النظام تعيين كلمة
                            مرورك. غيّر كلمة المرور الآن لتتمكن من استخدام
                            النظام.
                        </AppAlert>
                    )
                }
            >
                <FormSection
                    title="معلومات الحساب"
                    description="يُنشئ مدير النظام الحسابات ويعدّلها."
                >
                    <div className="grid gap-2">
                        <Label htmlFor="name">الاسم</Label>
                        <Input id="name" value={auth.user.name} readOnly />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="username">اسم المستخدم</Label>
                        <Input
                            id="username"
                            dir="ltr"
                            className="text-start"
                            value={auth.user.username}
                            readOnly
                        />
                    </div>
                </FormSection>

                <FormSection
                    title="تغيير كلمة المرور"
                    description={
                        mustChangePassword
                            ? 'يجب تغيير كلمة المرور قبل متابعة استخدام النظام.'
                            : '10 أحرف على الأقل، وتحتوي حروفاً وأرقاماً.'
                    }
                >
                    <Form
                        {...ProfileController.updatePassword.form()}
                        options={{ preserveScroll: true }}
                        resetOnError={[
                            'password',
                            'password_confirmation',
                            'current_password',
                        ]}
                        resetOnSuccess
                        onError={(errors) => {
                            if (errors.password) {
                                passwordInput.current?.focus();
                            }

                            if (errors.current_password) {
                                currentPasswordInput.current?.focus();
                            }
                        }}
                        className="space-y-6"
                    >
                        {({ errors, processing, recentlySuccessful }) => (
                            <>
                                <FormField
                                    label="كلمة المرور الحالية"
                                    htmlFor="current_password"
                                    error={errors.current_password}
                                >
                                    <PasswordInput
                                        id="current_password"
                                        ref={currentPasswordInput}
                                        name="current_password"
                                        className="w-full"
                                        autoComplete="current-password"
                                    />
                                </FormField>

                                <FormField
                                    label="كلمة المرور الجديدة"
                                    htmlFor="password"
                                    error={errors.password}
                                >
                                    <PasswordInput
                                        id="password"
                                        ref={passwordInput}
                                        name="password"
                                        className="w-full"
                                        autoComplete="new-password"
                                    />
                                </FormField>

                                <FormField
                                    label="تأكيد كلمة المرور الجديدة"
                                    htmlFor="password_confirmation"
                                    error={errors.password_confirmation}
                                >
                                    <PasswordInput
                                        id="password_confirmation"
                                        name="password_confirmation"
                                        className="w-full"
                                        autoComplete="new-password"
                                    />
                                </FormField>

                                <div className="flex items-center justify-end gap-4">
                                    <Transition
                                        show={recentlySuccessful}
                                        enter="transition ease-in-out"
                                        enterFrom="opacity-0"
                                        leave="transition ease-in-out"
                                        leaveTo="opacity-0"
                                    >
                                        <p className="text-sm text-muted-foreground">
                                            تم الحفظ
                                        </p>
                                    </Transition>

                                    <Button
                                        icon={actionIcons.save}
                                        loading={processing}
                                        data-test="update-password-button"
                                    >
                                        حفظ كلمة المرور
                                    </Button>
                                </div>
                            </>
                        )}
                    </Form>
                </FormSection>
            </SettingsLayout>
        </AppLayout>
    );
}
