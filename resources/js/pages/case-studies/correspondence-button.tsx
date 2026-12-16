import { useState } from 'react';
import { DownloadButton } from '@/components/download-button';
import { LtrText } from '@/components/ltr-text';
import { Button } from '@/components/ui/button';
import { actionIcons } from '@/lib/action-icons';
import type { ComboboxOption } from '@/lib/combobox';
import { pdf } from '@/routes/correspondences';
import {
    RECIPIENT_UNSET_MESSAGE,
    RecipientHint,
} from '../correspondences/recipient-hint';
import { ApproveDialog } from '../disbursements/approve-dialog';
import type { ProposedAmount } from '../disbursements/approve-dialog';
import type { CardBudget } from '../disbursements/budget-warning';
import { CorrespondenceReasonDialog } from './correspondence-reason-dialog';

export type StudyCorrespondence = {
    /** What the button does: make the letter now, or disburse first and then make it. */
    mode: 'create' | 'disburse';
    /** Why the button is disabled, or null. */
    disabled_reason: string | null;
    /** False while the letter settings still hold no real recipient: the server refuses every letter then. */
    recipient_set: boolean;
    /** The letters the study is already in (empty for someone who may not view them). */
    letters: { id: number; number: string }[];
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
 * «إرسال مراسلة»: a disbursed study goes straight to the reason dialog; a pending one opens the disbursement
 * dialog first and, once the disbursement is saved, the reason dialog. The two are separate requests, so a failed
 * letter leaves the disbursement in place and the button comes back as a disbursed study's.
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
            <CorrespondenceReasonDialog
                studyId={study.id}
                open={asking}
                onOpenChange={setAsking}
            />
        </>
    );
}

/** The letters this study is already in, each with its reprint. */
export function StudyLetters({
    letters,
}: {
    letters: StudyCorrespondence['letters'];
}) {
    if (letters.length === 0) {
        return null;
    }

    return (
        <div
            data-slot="study-letters"
            className="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm"
        >
            <span className="text-muted-foreground">أُدرجت في مراسلة رقم</span>
            {letters.map((letter) => (
                <span
                    key={letter.id}
                    className="inline-flex items-center gap-2"
                >
                    <LtrText>{letter.number}</LtrText>
                    <DownloadButton
                        size="sm"
                        variant="outline"
                        icon={actionIcons.downloadPdf}
                        href={pdf(letter.id).url}
                    >
                        إعادة طباعة
                    </DownloadButton>
                </span>
            ))}
        </div>
    );
}
