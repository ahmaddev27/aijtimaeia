import { LtrText } from '@/components/ltr-text';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { actionIcons } from '@/lib/action-icons';
import { RecipientHint } from '../correspondences/recipient-hint';
import { blockedReason, isDisbursed, isTickable } from './selection';
import type { SelectableRow, SelectionRights } from './selection';

/** The tick box of a row the user may act on; a row that cannot be ticked now is disabled and its reason sits beside it. */
export function RowCheckbox<T extends SelectableRow>({
    row,
    chosen,
    rights,
    onToggle,
    touch = false,
}: {
    row: T;
    chosen: T[];
    rights: SelectionRights;
    onToggle: (row: T, checked: boolean) => void;
    /** On a card the box sits in a 44px label, the touch target; in a table row a label would open the row. */
    touch?: boolean;
}) {
    const tickable = isTickable(row, rights);

    if (!tickable && !(rights.letter && isDisbursed(row))) {
        return null;
    }

    const box = (
        <Checkbox
            className={touch ? 'size-6' : undefined}
            aria-label={`تحديد ${row.number}`}
            checked={chosen.some((other) => other.id === row.id)}
            disabled={
                !tickable || blockedReason(row, chosen, rights) !== null
            }
            onCheckedChange={(value) => onToggle(row, value === true)}
        />
    );

    return touch ? (
        <label className="flex size-11 shrink-0 cursor-pointer items-center justify-center">
            {box}
        </label>
    ) : (
        box
    );
}

/** Why a row is grey (the room is full), and a disbursed row's letter number (muted: information, not a warning). */
export function RowNote({
    row,
    chosen,
    rights,
}: {
    row: SelectableRow;
    chosen: SelectableRow[];
    rights: SelectionRights;
}) {
    const letter = isDisbursed(row) ? row.correspondence : null;
    const reason = blockedReason(row, chosen, rights);

    return (
        <>
            {reason !== null && (
                <span className="block text-xs text-muted-foreground">
                    {reason}
                </span>
            )}
            {letter && (
                <span className="block text-xs text-muted-foreground">
                    مراسلة رقم <LtrText>{letter.number}</LtrText>
                </span>
            )}
        </>
    );
}

/**
 * «إرسال مراسلة (N)» and «حذف المحدد (N)»: one study makes an individual letter, two or more a group letter. The
 * letter button is off with a short hint while a ticked study cannot join one (`sendBlocked`); delete stays on.
 */
export function SelectionBar({
    count,
    busy,
    recipientSet,
    canSend = true,
    canDelete = false,
    sendBlocked = null,
    onSend,
    onDelete,
    onClear,
}: {
    count: number;
    busy: boolean;
    recipientSet: boolean;
    /** The user may make letters at all (`correspondences.create`). */
    canSend?: boolean;
    canDelete?: boolean;
    /** Why a letter cannot be made from what is ticked, or null. */
    sendBlocked?: string | null;
    onSend: () => void;
    onDelete?: () => void;
    onClear: () => void;
}) {
    return (
        <div
            data-slot="selection-bar"
            className="sticky bottom-[calc(4rem+env(safe-area-inset-bottom))] z-20 flex flex-wrap items-center gap-2 rounded-xl border bg-card p-3 shadow-lg md:bottom-3"
        >
            {canSend && (
                <Button
                    type="button"
                    className="min-h-11"
                    icon={actionIcons.sendCorrespondence}
                    disabled={busy || !recipientSet || sendBlocked !== null}
                    onClick={onSend}
                >
                    إرسال مراسلة ({count})
                </Button>
            )}
            {canDelete && (
                <Button
                    type="button"
                    variant="soft-destructive"
                    className="min-h-11"
                    icon={actionIcons.delete}
                    disabled={busy}
                    onClick={onDelete}
                >
                    حذف المحدد ({count})
                </Button>
            )}
            <Button
                type="button"
                variant="outline"
                className="min-h-11"
                icon={actionIcons.clearFilters}
                disabled={busy}
                onClick={onClear}
            >
                إلغاء التحديد
            </Button>
            {canSend && !recipientSet && <RecipientHint />}
            {canSend && recipientSet && sendBlocked !== null && (
                <p
                    role="note"
                    data-slot="send-blocked-hint"
                    className="w-full text-sm text-muted-foreground"
                >
                    {sendBlocked}
                </p>
            )}
        </div>
    );
}
