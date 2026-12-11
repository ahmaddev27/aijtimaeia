import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { ActionIcon } from '@/components/action-icon';
import { AppAlert } from '@/components/app-alert';
import { EmptyState } from '@/components/empty-state';
import { FilterSelect } from '@/components/filter-bar';
import { ListPager } from '@/components/list-pager';
import { ListTable, Td, Th } from '@/components/list-table';
import { LtrText } from '@/components/ltr-text';
import { MobileList } from '@/components/mobile-list';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { useConfirm } from '@/hooks/use-confirm';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { toOptions } from '@/lib/select-value';
import { dashboard } from '@/routes';
import { create, index, store } from '@/routes/external-case-batches';
import type { BreadcrumbItem, PageErrors } from '@/types';
import type { NamedItem } from '../types';
import type { Paging } from './types';

type Candidate = {
    id: number;
    number: string;
    person_name: string | null;
    family_size: number;
    amount_text: string;
    letter_date: string | null;
};

type Props = {
    candidates: Paging & { data: Candidate[]; governorate_id: number | null };
    /** The governorates a user who reaches all of them may batch for; empty for a user locked to their own. */
    governorates: NamedItem[];
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'الرئيسية', href: dashboard() },
    { title: 'كشوف الحالات الإنسانية', href: index() },
    { title: 'إنشاء كشف', href: create() },
];

