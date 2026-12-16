import { Link } from '@inertiajs/react';
import { useId } from 'react';
import { ActionIcon } from '@/components/action-icon';
import { DownloadButton } from '@/components/download-button';
import { Button } from '@/components/ui/button';
import { actionIcons } from '@/lib/action-icons';
import { letter, show } from '@/routes/case-studies';
import { RECIPIENT_UNSET_MESSAGE } from '../correspondences/recipient-hint';
import { blockedReason } from './selection';
import type { SelectableRow } from './selection';

export type ActionRow = SelectableRow & {
    /** What the status allows, decided on the server (the study page's rule): null for a rejected study. */
    send_mode?: 'create' | 'disburse' | null;
};

export type RowActionRules = {
    canPrint: boolean;
    canCorrespond: boolean;
    canDisburse: boolean;
    recipientSet: boolean;
    notes: { needs_approval: string; not_eligible: string };
};

/** The «إرسال مراسلة» icon of a row: ask for the reason here, go and disburse first, or off with its reason. */
export type SendState =
    | { kind: 'ask' }
    | { kind: 'visit' }
    | { kind: 'off'; reason: string };

const off = (reason: string): SendState => ({ kind: 'off', reason });

/** The same order the study page's button follows: no letter for the status, recipient, then the permission. */
export function sendState(row: ActionRow, rules: RowActionRules): SendState {
    const mode = row.send_mode ?? null;

    if (mode === null) {
        return off(rules.notes.not_eligible);
    }

    if (!rules.recipientSet) {
        return off(RECIPIENT_UNSET_MESSAGE);
    }

    if (mode === 'disburse') {
        return rules.canDisburse
            ? { kind: 'visit' }
            : off(rules.notes.needs_approval);
    }

    const blocked = blockedReason(row, []);

    return blocked === null ? { kind: 'ask' } : off(blocked);
}

/** Whether the «إجراءات» column has anything to show this user at all. */
export const hasRowActions = (rules: RowActionRules): boolean =>
    rules.canPrint || rules.canCorrespond;

const buttonClass = 'min-h-11 min-w-11 md:min-h-9 md:min-w-9';

function SendButton({
    row,
    state,
    onAsk,
}: {
    row: ActionRow;
    state: SendState;
    onAsk: (id: number) => void;
}) {
    const reasonId = useId();
    const label = `إرسال مراسلة للدراسة ${row.number}`;

    if (state.kind === 'visit') {
        return (
            <Button
                asChild
                variant="ghost"
                size="icon"
                className={buttonClass}
                aria-label={label}
            >
                <Link href={show(row.id, { query: { send: 1 } })}>
                    <ActionIcon name="print" />
                </Link>
            </Button>
        );
    }

    return (
        <span
            className="inline-flex"
            title={state.kind === 'off' ? state.reason : undefined}
        >
            <Button
                type="button"
                variant="ghost"
                size="icon"
                className={buttonClass}
                icon={actionIcons.print}
                aria-label={label}
                aria-describedby={state.kind === 'off' ? reasonId : undefined}
                disabled={state.kind === 'off'}
                onClick={() => onAsk(row.id)}
            />
            {state.kind === 'off' && (
                <span id={reasonId} className="sr-only">
                    {state.reason}
                </span>
            )}
        </span>
    );
}

/** The two icons of a study row: its letter as a PDF, and «إرسال مراسلة». */
export function RowActions({
    row,
    rules,
    onAsk,
}: {
    row: ActionRow;
    rules: RowActionRules;
    onAsk: (id: number) => void;
}) {
    return (
        <div data-slot="row-actions" className="flex items-center gap-1">
            {rules.canPrint && (
                <DownloadButton
                    variant="ghost"
                    size="icon"
                    className={buttonClass}
                    icon={actionIcons.downloadPdf}
                    aria-label={`تحميل كتاب الدراسة ${row.number} PDF`}
                    href={letter(row.id).url}
                />
            )}
            {rules.canCorrespond && (
                <SendButton
                    row={row}
                    state={sendState(row, rules)}
                    onAsk={onAsk}
                />
            )}
        </div>
    );
}
