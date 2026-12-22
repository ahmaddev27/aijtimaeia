import { AppAlert } from '@/components/app-alert';
import { Button } from '@/components/ui/button';
import { actionIcons } from '@/lib/action-icons';
import {
    bulkChoices,
    choiceLabel,
    KIND_LABELS,
    unchosen,
} from '@/lib/import-diff';
import type {
    Choices,
    DiffKind,
    DiffRow,
    ImportChoice,
    ImportDiffs,
} from '@/lib/import-diff';

type Props = {
    diffs: ImportDiffs;
    choices: Choices;
    onChange: (next: Choices) => void;
};

const KINDS: DiffKind[] = ['missing', 'name', 'other'];

function Values({ row }: { row: DiffRow }) {
    if (row.fields.length === 0) {
        return null;
    }

    return (
        <dl className="grid gap-2 text-sm sm:grid-cols-[auto_1fr_1fr]">
            {row.fields.map((field) => (
                <div
                    key={field.field}
                    className="grid gap-1 sm:col-span-3 sm:grid-cols-subgrid"
                >
                    <dt className="font-bold">{field.label}</dt>
                    <dd>
                        <span className="text-muted-foreground">عندنا:</span>{' '}
                        {field.ours ?? '-'}
                    </dd>
                    <dd>
                        <span className="text-muted-foreground">في الملف:</span>{' '}
                        {field.file ?? '-'}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

function DiffCard({
    row,
    choice,
    onPick,
}: {
    row: DiffRow;
    choice: ImportChoice | undefined;
    onPick: (choice: ImportChoice) => void;
}) {
    return (
        <li
            className="space-y-3 rounded-xl border p-4"
            data-testid={`diff-row-${row.row}`}
        >
            <p className="font-bold">
                الصف {row.row} - {KIND_LABELS[row.kind]}
            </p>
            <Values row={row} />
            {row.study_governorate_only && choice === 'file' && (
                <p className="text-sm text-muted-foreground">
                    تُسجَّل الدراسة على محافظة الملف، ويبقى الشخص بمحافظته في
                    الهيكل.
                </p>
            )}
            <fieldset className="flex flex-wrap gap-2">
                <legend className="sr-only">اختيار الصف {row.row}</legend>
                {row.allowed.map((option) => (
                    <label
                        key={option}
                        className="flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border px-3 has-[:checked]:border-primary has-[:checked]:bg-primary/10"
                    >
                        <input
                            type="radio"
                            name={`diff-${row.row}`}
                            checked={choice === option}
                            onChange={() => onPick(option)}
                        />
                        {choiceLabel(row.kind, option)}
                    </label>
                ))}
            </fieldset>
        </li>
    );
}

/** The rows that differ from the registry: their count by kind, a bulk choice, and a choice per row. */
export function ImportDiffChoices({ diffs, choices, onChange }: Props) {
    if (diffs.rows.length === 0) {
        return null;
    }

    const waiting = unchosen(diffs.rows, choices);

    return (
        <section className="space-y-3" aria-label="الصفوف المختلفة عن الهيكل">
            <AppAlert
                tone="warning"
                title={`صفوف مختلفة عن الهيكل (${diffs.rows.length})`}
            >
                <ul className="list-disc ps-5">
                    {KINDS.filter((kind) => diffs.counts[kind] > 0).map(
                        (kind) => (
                            <li key={kind}>
                                {KIND_LABELS[kind]}: {diffs.counts[kind]}
                            </li>
                        ),
                    )}
                </ul>
                <p className="mt-2">
                    {waiting === 0
                        ? 'اخترت لكل الصفوف المختلفة، ويمكنك الحفظ.'
                        : `اختر لكل صف قبل الحفظ، بقي ${waiting}.`}
                </p>
            </AppAlert>
            <div className="flex flex-wrap gap-2">
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11"
                    icon={actionIcons.confirm}
                    onClick={() =>
                        onChange(bulkChoices(diffs.rows, 'ours', choices))
                    }
                >
                    بياناتنا للصفوف المختلفة
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11"
                    icon={actionIcons.confirm}
                    onClick={() =>
                        onChange(bulkChoices(diffs.rows, 'file', choices))
                    }
                >
                    بيانات الملف للكل
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11"
                    icon={actionIcons.cancel}
                    onClick={() => onChange(bulkChoices(diffs.rows, 'skip'))}
                >
                    تخطي الكل
                </Button>
            </div>
            {diffs.counts.missing > 0 && (
                <p className="text-sm text-muted-foreground">
                    الهويات غير الموجودة في الهيكل ({diffs.counts.missing})
                    تبقى على اختيارها الظاهر في بطاقتها، ولا يغيّرها «بياناتنا
                    للصفوف المختلفة» ولا «بيانات الملف للكل».
                </p>
            )}
            <ul className="space-y-3">
                {diffs.rows.map((row) => (
                    <DiffCard
                        key={row.row}
                        row={row}
                        choice={choices[row.row]}
                        onPick={(choice) =>
                            onChange({ ...choices, [row.row]: choice })
                        }
                    />
                ))}
            </ul>
        </section>
    );
}