export default function ExternalCaseBatchCreate({
    candidates,
    governorates,
}: Props) {
    const chooser = governorates.length > 0;
    const { errors = {} } = usePage<{ errors?: PageErrors }>().props;
    const governorateQuery =
        candidates.governorate_id === null
            ? {}
            : { governorate_id: candidates.governorate_id };
    const confirm = useConfirm();
    const form = useForm<{ case_ids: number[] }>({ case_ids: [] });
    const onPage = candidates.data.map((row) => row.id);
    const chosen = form.data.case_ids.filter((id) => onPage.includes(id));
    const allChosen = onPage.length > 0 && chosen.length === onPage.length;

    const toggle = (id: number, checked: boolean) =>
        form.setData(
            'case_ids',
            checked ? [...chosen, id] : chosen.filter((other) => other !== id),
        );

    const submit = async (event: FormEvent) => {
        event.preventDefault();

        const confirmed = await confirm({
            title: `إنشاء كشف من ${chosen.length} حالة؟`,
            description:
                'تنتقل الحالات المختارة إلى «بالكشف» ويُحجز رقم الكشف ولا يمكن إعادة استخدامه ولا التراجع عن الإنشاء.',
            confirmLabel: 'إنشاء الكشف',
            confirmIcon: actionIcons.confirm,
            tone: 'warning',
        });

        if (!confirmed) {
            return;
        }

        form.transform((data) => ({
            ...data,
            case_ids: chosen,
            governorate_id: candidates.governorate_id,
        }));
        form.post(store.url());
    };

    // A refused governorate choice arrives as a page error of the GET, not as a form error.
    const error =
        errors.governorate_id ??
        form.errors.case_ids ??
        Object.values(form.errors)[0];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="إنشاء كشف" />
            <PageContainer>
                <PageHeader
                    title="إنشاء كشف"
                    description="اختر من الطلبات المعتمدة من المحافظة التي لم تدخل كشفاً بعد. تنتقل الطلبات المختارة إلى «بالكشف» ولا يتغيّر قرار المحافظة بعدها."
                />

                {chooser && (
                    <div className="max-w-sm">
                        <FilterSelect
                            label="المحافظة"
                            allLabel="اختر المحافظة"
                            value={candidates.governorate_id ?? undefined}
                            options={toOptions(governorates)}
                            onChange={(value) =>
                                router.get(
                                    create.url({
                                        query: value
                                            ? { governorate_id: value }
                                            : {},
                                    }),
                                )
                            }
                        />
                    </div>
                )}

                {error && <AppAlert tone="error">{error}</AppAlert>}

                {candidates.data.length === 0 ? (
                    <EmptyState
                        kind="none"
                        title={
                            chooser && candidates.governorate_id === null
                                ? 'اختر المحافظة لعرض طلباتها المعتمدة'
                                : 'لا توجد طلبات معتمدة بانتظار الكشف'
                        }
                    />
                ) : (
                    <form onSubmit={submit} className="flex flex-col gap-4">
                        <ListTable>
                            <thead>
                                <tr>
                                    <Th className="w-12">
                                        <Checkbox
                                            aria-label="تحديد كل طلبات الصفحة"
                                            checked={allChosen}
                                            onCheckedChange={(value) =>
                                                form.setData(
                                                    'case_ids',
                                                    value === true
                                                        ? onPage
                                                        : [],
                                                )
                                            }
                                        />
                                    </Th>
                                    <Th>رقم الصادر</Th>
                                    <Th className="min-w-56">الاسم</Th>
                                    <Th>عدد الأفراد</Th>
                                    <Th>المبلغ</Th>
                                    <Th>تاريخ الكتاب</Th>
                                </tr>
                            </thead>
                            <tbody>
                                {candidates.data.map((row) => (
                                    <tr key={row.id}>
                                        <Td>
                                            <Checkbox
                                                aria-label={`تحديد ${row.number}`}
                                                checked={chosen.includes(
                                                    row.id,
                                                )}
                                                onCheckedChange={(value) =>
                                                    toggle(
                                                        row.id,
                                                        value === true,
                                                    )
                                                }
                                            />
                                        </Td>
                                        <Td>
                                            <LtrText>{row.number}</LtrText>
                                        </Td>
                                        <Td>{row.person_name ?? '—'}</Td>
                                        <Td>
                                            <LtrText>
                                                {String(row.family_size)}
                                            </LtrText>
                                        </Td>
                                        <Td>{row.amount_text}</Td>
                                        <Td>
                                            <LtrText>{row.letter_date}</LtrText>
                                        </Td>
                                    </tr>
                                ))}
                            </tbody>
                        </ListTable>
                        <MobileList
                            items={candidates.data}
                            renderItem={(row) => (
                                <li
                                    key={row.id}
                                    className="flex items-start gap-3 rounded-xl border p-4"
                                >
                                    <Checkbox
                                        className="mt-1 size-6"
                                        aria-label={`تحديد ${row.number}`}
                                        checked={chosen.includes(row.id)}
                                        onCheckedChange={(value) =>
                                            toggle(row.id, value === true)
                                        }
                                    />
                                    <div className="flex flex-col gap-1">
                                        <span className="font-bold">
                                            {row.person_name ?? '—'}
                                        </span>
                                        <span className="text-sm text-muted-foreground">
                                            <LtrText>{row.number}</LtrText> ·{' '}
                                            {row.amount_text}
                                        </span>
                                    </div>
                                </li>
                            )}
                            className="flex flex-col gap-3"
                        />

                        <div className="flex flex-wrap items-center gap-2">
                            <Button
                                type="submit"
                                className="min-h-11"
                                icon={actionIcons.confirm}
                                disabled={
                                    chosen.length === 0 || form.processing
                                }
                            >
                                إنشاء الكشف ({chosen.length})
                            </Button>
                            <Button
                                asChild
                                variant="outline"
                                className="min-h-11"
                            >
                                <Link href={index()}>
                                    <ActionIcon name="cancel" />
                                    إلغاء
                                </Link>
                            </Button>
                        </div>
                    </form>
                )}

                <ListPager
                    noun="الطلبات"
                    total={candidates.total}
                    page={candidates.page}
                    lastPage={candidates.last_page}
                    onPage={(page) => {
                        form.setData('case_ids', []);
                        router.get(
                            create.url({
                                query: { page, ...governorateQuery },
                            }),
                        );
                    }}
                />
            </PageContainer>
        </AppLayout>
    );
}
