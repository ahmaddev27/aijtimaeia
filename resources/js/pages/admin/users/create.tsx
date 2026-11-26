import { Form, Head, Link } from '@inertiajs/react';
import { ActionIcon } from '@/components/action-icon';
import {
    FormActions,
    FormField,
    FormGrid,
    FormSection,
} from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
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

            <div className="max-w-3xl space-y-6 p-4">
                <PageHeader
                    title="مستخدم جديد"
                    description="تُنشأ كلمة مرور مؤقتة تظهر مرة واحدة، ويُطلب من المستخدم تغييرها عند أول دخول."
                />

                <Form {...store.form()} className="grid gap-6">
                    {({ errors, processing }) => (
                        <>
                            <FormSection title="بيانات المستخدم">
                                <FormGrid>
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
                                </FormGrid>
                            </FormSection>

                            <FormActions>
                                <Button asChild variant="outline">
                                    <Link href={index()}>
                                        <ActionIcon name="cancel" />
                                        إلغاء
                                    </Link>
                                </Button>
                                <Button
                                    icon={actionIcons.addPerson}
                                    loading={processing}
                                >
                                    إنشاء المستخدم
                                </Button>
                            </FormActions>
                        </>
                    )}
                </Form>
            </div>
        </AppLayout>
    );
}
