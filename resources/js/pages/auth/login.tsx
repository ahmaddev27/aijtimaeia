import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { LoginInstall } from '@/components/login-install';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { actionIcons } from '@/lib/action-icons';
import { store } from '@/routes/login';

type Props = {
    status?: string;
};

export default function Login({ status }: Props) {
    return (
        <AuthLayout
            title="تسجيل الدخول"
            description="أدخل اسم المستخدم وكلمة المرور للدخول إلى حسابك"
        >
            <Head title="تسجيل الدخول" />

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <div className="grid gap-6">
                        <div className="grid gap-2">
                            <Label htmlFor="username">اسم المستخدم</Label>
                            <Input
                                id="username"
                                type="text"
                                name="username"
                                dir="ltr"
                                className="text-start"
                                required
                                autoFocus
                                tabIndex={1}
                                autoComplete="username"
                                autoCapitalize="none"
                                spellCheck={false}
                            />
                            <InputError message={errors.username} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password">كلمة المرور</Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                required
                                tabIndex={2}
                                autoComplete="current-password"
                            />
                            <InputError message={errors.password} />
                        </div>

                        <Label
                            htmlFor="remember"
                            className="flex min-h-11 cursor-pointer items-center gap-3"
                        >
                            <Checkbox
                                id="remember"
                                name="remember"
                                value="1"
                                className="size-6"
                                tabIndex={3}
                                data-test="remember-checkbox"
                            />
                            <span>تذكرني</span>
                        </Label>

                        <Button
                            type="submit"
                            className="mt-4 w-full"
                            icon={actionIcons.login}
                            tabIndex={4}
                            loading={processing}
                            data-test="login-button"
                        >
                            دخول
                        </Button>
                    </div>
                )}
            </Form>

            <LoginInstall />

            {status && (
                <div className="mb-4 text-center text-sm font-medium text-green-600">
                    {status}
                </div>
            )}
        </AuthLayout>
    );
}
