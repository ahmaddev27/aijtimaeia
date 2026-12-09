import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index, update } from '@/routes/admin/member-intake';
import type { BreadcrumbItem } from '@/types';

type Governorate = { id: number; name: string; intake_open: boolean };

type Props = { governorates: Governorate[] };

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'الرئيسية', href: dashboard() },
    { title: 'استقبال الطلبات', href: index() },
];

export default function MemberIntakeIndex({ governorates }: Props) {
    const [pending, setPending] = useState<number | null>(null);

    const toggle = (governorate: Governorate) =>
        router.put(
            update.url(governorate.id),
            { open: !governorate.intake_open },
            {
                preserveScroll: true,
                onStart: () => setPending(governorate.id),
                onFinish: () => setPending(null),
            },
        );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="استقبال الطلبات" />

            <PageContainer>
                <PageHeader
                    title="استقبال الطلبات"
                    description="حين يكون الاستقبال موقوفاً لا يُقبل أي طلب جديد من رابط الأعضاء لهذه المحافظة. المحافظة مغلقة إلى أن تُفتح."
                />

                {governorates.length === 0 ? (
                    <EmptyState
                        title="لا توجد محافظة تتحكم باستقبالها"
                        description="اطلب من مدير النظام ربط حسابك بمحافظة."
                    />
                ) : (
                    <ul className="grid gap-3 sm:grid-cols-2">
                        {governorates.map((governorate) => (
                            <li
                                key={governorate.id}
                                className="flex items-center justify-between gap-3 rounded-lg border p-4"
                            >
                                <div className="space-y-1">
                                    <p className="font-medium">
                                        {governorate.name}
                                    </p>
                                    <Badge
                                        variant={
                                            governorate.intake_open
                                                ? 'success'
                                                : 'neutral'
                                        }
                                    >
                                        {governorate.intake_open
                                            ? 'الاستقبال مفتوح'
                                            : 'الاستقبال موقوف'}
                                    </Badge>
                                </div>
                                <button
                                    type="button"
                                    role="switch"
                                    aria-checked={governorate.intake_open}
                                    aria-label={`استقبال الطلبات لـ ${governorate.name}`}
                                    disabled={pending === governorate.id}
                                    onClick={() => toggle(governorate)}
                                    className={cn(
                                        'relative h-8 w-14 shrink-0 rounded-full border transition-colors after:absolute after:inset-x-0 after:-inset-y-1.5 after:content-[""] disabled:opacity-50',
                                        governorate.intake_open
                                            ? 'border-green-700 bg-green-600'
                                            : 'border-input bg-muted',
                                    )}
                                >
                                    <span
                                        aria-hidden="true"
                                        className={cn(
                                            'absolute top-0.5 size-6 rounded-full bg-white shadow transition-all',
                                            governorate.intake_open
                                                ? 'end-0.5'
                                                : 'start-0.5',
                                        )}
                                    />
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
            </PageContainer>
        </AppLayout>
    );
}
