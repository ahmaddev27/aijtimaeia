import { Head, Link } from '@inertiajs/react';
import { ActionIcon } from '@/components/action-icon';
import { EmptyState } from '@/components/empty-state';
import { ListPager } from '@/components/list-pager';
import { ClickableRow, ListTable, Td, Th } from '@/components/list-table';
import { LtrText } from '@/components/ltr-text';
import { MobileList } from '@/components/mobile-list';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useLastPageRedirect } from '@/hooks/use-last-page-redirect';
import { useListVisit } from '@/hooks/use-list-visit';
import AppLayout from '@/layouts/app-layout';
import { formatNumber } from '@/lib/format';
import type { ListItem, Paginated } from '@/lib/saved-lists';
import { create, index, show } from '@/routes/saved-lists';
import type { BreadcrumbItem } from '@/types';

type Props = { lists: Paginated<ListItem>; canManage: boolean };

const TITLE = 'الكشوفات المحفوظة';

const breadcrumbs: BreadcrumbItem[] = [{ title: TITLE, href: index() }];

const HEADERS = [
    'الاسم',
    'النوع',
    'الأسماء',
    'بانتظار التأكيد',
    'أنشأه',
    'التاريخ',
];

const LINK_CLASS =
    'inline-flex min-h-11 min-w-11 items-center font-medium [overflow-wrap:anywhere] text-primary underline-offset-4 hover:underline';

function KindBadge({ kind }: { kind: ListItem['kind'] }) {
    return <Badge variant="neutral">{kind.label}</Badge>;
}

function Waiting({ total }: { total: number }) {
    return total > 0 ? (
        <Badge variant="warning">{formatNumber(total)}</Badge>
    ) : (
        <span className="text-muted-foreground">0</span>
    );
}

function ListTableRow({ list }: { list: ListItem }) {
    return (
        <ClickableRow href={show.url(list.id)}>
            <Td>
                <Link href={show.url(list.id)} className={LINK_CLASS}>
                    {list.name}
                </Link>
            </Td>
            <Td>
                <KindBadge kind={list.kind} />
            </Td>
            <Td>
                <LtrText>{formatNumber(list.rows)}</LtrText>
            </Td>
            <Td>
                <Waiting total={list.waiting} />
            </Td>
            <Td>{list.created_by ?? '—'}</Td>
            <Td>
                <LtrText>{list.created_at}</LtrText>
            </Td>
        </ClickableRow>
    );
}

function ListCard({ list }: { list: ListItem }) {
    return (
        <li className="flex flex-col gap-2 rounded-xl border bg-card p-4 text-card-foreground">
            <div className="flex items-center justify-between gap-2">
                <Link href={show.url(list.id)} className={LINK_CLASS}>
                    {list.name}
                </Link>
                <KindBadge kind={list.kind} />
            </div>
            <p className="text-sm">
                الأسماء: <LtrText>{formatNumber(list.rows)}</LtrText>، بانتظار
                التأكيد: <Waiting total={list.waiting} />
            </p>
            <p className="text-sm text-muted-foreground">
                أنشأه {list.created_by ?? '—'}،{' '}
                <LtrText>{list.created_at}</LtrText>
            </p>
        </li>
    );
}

function NewListButton() {
    return (
        <Button asChild className="min-h-11">
            <Link href={create()}>
                <ActionIcon name="add" />
                كشف جديد
            </Link>
        </Button>
    );
}

export default function SavedListsIndex({ lists, canManage }: Props) {
    const { go } = useListVisit(index.url());
    const toPage = (page: number) => go({ page });

    useLastPageRedirect(lists.page, lists.last_page, lists.total, toPage);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={TITLE} />
            <PageContainer>
                <PageHeader
                    title={TITLE}
                    description="كشوفات أسماء محفوظة من ملفات Excel."
                    actions={canManage && <NewListButton />}
                />

                {lists.data.length === 0 ? (
                    <EmptyState
                        title="لا توجد كشوفات محفوظة بعد"
                        description={
                            canManage
                                ? 'اضغط «كشف جديد» لرفع أول ملف.'
                                : undefined
                        }
                    />
                ) : (
                    <>
                        <ListTable>
                            <thead>
                                <tr>
                                    {HEADERS.map((header) => (
                                        <Th key={header}>{header}</Th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {lists.data.map((list) => (
                                    <ListTableRow key={list.id} list={list} />
                                ))}
                            </tbody>
                        </ListTable>
                        <MobileList
                            items={lists.data}
                            renderItem={(list) => (
                                <ListCard key={list.id} list={list} />
                            )}
                        />
                    </>
                )}

                <ListPager
                    noun="الكشوفات"
                    total={lists.total}
                    page={lists.page}
                    lastPage={lists.last_page}
                    onPage={toPage}
                />
            </PageContainer>
        </AppLayout>
    );
}
