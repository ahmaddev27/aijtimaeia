import { Link } from '@inertiajs/react';
import { useId } from 'react';
import { ActionIcon } from '@/components/action-icon';
import { DownloadButton } from '@/components/download-button';
import { Button } from '@/components/ui/button';
import type { ButtonProps } from '@/components/ui/button';
import { actionIcons } from '@/lib/action-icons';
import { RECIPIENT_UNSET_MESSAGE } from '@/pages/correspondences/recipient-hint';

/** A letter a row already has: one current letter per study or case, so the row prints it instead of making another. */
export type RowLetter = { id: number; number: string };

/** What every list that draws these icons gives its rows: the two lists add their own fields. */
export type ActionRow = {
    id: number;
    number: string;
    status: { value: string; label: string };
    /** What the status allows, decided on the server: null when the status gets no letter. */
    send_mode?: 'create' | 'disburse' | null;
    /** The record's current letter, if it has one. */
    correspondence?: RowLetter | null;
};

/**
 * What differs between the lists, so the icons exist once: the words of each label, where each icon goes, and which
 * rows may be lettered, edited or deleted. The reasons of an icon that is off come in through the rules.
 */
export type RowActionKit<Row extends ActionRow> = {
    labels: {
        print: (number: string) => string;
        send: (number: string) => string;
        printLetter: (number: string) => string;
        edit: (number: string) => string;
        delete: (number: string) => string;
    };
    links: {
        print: (id: number) => string;
        edit: (id: number) => string;
        /** Where a row that is not disbursed yet goes to be disbursed first. */
        disburse: (id: number) => string;
        letterPdf: (letterId: number) => string;
    };
    /** Why a row whose status allows a letter still cannot get one here, or null. */
    askBlocked: (row: Row) => string | null;
    /** The server's rule for edit and delete: whether this row may still be changed. */
    changeable: (row: Row) => boolean;
    /** Where delete follows another rule than edit (a disbursed study may be deleted, not edited); defaults to `changeable`. */
    deletable?: (row: Row, rules: RowActionRules) => boolean;
};

export type RowActionRules = {
    canPrint: boolean;
    canCorrespond: boolean;
    canUpdate: boolean;
    canDelete: boolean;
    /** `case_studies.delete` and `disbursements.revert` together: the delete of a disbursed study. */
    canDeleteDisbursed?: boolean;
    canDisburse: boolean;
    /** `correspondences.view`: the letter's PDF needs it, so a creator without it cannot print an existing letter. */
    canViewLetters: boolean;
    recipientSet: boolean;
    notes: {
        needs_approval: string;
        letter_not_viewable: string;
        not_eligible: string;
        not_pending_update: string;
        /** Why delete is off for a study that is not deletable by this user (the studies list). */
        delete_needs_revert?: string;
        /** The same for the humanitarian list. */
        not_pending_delete?: string;
    };
};

/** The «إرسال مراسلة» icon of a row: confirm here, print the letter it has, go and disburse first, or off with its reason. */
export type SendState =
    | { kind: 'ask' }
    | { kind: 'print'; letter: RowLetter }
    | { kind: 'visit' }
    | { kind: 'off'; reason: string };

const off = (reason: string): SendState => ({ kind: 'off', reason });

/** The same order the study page's button follows: no letter for the status, recipient, then the permission. */
export function sendState<Row extends ActionRow>(
    row: Row,
    rules: RowActionRules,
    kit: RowActionKit<Row>,
): SendState {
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

    const blocked = kit.askBlocked(row);

    return blocked === null ? { kind: 'ask' } : off(blocked);
}

/** Whether the «إجراءات» column has anything to show this user at all. */
export const hasRowActions = (rules: RowActionRules): boolean =>
    rules.canPrint ||
    rules.canCorrespond ||
    rules.canUpdate ||
    rules.canDelete;

/** The 44px touch rule of app.css covers buttons, not the links drawn as buttons, so those two ask for it here. */
const linkTarget = 'pointer-coarse:min-h-11 pointer-coarse:min-w-11';

function SendButton<Row extends ActionRow>({
    row,
    state,
    kit,
    onAsk,
}: {
    row: Row;
    state: SendState;
    kit: RowActionKit<Row>;
    onAsk: (id: number) => void;
}) {
    const reasonId = useId();
    const label = kit.labels.send(row.number);

    if (state.kind === 'print') {
        return (
            <DownloadButton
                variant="ghost"
                size="icon"
                icon={actionIcons.printCorrespondence}
                aria-label={kit.labels.printLetter(row.number)}
                title={`مراسلة رقم ${state.letter.number}`}
                href={kit.links.letterPdf(state.letter.id)}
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
                <Link href={kit.links.disburse(row.id)}>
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

function EditIcon({
    label,
    href,
    reason,
}: {
    label: string;
    href: string;
    reason: string | null;
}) {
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
            <Link href={href}>
                <ActionIcon name="edit" />
            </Link>
        </Button>
    );
}

function DeleteIcon({
    id,
    label,
    reason,
    onDelete,
}: {
    id: number;
    label: string;
    reason: string | null;
    onDelete: (id: number) => void;
}) {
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
            onClick={() => onDelete(id)}
        />
    );
}

/** The icons of a row, in this order: its letter as a PDF, «إرسال مراسلة», edit and delete. */
export function RowActions<Row extends ActionRow>({
    row,
    rules,
    kit,
    onAsk,
    onDelete,
}: {
    row: Row;
    rules: RowActionRules;
    kit: RowActionKit<Row>;
    onAsk: (id: number) => void;
    onDelete: (id: number) => void;
}) {
    const changeable = kit.changeable(row);
    const deletable = kit.deletable ? kit.deletable(row, rules) : changeable;
    const deleteNote =
        rules.notes.delete_needs_revert ?? rules.notes.not_pending_delete ?? '';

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
                    aria-label={kit.labels.print(row.number)}
                    href={kit.links.print(row.id)}
                />
            )}
            {rules.canCorrespond && (
                <SendButton
                    row={row}
                    state={sendState(row, rules, kit)}
                    kit={kit}
                    onAsk={onAsk}
                />
            )}
            {rules.canUpdate && (
                <EditIcon
                    label={kit.labels.edit(row.number)}
                    href={kit.links.edit(row.id)}
                    reason={changeable ? null : rules.notes.not_pending_update}
                />
            )}
            {rules.canDelete && (
                <DeleteIcon
                    id={row.id}
                    label={kit.labels.delete(row.number)}
                    reason={deletable ? null : deleteNote}
                    onDelete={onDelete}
                />
            )}
        </div>
    );
}
