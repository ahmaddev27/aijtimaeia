import { Head, Link } from '@inertiajs/react';
import { ScrollText, Users } from 'lucide-react';
import { ActionIcon } from '@/components/action-icon';
import {
    DetailField,
    DetailGrid,
    DetailSection,
} from '@/components/detail-section';
import { DownloadButton } from '@/components/download-button';
import { LetterNames, ProposedTotalsLine } from '@/components/letter-names';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { WordDownloadButton } from '@/components/word-download-button';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { formatDate, formatDateTime } from '@/lib/format';
import { index, pdf, show, word } from '@/routes/governorate/letters';
import type { BreadcrumbItem } from '@/types';
import type { LetterDetail } from './types';

type Props = { letter: LetterDetail };

export default function GovernorateLetterShow({ letter }: Props) {
    const title = `كتاب ${letter.number}`;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'الكتب المرسلة', href: index() },
        { title, href: show(letter.id) },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />
            <PageContainer>
                <PageHeader
                    title={title}
                    actions={
                        <>
                            <DownloadButton
                                href={pdf.url(letter.id)}
                                newTab
                                variant="outline"
                                icon={actionIcons.print}
                                className="min-h-11"
                            >
                                طباعة PDF
                            </DownloadButton>
                            <WordDownloadButton href={word.url(letter.id)} />
                            <Button asChild variant="outline" className="min-h-11">
                                <Link href={index()}>
                                    <ActionIcon name="back" />
                                    العودة إلى الكتب
                                </Link>
                            </Button>
                        </>
                    }
                />

                <DetailSection title="بيانات الكتاب" icon={ScrollText}>
                    <DetailGrid>
                        <DetailField
                            label="رقم الكتاب"
                            value={letter.number}
                            numeric
                        />
                        <DetailField
                            label="تاريخ الكتاب"
                            value={formatDate(letter.letter_date)}
                            numeric
                        />
                        <DetailField
                            label="المحافظة"
                            value={letter.governorate}
                        />
                        <DetailField label="أرسله" value={letter.account_name} />
                        <DetailField
                            label="عدد الطلبات"
                            value={String(letter.requests_count)}
                            numeric
                        />
                        <DetailField
                            label="تاريخ الإرسال"
                            value={formatDateTime(letter.created_at)}
                            numeric
                        />
                        <DetailField
                            label="ملاحظة للجنة"
                            value={letter.note}
                            wide
                        />
                    </DetailGrid>
                </DetailSection>

                <DetailSection title="الأسماء الواردة في الكتاب" icon={Users}>
                    <LetterNames names={letter.names} />
                    <ProposedTotalsLine totals={letter.proposed_totals} />
                </DetailSection>
            </PageContainer>
        </AppLayout>
    );
}
