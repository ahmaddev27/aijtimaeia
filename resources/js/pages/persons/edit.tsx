import { Head } from '@inertiajs/react';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { PersonForm } from '@/components/persons/person-form';
import type { PersonFormValues } from '@/components/persons/person-form';
import AppLayout from '@/layouts/app-layout';
import type { Lookups } from '@/lib/persons';
import { edit, index, show, update } from '@/routes/persons';
import type { BreadcrumbItem } from '@/types';

type Props = { person: PersonFormValues & { id: number }; lookups: Lookups };

export default function EditPerson({ person, lookups }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'الاستعلام', href: index() },
        { title: person.full_name, href: show(person.id) },
        { title: 'تعديل', href: edit(person.id) },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="تعديل بيانات الشخص" />
            <PageContainer>
                <PageHeader
                    title="تعديل بيانات الشخص"
                    description="تُسجَّل القيم القديمة والجديدة في سجل التعديلات."
                />
                <PersonForm
                    action={update.form(person.id)}
                    values={person}
                    lookups={lookups}
                    submitLabel="حفظ التعديلات"
                    cancelHref={show(person.id).url}
                />
            </PageContainer>
        </AppLayout>
    );
}
