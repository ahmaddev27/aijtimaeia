import { Link } from '@inertiajs/react';
import { useId } from 'react';
import { ActionIcon } from '@/components/action-icon';
import { DownloadButton } from '@/components/download-button';
import { Button } from '@/components/ui/button';
import type { ButtonProps } from '@/components/ui/button';
import { actionIcons } from '@/lib/action-icons';
import { edit, letter, show } from '@/routes/case-studies';
import { pdf } from '@/routes/correspondences';
import { RECIPIENT_UNSET_MESSAGE } from '../correspondences/recipient-hint';
import { blockedReason } from './selection';
import type { SelectableRow, StudyLetter } from './selection';

export type ActionRow = SelectableRow & {
    /** What the status allows, decided on the server (the study page's rule): null for a rejected study. */
    send_mode?: 'create' | 'disburse' | null;
};

export type RowActionRules = {
    canPrint: boolean;
    canCorrespond: boolean;
    canUpdate: boolean;
    canDelete: boolean;
    canDisburse: boolean;
    /** `correspondences.view`: the letter's PDF needs it, so a creator without it cannot print an existing letter. */
    canViewLetters: boolean;
    recipientSet: boolean;
    notes: {
        needs_approval: string;
        letter_not_viewable: string;
        not_eligible: string;
        not_pending_update: string;
        not_pending_delete: string;
    };
};

/** The «إرسال مراسلة» icon of a row: confirm here, print the letter it has, go and disburse first, or off with its reason. */
export type SendState =
    | { kind: 'ask' }
    | { kind: 'print'; letter: StudyLetter }
    | { kind: 'visit' }
    | { kind: 'off'; reason: string };

const off = (reason: string): SendState => ({ kind: 'off', reason });

/** The same order the study page's button follows: no letter for the status, recipient, then the permission. */
export function sendState(row: ActionRow, rules: RowActionRules): SendState {
    const mode = row.send_mode ?? null;

    if (mode === null) {
        return off(rules.notes.not_eligible);
    }

    if (row.correspondence) {
        return rules.canViewLetters
            ? { kind: 'print', letter: row.correspondence }
            : off(rules.notes.letter_not_viewable);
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
    rules.canPrint ||
    rules.canCorrespond ||
    rules.canUpdate ||
    rules.canDelete;

/** Edit and delete follow the server's rule (CaseStudyEditService::lockPending): a pending study only. */
const isPending = (row: ActionRow): boolean => row.status.value === 'pending';

/** The 44px touch rule of app.css covers buttons, not the links drawn as buttons, so those two ask for it here. */
const linkTarget = 'pointer-coarse:min-h-11 pointer-coarse:min-w-11';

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

    if (state.kind === 'print') {
        return (
            <DownloadButton
                variant="ghost"
                size="icon"
                icon={actionIcons.printCorrespondence}
                aria-label={`طباعة مراسلة الدراسة ${row.number}`}
                title={`مراسلة رقم ${state.letter.number}`}
                href={pdf(state.letter.id).url}
            />
        );
    }

    if (state.kind === 'visit') {
        return (
            <Button
                asChild
                variant="ghost"
                size="icon"
                className={linkTarget}
                aria-label={label}
            >
                <Link href={show(row.id, { query: { send: 1 } })}>
                    <ActionIcon name="sendCorrespondence" />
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
                icon={actionIcons.sendCorrespondence}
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

/** An icon that is off keeps its reason in the title and, for a screen reader, in its description. */
function OffIcon({
    label,
    reason,
    icon,
    variant = 'ghost',
}: {
    label: string;
    reason: string;
    icon: ButtonProps['icon'];
    variant?: ButtonProps['variant'];
}) {
    const reasonId = useId();

    return (
        <span className="inline-flex" title={reason}>
            <Button
                type="button"
                variant={variant}
                size="icon"
                icon={icon}
                aria-label={label}
                aria-describedby={reasonId}
                disabled
            />
            <span id={reasonId} className="sr-only">
                {reason}
            </span>
        </span>
    );
}

function EditIcon({ row, reason }: { row: ActionRow; reason: string | null }) {
    const label = `تعديل دراسة الحالة ${row.number}`;

    if (reason !== null) {
        return (
            <OffIcon label={label} reason={reason} icon={actionIcons.edit} />
        );
    }

    return (
        <Button
            asChild
            variant="ghost"
            size="icon"
            className={linkTarget}
            aria-label={label}
        >
            <Link href={edit(row.id)}>
                <ActionIcon name="edit" />
            </Link>
        </Button>
    );
}

function DeleteIcon({
    row,
    reason,
    onDelete,
}: {
    row: ActionRow;
    reason: string | null;
    onDelete: (id: number) => void;
}) {
    const label = `حذف دراسة الحالة ${row.number}`;

    if (reason !== null) {
        return (
            <OffIcon
                label={label}
                reason={reason}
                icon={actionIcons.delete}
                variant="soft-destructive"
            />
        );
    }

    return (
        <Button
            type="button"
            variant="soft-destructive"
            size="icon"
            icon={actionIcons.delete}
            aria-label={label}
            onClick={() => onDelete(row.id)}
        />
    );
}

/** The icons of a study row, in this order: its letter as a PDF, «إرسال مراسلة», edit and delete. */
export function RowActions({
    row,
    rules,
    onAsk,
    onDelete,
}: {
    row: ActionRow;
    rules: RowActionRules;
    onAsk: (id: number) => void;
    onDelete: (id: number) => void;
}) {
    const pending = isPending(row);

    return (
        <div
            data-slot="row-actions"
            // `w-max` keeps the icons on one line: a table cell may otherwise shrink to the width of one icon.
            className="flex w-max items-center gap-1"
        >
            {rules.canPrint && (
                <DownloadButton
                    variant="ghost"
                    size="icon"
                    icon={actionIcons.print}
                    aria-label={`طباعة دراسة الحالة ${row.number}`}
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
            {rules.canUpdate && (
                <EditIcon
                    row={row}
                    reason={pending ? null : rules.notes.not_pending_update}
                />
            )}
            {rules.canDelete && (
                <DeleteIcon
                    row={row}
                    reason={pending ? null : rules.notes.not_pending_delete}
                    onDelete={onDelete}
                />
            )}
        </div>
    );
}
