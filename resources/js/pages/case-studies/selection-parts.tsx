import { LtrText } from '@/components/ltr-text';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { actionIcons } from '@/lib/action-icons';
import { RecipientHint } from '../correspondences/recipient-hint';
import { blockedReason, isDisbursed } from './selection';
import type { SelectableRow } from './selection';

/** The tick box of a disbursed row; a row that cannot be ticked now is disabled and its reason sits beside it. */
export function RowCheckbox<T extends SelectableRow>({
    row,
    chosen,
    onToggle,
    touch = false,
}: {
    row: T;
    chosen: T[];
    onToggle: (row: T, checked: boolean) => void;
    /** On a card the box sits in a 44px label, the touch target; in a table row a label would open the row. */
    touch?: boolean;
}) {
    if (!isDisbursed(row)) {
        return null;
    }

    const box = (
        <Checkbox
            className={touch ? 'size-6' : undefined}
            aria-label={`تحديد ${row.number}`}
            checked={chosen.some((other) => other.id === row.id)}
            disabled={blockedReason(row, chosen) !== null}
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

/** Why a disbursed row is grey, and its letter's number once (muted: it is information, not a warning). */
export function RowNote({
    row,
    chosen,
}: {
    row: SelectableRow;
    chosen: SelectableRow[];
}) {
    const letter = isDisbursed(row) ? row.correspondence : null;
    // A row with a letter says so below; it needs no second grey line.
    const reason =
        isDisbursed(row) && !letter ? blockedReason(row, chosen) : null;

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

/** «إرسال مراسلة (N)»: one study makes an individual letter, two or more a group letter. */
export function SelectionBar({
    count,
    busy,
    recipientSet,
    onSend,
    onClear,
}: {
    count: number;
    busy: boolean;
    recipientSet: boolean;
    onSend: () => void;
    onClear: () => void;
}) {
    return (
        <div
            data-slot="selection-bar"
            className="sticky bottom-3 z-20 flex flex-wrap items-center gap-2 rounded-xl border bg-card p-3 shadow-lg"
        >
            <Button
                type="button"
                className="min-h-11"
                icon={actionIcons.sendCorrespondence}
                disabled={busy || !recipientSet}
                onClick={onSend}
            >
                إرسال مراسلة ({count})
            </Button>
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
            {!recipientSet && <RecipientHint />}
        </div>
    );
}
