import { Head, Link, usePage } from '@inertiajs/react';
import { ActionIcon } from '@/components/action-icon';
import { DownloadButton } from '@/components/download-button';
import { EmptyState } from '@/components/empty-state';
import { ListPager } from '@/components/list-pager';
import { ClickableRow, ListTable, Td, Th } from '@/components/list-table';
import { LtrText } from '@/components/ltr-text';
import { MobileList } from '@/components/mobile-list';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { WordDownloadButton } from '@/components/word-download-button';
import { useListVisit } from '@/hooks/use-list-visit';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { formatDate } from '@/lib/format';
import { create, index, pdf, show, word } from '@/routes/governorate/letters';
import type { BreadcrumbItem } from '@/types';
import type { LetterRow, Paged } from './types';

type Props = { letters: Paged<LetterRow> };

const TITLE = 'الكتب المرسلة';

const breadcrumbs: BreadcrumbItem[] = [{ title: TITLE, href: index() }];

function LetterActions({ row }: { row: LetterRow }) {
    return (
        <div className="flex flex-wrap items-center gap-2">
            <Button asChild size="sm" variant="outline" className="min-h-11">
                <Link href={show(row.id)}>
                    <ActionIcon name="view" />
                    عرض
                </Link>
            </Button>
            <DownloadButton
                href={pdf.url(row.id)}
                newTab
                size="sm"
                variant="outline"
                className="min-h-11"
                icon={actionIcons.print}
            >
                طباعة PDF
            </DownloadButton>
            <WordDownloadButton href={word.url(row.id)} size="sm" />
        </div>
    );
}

function LetterCard({ row }: { row: LetterRow }) {
    return (
        <li className="flex flex-col gap-2 rounded-xl border p-4">
            <div className="flex items-center justify-between gap-2">
                <Link
                    href={show(row.id)}
                    className="inline-flex min-h-11 min-w-11 items-center font-bold text-primary underline-offset-4 hover:underline"
                >
                    كتاب <LtrText>{row.number}</LtrText>
                </Link>
                <LtrText>{formatDate(row.letter_date)}</LtrText>
            </div>
            <span className="text-sm text-muted-foreground">
                عدد الطلبات: <LtrText>{String(row.requests_count)}</LtrText>
            </span>
            <LetterActions row={row} />
        </li>
    );
}

function LetterRowView({ row }: { row: LetterRow }) {
    return (
        <ClickableRow href={show.url(row.id)}>
            <Td>
                <Link
                    href={show(row.id)}
                    className="inline-flex min-h-11 min-w-11 items-center text-primary underline-offset-4 hover:underline"
                >
                    <LtrText>{row.number}</LtrText>
                </Link>
            </Td>
            <Td>
                <LtrText>{formatDate(row.letter_date)}</LtrText>
            </Td>
            <Td>
                <LtrText>{String(row.requests_count)}</LtrText>
            </Td>
            <Td>{row.account_name}</Td>
            <Td>
                <LetterActions row={row} />
            </Td>
        </ClickableRow>
    );
}

export default function GovernorateLettersIndex({ letters }: Props) {
    const { auth } = usePage().props;
    const { go } = useListVisit(index.url());
    const canSend = auth.permissions.includes('member_requests.send_letter');

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={TITLE} />
            <PageContainer>
                <PageHeader
                    title={TITLE}
                    description="الكتب التي أرسلتها محافظتك إلى اللجنة. لا يمكن تعديل الكتاب بعد إرساله."
                    actions={
                        canSend && (
                            <Button asChild className="min-h-11">
                                <Link href={create()}>
                                    <ActionIcon name="add" />
                                    كتاب جديد
                                </Link>
                            </Button>
                        )
                    }
                />

                {letters.data.length === 0 ? (
                    <EmptyState kind="none" title="لا توجد كتب مرسلة بعد" />
                ) : (
                    <>
                        <ListTable>
                            <thead>
                                <tr>
                                    <Th>رقم الكتاب</Th>
                                    <Th>تاريخ الكتاب</Th>
                                    <Th>عدد الطلبات</Th>
                                    <Th>أرسله</Th>
                                    <Th>
                                        <span className="sr-only">
                                            إجراءات
                                        </span>
                                    </Th>
                                </tr>
                            </thead>
                            <tbody>
                                {letters.data.map((row) => (
                                    <LetterRowView key={row.id} row={row} />
                                ))}
                            </tbody>
                        </ListTable>
                        <MobileList
                            items={letters.data}
                            renderItem={(row) => (
                                <LetterCard key={row.id} row={row} />
                            )}
                            className="flex flex-col gap-3"
                        />
                    </>
                )}

                <ListPager
                    noun="الكتب"
                    total={letters.total}
                    page={letters.page}
                    lastPage={letters.last_page}
                    onPage={(page) => go({ page })}
                />
            </PageContainer>
        </AppLayout>
    );
}
