import { Head, Link, usePage } from '@inertiajs/react';
import { ActionIcon } from '@/components/action-icon';
import { MemberRequestDetails } from '@/components/member-request-details';
import { PageContainer } from '@/components/page-container';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { index, show } from '@/routes/governorate/member-requests';
import type { BreadcrumbItem } from '@/types';
import { RequestStatusBadge } from './request-status-badge';
import { ReviewActions } from './review-actions';
import { SentBadge } from './sent-badge';
import type { MemberRequestDetail } from './types';

type Props = { memberRequest: MemberRequestDetail };

export default function MemberRequestShow({ memberRequest: row }: Props) {
    const { auth } = usePage().props;
    const canReview =
        row.can_decide && auth.permissions.includes('member_requests.review');
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'طلبات المساعدة', href: index() },
        { title: row.full_name, href: show(row.id) },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`طلب ${row.full_name}`} />

            <PageContainer>
                <div className="flex flex-wrap items-center gap-x-3 gap-y-3">
                    <h1 className="text-xl font-bold tracking-tight">
                        طلب {row.full_name}
                    </h1>
                    <RequestStatusBadge
                        status={row.status}
                        label={row.status_label}
                    />
                    {row.sent && <SentBadge />}
                    <div className="flex w-full flex-wrap items-center gap-2 sm:ms-auto sm:w-auto">
                        {canReview && <ReviewActions requestId={row.id} />}
                        <Button
                            asChild
                            variant="outline"
                            className="min-h-11"
                        >
                            <Link href={index()}>
                                <ActionIcon name="back" />
                                العودة إلى القائمة
                            </Link>
                        </Button>
                    </div>
                </div>

                <MemberRequestDetails row={row} />
            </PageContainer>
        </AppLayout>
    );
}
