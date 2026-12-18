import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { ActionIcon } from '@/components/action-icon';
import { Button } from '@/components/ui/button';
import { actionIcons } from '@/lib/action-icons';
import { show as showDisbursement } from '@/routes/external-disbursements';
import { PrintLetter } from '../case-studies/correspondence-button';
import { CorrespondenceConfirmDialog } from '../case-studies/correspondence-confirm-dialog';
import {
    RECIPIENT_UNSET_MESSAGE,
    RecipientHint,
} from '../correspondences/recipient-hint';

export type CaseCorrespondence = {
    /** What the status allows: make the letter now, disburse first, or nothing yet (null). */
    mode: 'create' | 'disburse' | null;
    /** Why the button is off, or null. */
    disabled_reason: string | null;
    /** False while the letter settings still hold no real recipient: the server refuses every letter then. */
    recipient_set: boolean;
    /** The case's current letter: one letter per case, so with one the button prints it. */
    letter: { id: number; number: string } | null;
    /** False for someone who may make letters but not view them: the print button is then off. */
    letter_viewable: boolean;
};

/**
 * «إرسال مراسلة» of a humanitarian case: a disbursed case without a letter goes to the confirmation dialog, with one
 * the button prints it (one letter per case), a case still in a batch goes to its approval screen first, and any
 * other status is off with its reason.
 */
export function CaseCorrespondenceButton({
    caseId,
    correspondence,
}: {
    caseId: number;
    correspondence: CaseCorrespondence;
}) {
    const [asking, setAsking] = useState(false);

    if (correspondence.letter !== null) {
        return (
            <PrintLetter
                letter={correspondence.letter}
                viewable={correspondence.letter_viewable}
            />
        );
    }

    const recipientUnset = !correspondence.recipient_set;
    const reason = recipientUnset
        ? RECIPIENT_UNSET_MESSAGE
        : correspondence.disabled_reason;
    const goesToApproval =
        correspondence.mode === 'disburse' && reason === null;

    return (
        <>
            {goesToApproval ? (
                <Button asChild variant="outline" className="min-h-11">
                    <Link href={showDisbursement.url(caseId)}>
                        <ActionIcon name="sendCorrespondence" />
                        إرسال مراسلة
                    </Link>
                </Button>
            ) : (
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11"
                    icon={actionIcons.sendCorrespondence}
                    disabled={reason !== null}
                    title={reason ?? undefined}
                    onClick={() => setAsking(true)}
                >
                    إرسال مراسلة
                </Button>
            )}
            {recipientUnset && <RecipientHint />}
            {!recipientUnset && reason !== null && (
                <p
                    role="note"
                    className="w-full text-sm text-muted-foreground"
                >
                    {reason}
                </p>
            )}
            <CorrespondenceConfirmDialog
                externalCaseId={caseId}
                open={asking}
                onOpenChange={setAsking}
            />
        </>
    );
}
