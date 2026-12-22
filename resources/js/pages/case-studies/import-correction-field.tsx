import { useId } from 'react';
import { OptionSelect } from '@/components/option-select';
import { Input } from '@/components/ui/input';
import {
    isNumericKey,
    listFor,
    suggestionsFor,
} from '@/lib/import-corrections';
import type { AllowedLists } from '@/lib/import-corrections';

type Props = {
    row: number;
    fieldKey: string;
    column: string | null;
    /** What the field shows: the user's text, else the text the check saw. */
    value: string;
    allowed: AllowedLists;
    onChange: (text: string) => void;
};

/**
 * The field that fixes one cell of the file on the page: a list of the allowed values for a list column, free text
 * (numeric keyboard for ids, phones and amounts) for the rest. The file itself is never changed.
 */
export function ImportCorrectionField({
    row,
    fieldKey,
    column,
    value,
    allowed,
    onChange,
}: Props) {
    const id = useId();
    const label = `تصحيح ${column ?? fieldKey} في الصف ${row}`;
    const list = listFor(fieldKey, allowed);
    const suggestions = suggestionsFor(fieldKey, allowed);

    if (list !== null) {
        return (
            <div role="group" aria-label={label}>
                <OptionSelect
                    id={id}
                    label={label}
                    value={list.includes(value) ? value : ''}
                    options={list.map((item) => ({ value: item, label: item }))}
                    onValueChange={onChange}
                />
            </div>
        );
    }

    return (
        <>
            <Input
                id={id}
                aria-label={label}
                value={value}
                inputMode={isNumericKey(fieldKey) ? 'numeric' : undefined}
                autoComplete="off"
                list={suggestions.length > 0 ? `${id}-list` : undefined}
                className="min-h-11"
                onChange={(event) => onChange(event.target.value)}
            />
            {suggestions.length > 0 && (
                <datalist id={`${id}-list`}>
                    {suggestions.map((item) => (
                        <option key={item} value={item} />
                    ))}
                </datalist>
            )}
        </>
    );
}
