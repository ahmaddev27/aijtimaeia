import { Head, Link } from '@inertiajs/react';
import { ActionIcon } from '@/components/action-icon';
import { MemberRequestDetails } from '@/components/member-request-details';
import { PageContainer } from '@/components/page-container';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import type { MemberRequestDetail } from '@/pages/governorate/member-requests/types';
import { index, show } from '@/routes/incoming-letters';
import { show as requestShow } from '@/routes/incoming-letters/requests';
import type { BreadcrumbItem } from '@/types';

type Props = { letterId: number; memberRequest: MemberRequestDetail };

export default function IncomingLetterRequest({
    letterId,
    memberRequest: row,
}: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'الكتب الواردة من المحافظات', href: index() },
        { title: 'الكتاب', href: show(letterId) },
        {
            title: row.full_name,
            href: requestShow.url({ letter: letterId, memberRequest: row.id }),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`طلب ${row.full_name}`} />
            <PageContainer>
                <div className="flex flex-wrap items-center gap-x-3 gap-y-3">
                    <h1 className="text-xl font-bold tracking-tight">
                        طلب {row.full_name}
                    </h1>
                    <Button
                        asChild
                        variant="outline"
                        className="min-h-11 w-full sm:ms-auto sm:w-auto"
                    >
                        <Link href={show(letterId)}>
                            <ActionIcon name="back" />
                            العودة إلى الكتاب
                        </Link>
                    </Button>
                </div>

                <MemberRequestDetails row={row} />
            </PageContainer>
        </AppLayout>
    );
}
