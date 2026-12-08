import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ActionIcon } from '@/components/action-icon';
import { DownloadButton } from '@/components/download-button';
import { EmptyState } from '@/components/empty-state';
import {
    DateRangeFilter,
    FilterBar,
    FilterSelect,
} from '@/components/filter-bar';
import { ListTable, Td, Th } from '@/components/list-table';
import { LtrText } from '@/components/ltr-text';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { TableSkeleton } from '@/components/skeletons';
import { Button } from '@/components/ui/button';
import { useBusy } from '@/hooks/use-busy';
import { toast } from '@/hooks/use-toast';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { countActiveFilters } from '@/lib/filters';
import {
    exportMethod as exportRoute,
    index,
    wipe as wipeRoute,
} from '@/routes/audit';
import type { BreadcrumbItem } from '@/types';
import { WIPE_WORD, WipeAuditButton } from './wipe-button';

type Change = { field: string; old: string; new: string };

type Entry = {
    id: number;
    at: string | null;
    log: string;
    event: string;
    user: string;
    subject: string | null;
    changes: Change[];
    details: string[];
};

type Option = { value: string | number; label: string };

type Filters = {
    from: string;
    to: string;
    log_name: string | null;
    event: string | null;
    causer_id: number | null;
    subject_type: string | null;
};

