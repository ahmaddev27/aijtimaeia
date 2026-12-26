import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { ActionIcon } from '@/components/action-icon';
import { AppAlert } from '@/components/app-alert';
import { EmptyState } from '@/components/empty-state';
import { FilterBar, FilterSelect, FilterText } from '@/components/filter-bar';
import { ListPager } from '@/components/list-pager';
import { ListTable, Td, Th } from '@/components/list-table';
import { LtrText } from '@/components/ltr-text';
import { MobileList } from '@/components/mobile-list';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { useConfirm } from '@/hooks/use-confirm';
import { useListVisit } from '@/hooks/use-list-visit';
import { useSyncedState } from '@/hooks/use-synced-state';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { toOptions } from '@/lib/select-value';
import { dashboard } from '@/routes';
import { create, index, store } from '@/routes/correspondences';
import type { BreadcrumbItem } from '@/types';
import { RecipientHint } from './recipient-hint';
import type { Candidate, Option, Paging } from './types';

type Props = {
    options: {
        governorates: { id: number; name: string }[];
        currencies: Option[];
    };
    filters: {
        governorate_id: number | null;
        currency: string | null;
        q: string;
    };
    candidates: (Paging & { data: Candidate[] }) | null;
    recipient_set: boolean;
    /** The fewest studies a group letter takes (CorrespondenceService::MIN_GROUP_STUDIES). */
    min_group: number;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'الرئيسية', href: dashboard() },
    { title: 'مراسلات الساحة', href: index() },
    { title: 'مراسلة جماعية جديدة', href: create() },
];

