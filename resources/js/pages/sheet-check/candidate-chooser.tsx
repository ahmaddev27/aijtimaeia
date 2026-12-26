import { useId } from 'react';
import type { ReactNode } from 'react';
import { LtrText } from '@/components/ltr-text';
import { Button } from '@/components/ui/button';
import { actionIcons } from '@/lib/action-icons';
import { formatNumber } from '@/lib/format';
import type {
    SheetCandidate,
    SheetCheckRow,
    SheetChoice,
} from '@/lib/sheet-check';

/** The ref that says: none of the offered people. */
const NOBODY = 'none';

type Props = {
    row: SheetCheckRow;
    choice: SheetChoice | undefined;
    disabled: boolean;
    onChoose: (row: number, choice: SheetChoice | null) => void;
};

function Option({
    name,
    checked,
    onSelect,
    children,
}: {
    name: string;
    checked: boolean;
    onSelect: () => void;
    children: ReactNode;
}) {
    return (
        <label className="flex min-h-11 cursor-pointer items-start gap-3 rounded-md border p-3 has-checked:border-primary has-checked:bg-primary/5">
            <input
                type="radio"
                name={name}
                checked={checked}
                onChange={onSelect}
                className="mt-1 size-4 shrink-0 accent-primary"
            />
            <span className="min-w-0 break-words">{children}</span>
        </label>
    );
}

function receivedText({ received, count }: SheetCandidate): string {
    if (received === null) {
        return 'له سجل لا تملك صلاحية عرضه';
    }

    return received
        ? `استلم، عدد المرات: ${formatNumber(count)}`
        : 'لم يستلم';
}

function CandidateText({ candidate }: { candidate: SheetCandidate }) {
    return (
        <>
            <span className="block font-medium">{candidate.name}</span>
            <span className="block text-xs text-muted-foreground">
                <LtrText>{candidate.national_id ?? '—'}</LtrText>
                {candidate.governorate && `، ${candidate.governorate}`}،{' '}
                {candidate.relation_label}
            </span>
            <span className="block text-sm">
                {receivedText(candidate)}
                {candidate.received && candidate.last_date && (
                    <>
                        ، آخرها <LtrText>{candidate.last_date}</LtrText>
                    </>
                )}
            </span>
        </>
    );
}

/** Who is meant by a row. The token ties the pick to the list it was made from. */
export function CandidateChooser({ row, choice, disabled, onChoose }: Props) {
    const name = useId();
    const token = row.choice_token;

    if (token === null) {
        return null;
    }

    const select = (ref: string) => () => onChoose(row.row, { ref, token });

    return (
        <fieldset disabled={disabled} className="space-y-2">
            <legend className="mb-2 text-sm font-medium">
                من المقصود بالسطر {row.row}؟
            </legend>
            {row.candidates.map((candidate) => (
                <Option
                    key={candidate.ref}
                    name={name}
                    checked={choice?.ref === candidate.ref}
                    onSelect={select(candidate.ref)}
                >
                    <CandidateText candidate={candidate} />
                </Option>
            ))}
            <Option
                name={name}
                checked={choice?.ref === NOBODY}
                onSelect={select(NOBODY)}
            >
                لا أحد منهم
            </Option>
            {row.more_candidates > 0 && (
                <p className="text-sm text-muted-foreground">
                    أسماء قريبة أخرى لم يستلم أصحابها:{' '}
                    {formatNumber(row.more_candidates)}.
                </p>
            )}
            {choice && (
                <Button
                    type="button"
                    variant="ghost"
                    className="min-h-11"
                    icon={actionIcons.cancel}
                    onClick={() => onChoose(row.row, null)}
                >
                    إلغاء الاختيار
                </Button>
            )}
        </fieldset>
    );
}
