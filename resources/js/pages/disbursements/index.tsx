import { Head, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useBusy } from '@/hooks/use-busy';
import AppLayout from '@/layouts/app-layout';
import { toWesternDigits } from '@/lib/format';
import { index } from '@/routes/disbursements';
import type { BreadcrumbItem } from '@/types';
import { CaseStudyCard } from './card';
import type { StudyCard } from './card';

type Props = { number: string; searched: boolean; card: StudyCard | null };

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'الاعتماد والصرف', href: index() },
];

export default function DisbursementSearch({ number, searched, card }: Props) {
    const [value, setValue] = useState(number);
    const { busy, handlers } = useBusy();

    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            index.url({ query: { number: value.trim() } }),
            {},
            { preserveState: true, ...handlers },
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="الاعتماد والصرف" />
            <div className="max-w-3xl space-y-4 p-4">
                <PageHeader
                    title="الاعتماد والصرف"
                    description="اكتب رقم الصادر («15» للسنة الحالية أو «15/2026») لتظهر بطاقة الدراسة."
                />
                <form onSubmit={submit} className="flex gap-2">
                    <Input
                        value={value}
                        onChange={(event) =>
                            setValue(
                                toWesternDigits(event.target.value).replace(
                                    /[^\d/]/g,
                                    '',
                                ),
                            )
                        }
                        inputMode="numeric"
                        autoComplete="off"
                        aria-label="رقم الصادر"
                        placeholder="15/2026"
                        className="min-h-11"
                        autoFocus
                    />
                    <Button type="submit" className="min-h-11" loading={busy}>
                        <Search />
                        بحث
                    </Button>
                </form>
                {card && <CaseStudyCard card={card} />}
                {searched && !card && (
                    <EmptyState title="لا توجد دراسة بهذا الرقم" />
                )}
            </div>
        </AppLayout>
    );
}
