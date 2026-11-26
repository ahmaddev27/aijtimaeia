import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { Option } from '@/lib/case-study';

type Props = {
    id: string;
    value: string;
    options: Option[];
    onChange: (value: string) => void;
};

/** A single choice from a short list, at the touch size of the other fields. */
export function OptionSelect({ id, value, options, onChange }: Props) {
    return (
        <Select value={value} onValueChange={onChange}>
            <SelectTrigger id={id} className="min-h-11 w-full">
                <SelectValue placeholder="— اختر —" />
            </SelectTrigger>
            <SelectContent>
                {options.map((option) => (
                    <SelectItem key={option.value} value={option.value}>
                        {option.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}