export default function CorrespondenceCreate({
    options,
    filters,
    candidates,
    recipient_set: recipientSet,
    min_group: minGroup,
}: Props) {
    const confirm = useConfirm();
    const { busy, typed, go } = useListVisit(create.url());
    const [search, setSearch] = useSyncedState(filters.q);
    // The chosen rows are kept whole, so a selection survives a page change or a new search.
    const [chosen, setChosen] = useState<Candidate[]>([]);
    const form = useForm({ kind: 'group', study_ids: [] as number[] });

    const query = (patch: Record<string, string | number | null> = {}) =>
        Object.fromEntries(
            Object.entries({
                governorate_id: filters.governorate_id,
                currency: filters.currency,
                q: search,
                ...patch,
            }).filter(([, value]) => value !== null && value !== ''),
        ) as Record<string, string | number>;

    // Studies of another currency can never join this letter; the governorate only narrows the list: a letter may mix them.
    const pickCurrency = (value: string | null) => {
        setChosen([]);
        go(query({ currency: value, page: null }));
    };
    const pickGovernorate = (value: string | null) =>
        go(query({ governorate_id: value, page: null }));

    const active = [filters.governorate_id, filters.currency, filters.q].filter(
        Boolean,
    ).length;
    const rows = candidates?.data ?? [];
    const isChosen = (id: number) => chosen.some((row) => row.id === id);
    const toggle = (row: Candidate, checked: boolean) =>
        setChosen(
            checked
                ? [...chosen, row]
                : chosen.filter((other) => other.id !== row.id),
        );
    const allOnPage = rows.length > 0 && rows.every((row) => isChosen(row.id));
    const togglePage = (checked: boolean) =>
        setChosen([
            ...chosen.filter(
                (other) => !rows.some((row) => row.id === other.id),
            ),
            ...(checked ? rows : []),
        ]);

    const submit = async (event: FormEvent) => {
        event.preventDefault();

        const confirmed = await confirm({
            title: `إنشاء مراسلة جماعية لعدد ${chosen.length}؟`,
            description:
                'يُحجز رقم الصادر ولا يمكن إعادة استخدامه. وإذا عُدّلت دراسة تم صرفها بعد ذلك تتحدّث المراسلة بنفس رقمها. في الصفحة التالية يمكنك تعبئة الصفة أو تعديلها قبل الطباعة.',
            confirmLabel: 'إنشاء ومتابعة',
            confirmIcon: actionIcons.confirm,
            tone: 'warning',
        });

        if (!confirmed) {
            return;
        }

        form.transform((data) => ({
            ...data,
            study_ids: chosen.map((row) => row.id),
            currency: filters.currency,
        }));
        form.post(store.url());
    };

    const error = form.errors.study_ids ?? Object.values(form.errors)[0];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="مراسلة جماعية جديدة" />
            <PageContainer>
                <PageHeader
                    title="مراسلة جماعية جديدة"
                    description="اختر العملة، ثم الدراسات «تم الصرف». كل الدراسات في المراسلة بعملة واحدة، ويجوز أن تكون من أكثر من محافظة (والمحافظة هنا للتصفية فقط). الدراسة التي لها مراسلة لا تظهر هنا؛ اطبعها من قائمة الدراسات."
                />

                {error && <AppAlert tone="error">{error}</AppAlert>}

                <FilterBar
                    compact
                    activeCount={active}
                    onClear={() => {
                        setChosen([]);
                        setSearch('');
                        go({});
                    }}
                >
                    <FilterSelect
                        label="المحافظة"
                        value={filters.governorate_id ?? undefined}
                        options={toOptions(options.governorates)}
                        allLabel="كل المحافظات"
                        onChange={pickGovernorate}
                    />
                    <FilterSelect
                        label="العملة"
                        value={filters.currency ?? undefined}
                        options={options.currencies}
                        allLabel="اختر العملة"
                        onChange={pickCurrency}
                    />
                    <FilterText
                        label="بحث بالاسم أو الهوية أو الجوال"
                        value={search}
                        onChange={(value) => {
                            setSearch(value);
                            typed(query({ q: value, page: null }));
                        }}
                    />
                </FilterBar>

                {candidates === null ? (
                    <EmptyState
                        kind="none"
                        title="اختر العملة لعرض الدراسات"
                    />
                ) : rows.length === 0 && !busy ? (
                    <EmptyState kind="none" title="لا توجد دراسات «تم الصرف» مؤهلة" />
                ) : (
                    <form onSubmit={submit} className="flex flex-col gap-4">
                        <ListTable>
                            <thead>
                                <tr>
                                    <Th className="w-12">
                                        <Checkbox
                                            aria-label="تحديد كل دراسات الصفحة"
                                            checked={allOnPage}
                                            onCheckedChange={(value) =>
                                                togglePage(value === true)
                                            }
                                        />
                                    </Th>
                                    <Th>رقم الصادر</Th>
                                    <Th className="min-w-56">الاسم</Th>
                                    <Th>المحافظة</Th>
                                    <Th>رقم الهوية</Th>
                                    <Th>رقم الجوال</Th>
                                    <Th>المبلغ</Th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((row) => (
                                    <tr key={row.id}>
                                        <Td>
                                            <Checkbox
                                                aria-label={`تحديد ${row.number}`}
                                                checked={isChosen(row.id)}
                                                onCheckedChange={(value) =>
                                                    toggle(row, value === true)
                                                }
                                            />
                                        </Td>
                                        <Td>
                                            <LtrText>{row.number}</LtrText>
                                        </Td>
                                        <Td>{row.name ?? '—'}</Td>
                                        <Td>{row.governorate ?? '—'}</Td>
                                        <Td>
                                            <LtrText>
                                                {row.national_id ?? '—'}
                                            </LtrText>
                                        </Td>
                                        <Td>
                                            <LtrText>
                                                {row.phone ?? '—'}
                                            </LtrText>
                                        </Td>
                                        <Td>{row.amount_text}</Td>
                                    </tr>
                                ))}
                            </tbody>
                        </ListTable>
                        <MobileList
                            items={rows}
                            renderItem={(row) => (
                                <li
                                    key={row.id}
                                    className="flex items-start gap-3 rounded-xl border p-4"
                                >
                                    <Checkbox
                                        className="mt-1 size-6"
                                        aria-label={`تحديد ${row.number}`}
                                        checked={isChosen(row.id)}
                                        onCheckedChange={(value) =>
                                            toggle(row, value === true)
                                        }
                                    />
                                    <div className="flex flex-col gap-1">
                                        <span className="font-bold">
                                            {row.name ?? '—'}
                                        </span>
                                        <span className="text-sm text-muted-foreground">
                                            <LtrText>{row.number}</LtrText> ·{' '}
                                            {row.governorate ?? '—'} ·{' '}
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
                                    !recipientSet ||
                                    chosen.length < minGroup ||
                                    form.processing
                                }
                            >
                                إنشاء المراسلة ({chosen.length})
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
                        {!recipientSet && <RecipientHint />}
                        {recipientSet && chosen.length < minGroup && (
                            <p
                                role="note"
                                data-slot="group-min-hint"
                                className="text-sm text-muted-foreground"
                            >
                                عدد الدراسات المطلوب للمراسلة الجماعية: {minGroup}
                                على الأقل. اختر دراسة أخرى، أو أرسل مراسلة فردية
                                من صفحة الدراسة.
                            </p>
                        )}
                    </form>
                )}

                {candidates !== null && (
                    <ListPager
                        noun="الدراسات"
                        total={candidates.total}
                        page={candidates.page}
                        lastPage={candidates.last_page}
                        onPage={(page) => go(query({ page }))}
                    />
                )}
            </PageContainer>
        </AppLayout>
    );
}
