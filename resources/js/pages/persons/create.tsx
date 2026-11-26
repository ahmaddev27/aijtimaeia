import { Head, router } from '@inertiajs/react';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { PersonForm } from '@/components/persons/person-form';
import { Button } from '@/components/ui/button';
import { useBusy } from '@/hooks/use-busy';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import type { Lookups } from '@/lib/persons';
import { create, index, restore, store } from '@/routes/persons';
import type { BreadcrumbItem } from '@/types';

type Props = { lookups: Lookups; restorable_person_id: number | null };

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'الاستعلام', href: index() },
    { title: 'إضافة شخص', href: create() },
];

export default function CreatePerson({ lookups, restorable_person_id }: Props) {
    const restoring = useBusy();

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="إضافة شخص" />
            <PageContainer>
                <PageHeader
                    title="إضافة شخص"
                    description="يُسجَّل الشخص كإدخال يدوي، ويظهر في الاستعلام فوراً."
                />
                {restorable_person_id !== null && (
                    <div className="flex flex-wrap items-center gap-3 rounded-md border p-3">
                        <span>هذه الهوية تعود لشخص محذوف سابقاً.</span>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11"
                            icon={actionIcons.revert}
                            loading={restoring.busy}
                            onClick={() =>
                                router.post(
                                    restore.url(restorable_person_id),
                                    {},
                                    restoring.handlers,
                                )
                            }
                        >
                            استعادة الشخص المحذوف
                        </Button>
                    </div>
                )}
                <PersonForm
                    action={store.form()}
                    lookups={lookups}
                    submitLabel="إضافة"
                    cancelHref={index().url}
                />
            </PageContainer>
        </AppLayout>
    );
}
