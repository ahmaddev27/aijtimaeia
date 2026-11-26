import { Combobox } from '@/components/combobox';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { ComboboxOption } from '@/lib/combobox';
import { NO_SELECTION, SHORT_LIST_MAX } from '@/lib/select-value';
import { cn } from '@/lib/utils';

type Props = {
    id: string;
    /** Name of the field in a plain form; the value is posted through a hidden input. */
    name?: string;
    /** The field's label: the title of the phone sheet. */
    label?: string;
    value: string;
    onValueChange: (value: string) => void;
    options: ComboboxOption[];
    /** Leave out for a required field: there is then no «no selection» row. */
    emptyLabel?: string | null;
    /** Shown instead of the empty label while disabled, to say why. */
    disabledLabel?: string;
    /** Search even a short list. */
    searchable?: boolean;
    disabled?: boolean;
    className?: string;
    'aria-invalid'?: boolean;
    'aria-describedby'?: string;
};

const DEFAULT_EMPTY_LABEL = '— اختر —';

function ShortSelect(props: Props) {
    const { id, name, value, options, disabled, className } = props;
    const emptyLabel =
        props.emptyLabel === undefined
            ? DEFAULT_EMPTY_LABEL
            : props.emptyLabel;
    const placeholder =
        disabled && props.disabledLabel
            ? props.disabledLabel
            : (emptyLabel ?? DEFAULT_EMPTY_LABEL);

    return (
        <>
            <Select
                value={value === '' && emptyLabel ? NO_SELECTION : value}
                disabled={disabled}
                onValueChange={(next) =>
                    props.onValueChange(next === NO_SELECTION ? '' : next)
                }
            >
                <SelectTrigger
                    id={id}
                    aria-invalid={props['aria-invalid']}
                    aria-describedby={props['aria-describedby']}
                    className={cn('min-h-11', className)}
                >
                    <SelectValue placeholder={placeholder} />
                </SelectTrigger>
                <SelectContent>
                    {emptyLabel && (
                        <SelectItem value={NO_SELECTION}>
                            {placeholder}
                        </SelectItem>
                    )}
                    {options.map((option) => (
                        <SelectItem key={option.value} value={option.value}>
                            {option.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            {name && <input type="hidden" name={name} value={value} />}
        </>
    );
}

/**
 * The one dropdown of a form: a searchable Combobox for a long list, a plain Select for a short
 * fixed one. Both hold the same string value, and «no selection» is always the empty string.
 */
export function OptionSelect(props: Props) {
    const short = props.options.length <= SHORT_LIST_MAX && !props.searchable;

    if (short) {
        return <ShortSelect {...props} />;
    }

    return (
        <Combobox
            {...props}
            className={cn('min-h-11', props.className)}
        />
    );
}
