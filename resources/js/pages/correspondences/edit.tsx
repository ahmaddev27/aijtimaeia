import { Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { ActionIcon } from '@/components/action-icon';
import { AppAlert } from '@/components/app-alert';
import { DownloadButton } from '@/components/download-button';
import { FormActions } from '@/components/form-field';
import { LtrText } from '@/components/ltr-text';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { dashboard } from '@/routes';
import { edit, index, pdf } from '@/routes/correspondences';
import type { BreadcrumbItem } from '@/types';
import { IndividualFields } from './individual-fields';
import { NOT_VIEWABLE } from './not-viewable';
import { RoleList } from './role-list';
import type { LetterEditProps, LetterHead } from './types';
import { useLetterForm } from './use-letter-form';
import { WordButton } from './word-button';

const TITLE = 'تعديل المراسلة وطباعتها';

function LetterFacts({ letter }: { letter: LetterHead }) {
    return (
        <p className="flex flex-wrap gap-x-4 gap-y-1 text-sm text-muted-foreground">
            <span>
                رقم الصادر: <LtrText>{letter.number}</LtrText>
            </span>
            <span>
                التاريخ: <LtrText>{letter.date ?? '—'}</LtrText>
            </span>
            <span>النوع: {letter.kind_label}</span>
            <span>الإجمالي: {letter.total_text}</span>
        </p>
    );
}

function LetterFields({
    page,
    form,
}: {
    page: LetterEditProps;
    form: ReturnType<typeof useLetterForm>;
}) {
    const { errors } = usePage().props;

    if (page.letter.kind === 'group') {
        return (
            <RoleList
                lines={page.lines}
                roles={form.values.roles}
                errors={errors}
                onChange={form.setRole}
            />
        );
    }

    return (
        <IndividualFields
            sentence={page.sentence}
            source={page.source}
            person={page.person}
            line={page.lines[0]}
            values={form.values}
            errors={errors}
            onReason={form.setReason}
        />
    );
}

function LetterActions({
    letterId,
    backTo,
    canPrint,
    busy,
    changed,
    ready,
}: {
    letterId: number;
    backTo: string;
    canPrint: boolean;
    busy: boolean;
    /** Holds text that is not saved yet, which a file of the stored letter would miss. */
    changed: boolean;
    ready: boolean;
}) {
    return (
        <FormActions sticky>
            <Button asChild variant="outline" className="min-h-11">
                <Link href={backTo}>
                    <ActionIcon name="back" />
                    رجوع
                </Link>
            </Button>
            {ready && (
                <DownloadButton
                    variant="outline"
                    className="min-h-11"
                    icon={actionIcons.downloadPdf}
                    href={pdf(letterId).url}
                >
                    تحميل المراسلة
                </DownloadButton>
            )}
            {canPrint && !changed && <WordButton letterId={letterId} />}
            <Button
                type="submit"
                className="min-h-11"
                icon={canPrint ? actionIcons.print : actionIcons.save}
                loading={busy}
            >
                {canPrint ? 'حفظ وطباعة' : 'حفظ'}
            </Button>
        </FormActions>
    );
}

function LetterForm({
    page,
    backTo,
}: {
    page: LetterEditProps;
    backTo: string;
}) {
    const { errors } = usePage().props;
    const form = useLetterForm(page);
    // A refusal that no field carries: the roles as a whole, or a text sent for a group letter.
    const refusal = errors.roles ?? (page.sentence ? undefined : errors.reason);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.save();
    };

    return (
        <form aria-label={TITLE} className="grid gap-6" onSubmit={submit}>
            {refusal && <AppAlert tone="error">{refusal}</AppAlert>}
            {/* Nothing typed while the save runs may be overwritten by its answer. */}
            <fieldset disabled={form.busy} className="grid min-w-0 gap-6">
                <LetterFields page={page} form={form} />
            </fieldset>
            {!page.can.print && (
                <p role="note" className="text-sm text-muted-foreground">
                    {NOT_VIEWABLE}
                </p>
            )}
            <LetterActions
                letterId={page.letter.id}
                backTo={backTo}
                canPrint={page.can.print}
                busy={form.busy}
                changed={form.changed}
                ready={form.ready}
            />
        </form>
    );
}

export default function EditCorrespondence(page: LetterEditProps) {
    // The first answer: after a save the Referer is this page itself, so a later one no longer knows the way back.
    const [backTo] = useState(page.back);
    const breadcrumbs: BreadcrumbItem[] = [
        page.can.print
            ? { title: 'مراسلات الساحة', href: index() }
            : { title: 'الرئيسية', href: dashboard() },
        { title: TITLE, href: edit(page.letter.id) },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={TITLE} />
            <PageContainer>
                <PageHeader title={TITLE} />
                <LetterFacts letter={page.letter} />
                <LetterForm key={page.letter.id} page={page} backTo={backTo} />
            </PageContainer>
        </AppLayout>
    );
}
