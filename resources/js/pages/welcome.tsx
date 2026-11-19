import { Head, Link, usePage } from '@inertiajs/react';
import { dashboard, login } from '@/routes';

export default function Welcome() {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="الرئيسية" />
            <main className="flex min-h-screen flex-col items-center justify-center gap-6 bg-background p-6 text-center text-foreground">
                <h1 className="text-3xl font-bold">
                    نظام إدارة صرف المساعدات الاجتماعية
                </h1>
                <p className="max-w-prose text-muted-foreground">
                    لجنة الشؤون الاجتماعية: سجل الأشخاص، دراسات الحالة، والصرف.
                </p>
                <Link
                    href={auth.user ? dashboard() : login()}
                    className="inline-block rounded-md bg-primary px-6 py-2 text-primary-foreground"
                >
                    {auth.user ? 'لوحة التحكم' : 'تسجيل الدخول'}
                </Link>
            </main>
        </>
    );
}
