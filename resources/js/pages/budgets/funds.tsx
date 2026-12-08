import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { FormField } from '@/components/form-field';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { index } from '@/routes/budgets';
import { index as fundsIndex, store, update } from '@/routes/budgets/funds';
import type { BreadcrumbItem } from '@/types';
import type { BudgetFund } from './types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'موازنات المحافظات', href: index() },
    { title: 'الصناديق', href: fundsIndex.url() },
];

function AddFundForm() {
    const { errors } = usePage().props;
    const [name, setName] = useState('');
    const [processing, setProcessing] = useState(false);

    const submit = () =>
        router.post(
            store.url(),
            { name },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => setName(''),
            },
        );

    return (
        <form
            aria-label="إضافة صندوق"
            className="grid gap-4 rounded-lg border p-4 md:grid-cols-2"
            onSubmit={(event) => {
                event.preventDefault();
                submit();
            }}
        >
            <FormField
                label="اسم الصندوق"
                htmlFor="fund-name"
                error={errors.name}
                required
            >
                <Input
                    id="fund-name"
                    maxLength={150}
                    value={name}
                    onChange={(event) => setName(event.target.value)}
                />
            </FormField>
            <div className="flex items-end">
                <Button
                    type="submit"
                    className="min-h-11"
                    icon={actionIcons.add}
                    loading={processing}
                >
                    إضافة صندوق
                </Button>
            </div>
        </form>
    );
}

function FundRow({ fund }: { fund: BudgetFund }) {
    const [processing, setProcessing] = useState(false);

    const toggle = () =>
        router.patch(
            update.url({ fund: fund.id }),
            { is_active: !fund.is_active },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
            },
        );

    return (
        <li className="flex flex-wrap items-center justify-between gap-3 p-3">
            <span className="font-medium">{fund.name}</span>
            <span className="flex items-center gap-3">
                <Badge variant={fund.is_active ? 'success' : 'neutral'}>
                    {fund.is_active ? 'مفعّل' : 'معطّل'}
                </Badge>
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11"
                    icon={
                        fund.is_active
                            ? actionIcons.disableUser
                            : actionIcons.enableUser
                    }
                    loading={processing}
                    aria-label={`${fund.is_active ? 'تعطيل' : 'تفعيل'} ${fund.name}`}
                    onClick={toggle}
                >
                    {fund.is_active ? 'تعطيل' : 'تفعيل'}
                </Button>
            </span>
        </li>
    );
}

export default function Funds({ funds }: { funds: BudgetFund[] }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="الصناديق" />
            <PageContainer>
                <PageHeader
                    title="الصناديق"
                    description="بنود مالية خارج المحافظات. الصندوق لا يُحذف، يُعطَّل فقط."
                />
                <AddFundForm />
                {funds.length === 0 ? (
                    <EmptyState title="لا توجد صناديق" />
                ) : (
                    <ul
                        aria-label="قائمة الصناديق"
                        className="divide-y rounded-lg border"
                    >
                        {funds.map((fund) => (
                            <FundRow key={fund.id} fund={fund} />
                        ))}
                    </ul>
                )}
            </PageContainer>
        </AppLayout>
    );
}
