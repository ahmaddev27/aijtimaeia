import { Head, Link, usePage } from '@inertiajs/react';
import { ActionIcon } from '@/components/action-icon';
import { AppAlert } from '@/components/app-alert';
import { LtrText } from '@/components/ltr-text';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { edit, index, show } from '@/routes/martyrs';
import type { BreadcrumbItem } from '@/types';
import { LinkStatusBadge } from './link-status-badge';
import { PendingReview } from './pending-review';
import { RecordSections, UpdateRecord } from './record-sections';
import type { MartyrDetail, PendingUpdate, UpdateHistory } from './types';

type Props = {
    martyr: MartyrDetail;
    pending: PendingUpdate | null;
    history: UpdateHistory[];
    can: { manage: boolean };
    status?: string | null;
};

export default function MartyrShow({
    martyr,
    pending,
    history,
    can,
    status,
}: Props) {
    // A second decision on the same update comes back to a page where its buttons are already gone.
    const decisionError = usePage().props.errors?.update;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'بيانات الشهداء', href: index() },
        { title: 'سجل شهيد', href: show(martyr.id) },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="سجل شهيد" />
            <PageContainer>
                {status && <AppAlert tone="success">{status}</AppAlert>}
                {decisionError && (
                    <AppAlert tone="error">{decisionError}</AppAlert>
                )}
                <PageHeader
                    title="سجل شهيد"
                    description={
                        <>
                            رقم الهوية:{' '}
                            <LtrText>{martyr.national_id ?? '—'}</LtrText>
                        </>
                    }
                    actions={
                        <>
                            <LinkStatusBadge status={martyr.link_status} />
                            {can.manage && !pending && (
                                <Button asChild className="min-h-11">
                                    <Link href={edit(martyr.id)}>
                                        <ActionIcon name="edit" />
                                        تعديل
                                    </Link>
                                </Button>
                            )}
                        </>
                    }
                />
                {martyr.id_problem && (
                    <AppAlert tone="warning" title={martyr.id_problem}>
                        لا تستطيع الأسرة فتح الرابط بالهوية الصحيحة قبل تصحيح
                        الرقم هنا.
                    </AppAlert>
                )}
                {martyr.import_note && (
                    <AppAlert title="من ملف الاستيراد">
                        {martyr.import_note}
                    </AppAlert>
                )}
                {pending && (
                    <PendingReview
                        pending={pending}
                        stored={martyr}
                        canDecide={can.manage}
                    />
                )}
                <RecordSections martyr={martyr} />
                <UpdateRecord history={history} />
            </PageContainer>
        </AppLayout>
    );
}
