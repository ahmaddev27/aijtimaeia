import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { ActionIcon } from '@/components/action-icon';
import { DownloadButton } from '@/components/download-button';
import { LtrText } from '@/components/ltr-text';
import { Button } from '@/components/ui/button';
import { actionIcons } from '@/lib/action-icons';
import type { ComboboxOption } from '@/lib/combobox';
import { edit, pdf } from '@/routes/correspondences';
import { NOT_VIEWABLE } from '../correspondences/not-viewable';
import {
    RECIPIENT_UNSET_MESSAGE,
    RecipientHint,
} from '../correspondences/recipient-hint';
import { WordButton } from '../correspondences/word-button';
import { ApproveDialog } from '../disbursements/approve-dialog';
import type { ProposedAmount } from '../disbursements/approve-dialog';
import type { CardBudget } from '../disbursements/budget-warning';
import { CorrespondenceConfirmDialog } from './correspondence-confirm-dialog';

export type StudyCorrespondence = {
    /** What the button does: make the letter now, or disburse first and then make it. */
    mode: 'create' | 'disburse';
    /** Why the button is disabled, or null. */
    disabled_reason: string | null;
    /** False while the letter settings still hold no real recipient: the server refuses every letter then. */
    recipient_set: boolean;
    /** The study's current letter, or null: one letter per study, so with one the button prints it. */
    letter: { id: number; number: string } | null;
    /** False for someone who may make letters but not view them: the print button is then off. */
    letter_viewable: boolean;
    /** The page was opened with `?send=1`; the server sets it only while the button is enabled and disburses first. */
    open: boolean;
    /** The disbursement dialog's data, only for a pending study the viewer may disburse. */
    disbursement: {
        currencies: ComboboxOption[];
        governorate: string | null;
        budget: CardBudget | null;
    } | null;
};

type StudyFacts = {
    id: number;
    number: string;
    amount: string | null;
    currency: string | null;
    /** What the governorate proposed, shown in the approval dialog. */
    proposed?: ProposedAmount | null;
};

/**
 * «طباعة المراسلة» and «تعديل المراسلة» with the letter's number beside them, once. Printing is off with a reason when
 * the viewer may not view letters; editing needs only the right to make them, which whoever sees this has.
 */
export function PrintLetter({
    letter,
    viewable,
}: {
    letter: { id: number; number: string };
    viewable: boolean;
}) {
    return (
        <>
            {viewable ? (
                <DownloadButton
                    variant="outline"
                    className="min-h-11"
                    icon={actionIcons.printCorrespondence}
                    href={pdf(letter.id).url}
                >
                    طباعة المراسلة
                </DownloadButton>
            ) : (
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11"
                    icon={actionIcons.printCorrespondence}
                    disabled
                    title={NOT_VIEWABLE}
                >
                    طباعة المراسلة
                </Button>
            )}
            {viewable && <WordButton letterId={letter.id} />}
            <Button asChild variant="outline" className="min-h-11">
                <Link href={edit(letter.id)}>
                    <ActionIcon name="edit" />
                    تعديل المراسلة
                </Link>
            </Button>
            <span className="text-sm text-muted-foreground">
                رقم <LtrText>{letter.number}</LtrText>
            </span>
            {!viewable && (
                <p
                    role="note"
                    className="w-full text-sm text-muted-foreground"
                >
                    {NOT_VIEWABLE}
                </p>
            )}
        </>
    );
}

/**
 * «إرسال مراسلة»: a disbursed study without a letter goes straight to the confirmation dialog; with one the button
 * prints it instead (one letter per study); a pending one opens the disbursement dialog first and, once the
 * disbursement is saved, the confirmation. The two are separate requests, so a failed letter leaves the
 * disbursement in place and the button comes back as a disbursed study's.
 */
export function CorrespondenceButton({
    study,
    correspondence,
}: {
    study: StudyFacts;
    correspondence: StudyCorrespondence;
}) {
    const { disbursement } = correspondence;
    // Asked to start open by the list's «إرسال مراسلة» on a pending study (#363); it only opens the dialog.
    const [approving, setApproving] = useState(
        correspondence.open && disbursement !== null,
    );
    const [asking, setAsking] = useState(false);
    const recipientUnset = !correspondence.recipient_set;
    const disabledReason = recipientUnset
        ? RECIPIENT_UNSET_MESSAGE
        : correspondence.disabled_reason;
    // The disbursement dialog outlives the disbursement: the page stops sending its data once the study is paid.
    const [kept, setKept] = useState(disbursement);

    if (disbursement !== null && disbursement !== kept) {
        setKept(disbursement);
    }

    const disburseFirst = correspondence.mode === 'disburse';

    if (correspondence.letter !== null) {
        return (
            <PrintLetter
                letter={correspondence.letter}
                viewable={correspondence.letter_viewable}
            />
        );
    }

    return (
        <>
            <Button
                type="button"
                variant="outline"
                className="min-h-11"
                icon={actionIcons.sendCorrespondence}
                disabled={disabledReason !== null}
                title={disabledReason ?? undefined}
                onClick={() =>
                    disburseFirst ? setApproving(true) : setAsking(true)
                }
            >
                إرسال مراسلة
            </Button>
            {recipientUnset && <RecipientHint />}
            {!recipientUnset && disabledReason !== null && (
                <p
                    role="note"
                    className="w-full text-sm text-muted-foreground"
                >
                    {disabledReason}
                </p>
            )}
            {kept !== null && (
                <ApproveDialog
                    studyId={study.id}
                    outgoingNumber={study.number}
                    amount={study.amount}
                    currency={study.currency}
                    proposed={study.proposed}
                    currencies={kept.currencies}
                    budget={kept.budget}
                    governorate={kept.governorate}
                    returnTo="study"
                    onApproved={() => setAsking(true)}
                    open={approving}
                    onOpenChange={setApproving}
                />
            )}
            <CorrespondenceConfirmDialog
                studyId={study.id}
                open={asking}
                onOpenChange={setAsking}
            />
        </>
    );
}
