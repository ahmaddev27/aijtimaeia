import { Form, Head } from '@inertiajs/react';
import { FormField } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { dashboard } from '@/routes';
import { create, index, store } from '@/routes/admin/users';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'الرئيسية', href: dashboard() },
    { title: 'المستخدمون', href: index() },
    { title: 'مستخدم جديد', href: create() },
];

export default function CreateUser() {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="مستخدم جديد" />

            <div className="max-w-xl space-y-6 p-4">
                <PageHeader
                    title="مستخدم جديد"
                    description="تُنشأ كلمة مرور مؤقتة تظهر مرة واحدة، ويُطلب من المستخدم تغييرها عند أول دخول."
                />

                <Form {...store.form()} className="space-y-5">
                    {({ errors, processing }) => (
                        <>
                            <FormField
                                label="الاسم"
                                htmlFor="name"
                                error={errors.name}
                                required
                            >
                                <Input id="name" name="name" required />
                            </FormField>

                            <FormField
                                label="اسم المستخدم"
                                htmlFor="username"
                                error={errors.username}
                                hint="أحرف إنجليزية وأرقام والرموز . _ - فقط."
                                required
                            >
                                <Input
                                    id="username"
                                    name="username"
                                    dir="ltr"
                                    className="text-start"
                                    autoComplete="off"
                                    required
                                />
                            </FormField>

                            <Button disabled={processing}>
                                إنشاء المستخدم
                            </Button>
                        </>
                    )}
                </Form>
            </div>
        </AppLayout>
    );
}
