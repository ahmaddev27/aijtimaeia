import { Head, Link, router } from '@inertiajs/react';
import { ActionIcon } from '@/components/action-icon';
import { DownloadButton } from '@/components/download-button';
import { EmptyState } from '@/components/empty-state';
import { ListPager } from '@/components/list-pager';
import { ListTable, Td, Th } from '@/components/list-table';
import { LtrText } from '@/components/ltr-text';
import { MobileList } from '@/components/mobile-list';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { create, edit, index, pdf } from '@/routes/correspondences';
import type { BreadcrumbItem } from '@/types';
import { RecipientHint } from './recipient-hint';
import type { CorrespondenceRow, Paging } from './types';
import { WordButton } from './word-button';

type Props = {
    correspondences: Paging & { data: CorrespondenceRow[] };
    can: { create: boolean };
    recipient_set: boolean;
};

const TITLE = 'مراسلات الساحة';

const breadcrumbs: BreadcrumbItem[] = [{ title: TITLE, href: index() }];

function Reprint({ row }: { row: CorrespondenceRow }) {
    return (
        <DownloadButton
            className="min-h-11"
            variant="outline"
            icon={actionIcons.downloadPdf}
            href={pdf(row.id).url}
        >
            إعادة طباعة
        </DownloadButton>
    );
}

function LetterActions({
    row,
    canCreate,
}: {
    row: CorrespondenceRow;
    canCreate: boolean;
}) {
    return (
        <div className="flex flex-wrap gap-2">
            <Reprint row={row} />
            <WordButton letterId={row.id} />
            {canCreate && row.can_edit && (
                <Button asChild variant="outline" className="min-h-11">
                    <Link href={edit(row.id)}>
                        <ActionIcon name="edit" />
                        تعديل وطباعة
                    </Link>
                </Button>
            )}
        </div>
    );
}

function LetterCard({
    row,
    canCreate,
}: {
    row: CorrespondenceRow;
    canCreate: boolean;
}) {
    return (
        <li className="flex flex-col gap-2 rounded-xl border p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <span className="font-bold">
                    <LtrText>{row.number}</LtrText>
                </span>
                <span className="text-sm text-muted-foreground">
                    {row.kind_label}
                </span>
            </div>
            <div className="flex flex-wrap justify-between gap-2 text-sm text-muted-foreground">
                <span>{row.governorate ?? '—'}</span>
                <LtrText>{row.date ?? '—'}</LtrText>
            </div>
            <div className="flex flex-wrap justify-between gap-2 text-sm">
                <span>
                    عدد الدراسات: <LtrText>{String(row.studies_count)}</LtrText>
                </span>
                <span>{row.total_text}</span>
            </div>
            <LetterActions row={row} canCreate={canCreate} />
        </li>
    );
}

export default function CorrespondencesIndex({
    correspondences,
    can,
    recipient_set: recipientSet,
}: Props) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={TITLE} />
            <PageContainer>
                <PageHeader
                    title={TITLE}
                    description="كتب طلب الصرف الفردية والجماعية. تعديل دراسة تم صرفها يُحدِّث مراسلتها بنفس رقمها، أما تغيير المرسل إليه فلا يغيّر ما أُنشئ قبله."
                    actions={
                        can.create &&
                        (recipientSet ? (
                            <Button asChild className="min-h-11">
                                <Link href={create()}>
                                    <ActionIcon name="add" />
                                    مراسلة جماعية جديدة
                                </Link>
                            </Button>
                        ) : (
                            <Button
                                type="button"
                                className="min-h-11"
                                icon={actionIcons.add}
                                disabled
                            >
                                مراسلة جماعية جديدة
                            </Button>
                        ))
                    }
                />

                {can.create && !recipientSet && <RecipientHint />}

                {correspondences.data.length === 0 ? (
                    <EmptyState kind="none" title="لا توجد مراسلات بعد" />
                ) : (
                    <>
                        <ListTable>
                            <thead>
                                <tr>
                                    <Th className="w-28">رقم الصادر</Th>
                                    <Th>التاريخ</Th>
                                    <Th>النوع</Th>
                                    <Th>المحافظة</Th>
                                    <Th>العملة</Th>
                                    <Th>الإجمالي</Th>
                                    <Th>عدد الدراسات</Th>
                                    <Th>
                                        <span className="sr-only">إجراءات</span>
                                    </Th>
                                </tr>
                            </thead>
                            <tbody>
                                {correspondences.data.map((row) => (
                                    <tr key={row.id}>
                                        <Td>
                                            <LtrText>{row.number}</LtrText>
                                        </Td>
                                        <Td>
                                            <LtrText>{row.date ?? '—'}</LtrText>
                                        </Td>
                                        <Td>{row.kind_label}</Td>
                                        <Td>{row.governorate ?? '—'}</Td>
                                        <Td>{row.currency_label}</Td>
                                        <Td>{row.total_text}</Td>
                                        <Td>
                                            <LtrText>
                                                {String(row.studies_count)}
                                            </LtrText>
                                        </Td>
                                        <Td>
                                            <LetterActions
                                                row={row}
                                                canCreate={can.create}
                                            />
                                        </Td>
                                    </tr>
                                ))}
                            </tbody>
                        </ListTable>
                        <MobileList
                            items={correspondences.data}
                            renderItem={(row) => (
                                <LetterCard
                                    key={row.id}
                                    row={row}
                                    canCreate={can.create}
                                />
                            )}
                            className="flex flex-col gap-3"
                        />
                    </>
                )}

                <ListPager
                    noun="المراسلات"
                    total={correspondences.total}
                    page={correspondences.page}
                    lastPage={correspondences.last_page}
                    onPage={(page) =>
                        router.get(index.url({ query: { page } }))
                    }
                />
            </PageContainer>
        </AppLayout>
    );
}