type Props = {
    entries: {
        data: Entry[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filters: Filters;
    options: {
        log_names: Option[];
        events: Option[];
        subject_types: Option[];
        users: Option[];
    };
    wipe: { total: number } | null;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'سجل التدقيق', href: index() }];

const toOptions = (items: Option[]) =>
    items.map((item) => ({ value: String(item.value), label: item.label }));

function Diff({ entry }: { entry: Entry }) {
    return (
        <ul className="space-y-1 text-xs">
            {entry.changes.map((change) => (
                <li key={change.field}>
                    <span className="font-medium">{change.field}</span>:{' '}
                    <span className="text-destructive line-through">
                        {change.old}
                    </span>{' '}
                    ← <span className="text-green-700">{change.new}</span>
                </li>
            ))}
            {entry.details.map((line) => (
                <li key={line} className="text-muted-foreground">
                    {line}
                </li>
            ))}
        </ul>
    );
}

const toDraft = (filters: Filters): Record<string, string> =>
    Object.fromEntries(
        Object.entries(filters).map(([key, value]) => [key, value ?? '']),
    ) as Record<string, string>;

const cleanDraft = (draft: Record<string, string>): Record<string, string> =>
    Object.fromEntries(
        Object.entries(draft).filter(([, value]) => value !== ''),
    );

/** The dates always carry the server's default period, so they do not count as a narrowing filter. */
const DATE_KEYS = ['from', 'to'];

export default function AuditIndex({
    entries,
    filters,
    options,
    wipe,
}: Props) {
    const { flash } = usePage().props;
    const [draft, setDraft] = useState(() => toDraft(filters));
    const { busy, handlers } = useBusy();
    const exportUrl = exportRoute.url({ query: cleanDraft(draft) });
    const set = (key: string) => (value: string | null) =>
        setDraft((current) => ({ ...current, [key]: value ?? '' }));
    const active = countActiveFilters(filters, DATE_KEYS);

    const go = (query: Record<string, string>) =>
        router.get(index.url(), query, { preserveState: true, ...handlers });

    const clear = () => {
        setDraft({});
        go({});
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="سجل التدقيق" />
            <PageContainer>
                <PageHeader
                    title="سجل التدقيق"
                    description={
                        wipe
                            ? 'لا يمكن تعديل أي قيد. التفريغ الكامل متاح للسوبر أدمن فقط.'
                            : 'عرض فقط: لا يمكن تعديل أي قيد أو حذفه.'
                    }
                    actions={
                        <>
                            <DownloadButton
                                variant="outline"
                                icon={actionIcons.exportExcel}
                                href={exportUrl}
                            >
                                تصدير Excel
                            </DownloadButton>
                            <WipeAuditButton
                                wipe={wipe}
                                resume={flash.resumeWipe === true}
                                onWipe={() =>
                                    router.delete(wipeRoute.url(), {
                                        data: { confirmation: WIPE_WORD },
                                        onError: (errors) =>
                                            toast.error(
                                                errors.confirmation ??
                                                    'تعذّر تفريغ سجل التدقيق.',
                                            ),
                                    })
                                }
                            />
                        </>
                    }
                />

                <FilterBar
                    activeCount={active}
                    onClear={clear}
                    onApply={() => go(cleanDraft(draft))}
                    applying={busy}
                >
                    <DateRangeFilter
                        from={draft.from}
                        to={draft.to}
                        onChange={({ from, to }) =>
                            setDraft((current) => ({ ...current, from, to }))
                        }
                    />
                    <FilterSelect
                        label="السجل"
                        value={draft.log_name}
                        options={toOptions(options.log_names)}
                        onChange={set('log_name')}
                    />
                    <FilterSelect
                        label="العملية"
                        value={draft.event}
                        options={toOptions(options.events)}
                        onChange={set('event')}
                    />
                    <FilterSelect
                        label="نوع الكائن"
                        value={draft.subject_type}
                        options={toOptions(options.subject_types)}
                        onChange={set('subject_type')}
                    />
                    <FilterSelect
                        label="المستخدم"
                        value={draft.causer_id}
                        options={toOptions(options.users)}
                        onChange={set('causer_id')}
                    />
                </FilterBar>

                {busy ? (
                    <TableSkeleton columns={6} />
                ) : entries.data.length === 0 ? (
                    <EmptyState title="لا توجد قيود في هذه الفترة" />
                ) : (
                    <>
                        <ListTable>
                            <thead>
                                <tr>
                                    <Th>الوقت</Th>
                                    <Th>المستخدم</Th>
                                    <Th>السجل</Th>
                                    <Th>العملية</Th>
                                    <Th>الكائن</Th>
                                    <Th className="w-1/3">التفاصيل</Th>
                                </tr>
                            </thead>
                            <tbody>
                                {entries.data.map((entry) => (
                                    <tr
                                        key={entry.id}
                                        className="border-t align-top transition-colors hover:bg-muted/50"
                                    >
                                        <Td>
                                            <LtrText>{entry.at}</LtrText>
                                        </Td>
                                        <Td>{entry.user}</Td>
                                        <Td>{entry.log}</Td>
                                        <Td>{entry.event}</Td>
                                        <Td>{entry.subject ?? '—'}</Td>
                                        <Td>
                                            <Diff entry={entry} />
                                        </Td>
                                    </tr>
                                ))}
                            </tbody>
                        </ListTable>
                        <ul className="flex flex-col gap-3 md:hidden">
                            {entries.data.map((entry) => (
                                <li
                                    key={entry.id}
                                    className="space-y-2 rounded-lg border p-4 text-sm"
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="font-medium">
                                            {entry.event}
                                        </span>
                                        <LtrText>{entry.at}</LtrText>
                                    </div>
                                    <p className="text-muted-foreground">
                                        {entry.user} · {entry.log} ·{' '}
                                        {entry.subject ?? '—'}
                                    </p>
                                    <Diff entry={entry} />
                                </li>
                            ))}
                        </ul>
                    </>
                )}

                <nav
                    aria-label="الترقيم"
                    className="flex flex-wrap items-center justify-end gap-2"
                >
                    {entries.prev_page_url && (
                        <Button variant="outline" className="min-h-11" asChild>
                            <Link href={entries.prev_page_url}>
                                <ActionIcon name="back" />
                                السابق
                            </Link>
                        </Button>
                    )}
                    {entries.next_page_url && (
                        <Button variant="outline" className="min-h-11" asChild>
                            <Link href={entries.next_page_url}>
                                <ActionIcon name="next" />
                                التالي
                            </Link>
                        </Button>
                    )}
                </nav>
            </PageContainer>
        </AppLayout>
    );
}
