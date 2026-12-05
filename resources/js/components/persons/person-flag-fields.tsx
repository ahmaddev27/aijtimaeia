import { useState } from 'react';
import { FormSection } from '@/components/form-field';
import { Checkbox } from '@/components/ui/checkbox';

type Props = {
    leadership?: boolean;
    allowance?: boolean;
};

type FlagProps = {
    name: string;
    label: string;
    checked: boolean;
    onChange: (checked: boolean) => void;
};

/**
 * A checkbox that always posts: an unchecked box sends nothing in a plain form, so the hidden input carries the
 * 0 or 1 that lets the server clear a flag as well as set it.
 */
function FlagCheckbox({ name, label, checked, onChange }: FlagProps) {
    return (
        <label className="flex min-h-11 items-center gap-3 text-sm">
            <Checkbox
                checked={checked}
                onCheckedChange={(on) => onChange(on === true)}
                className="size-5"
            />
            <input type="hidden" name={name} value={checked ? '1' : '0'} />
            {label}
        </label>
    );
}

/** The two list flags of a person: the leadership body and the allowance list. */
export function PersonFlagFields({
    leadership = false,
    allowance = false,
}: Props) {
    const [isLeadership, setIsLeadership] = useState(leadership);
    const [inAllowance, setInAllowance] = useState(allowance);

    return (
        <FormSection title="القوائم" className="xl:col-span-2">
            <FlagCheckbox
                name="is_leadership"
                label="عضو هيئة القيادة"
                checked={isLeadership}
                onChange={setIsLeadership}
            />
            <FlagCheckbox
                name="in_allowance_list"
                label="ضمن كشف النثرية وأمناء السر"
                checked={inAllowance}
                onChange={setInAllowance}
            />
        </FormSection>
    );
}
