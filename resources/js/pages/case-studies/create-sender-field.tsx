import { FormField, FormGrid, FormSection } from '@/components/form-field';
import { OptionSelect } from '@/components/option-select';
import { Input } from '@/components/ui/input';
import { FIELD_LIMITS } from '@/lib/field-limits';

export type SenderFields = {
    sender_type: string;
    sender_committee_id: string;
    sender_name: string;
};

export type CommitteeOption = { id: number; name: string };

type Props = {
    values: SenderFields;
    errors: Record<string, string | undefined>;
    committees: CommitteeOption[];
    onChange: (values: SenderFields) => void;
};

const OTHER = 'other';
const OTHER_LABEL = 'أخرى';

/** The select shows one value: a committee id, or «أخرى». */
function selected(values: SenderFields): string {
    return values.sender_type === OTHER ? OTHER : values.sender_committee_id;
}

/** The sending party (issue #246): an active committee, or «أخرى» with a typed name. */
export function CreateSenderField({
    values,
    errors,
    committees,
    onChange,
}: Props) {
    const options = [
        ...committees.map((committee) => ({
            value: String(committee.id),
            label: committee.name,
        })),
        { value: OTHER, label: OTHER_LABEL },
    ];

    const choose = (value: string) =>
        onChange(
            value === OTHER
                ? {
                      sender_type: OTHER,
                      sender_committee_id: '',
                      sender_name: values.sender_name,
                  }
                : {
                      sender_type: value === '' ? '' : 'committee',
                      sender_committee_id: value,
                      sender_name: '',
                  },
        );

    return (
        <FormSection title="الجهة المرسلة">
            <FormGrid>
                <FormField
                    label="الجهة المرسلة"
                    htmlFor="sender"
                    error={errors.sender_type ?? errors.sender_committee_id}
                    required
                >
                    <OptionSelect
                        id="sender"
                        label="الجهة المرسلة"
                        value={selected(values)}
                        options={options}
                        emptyLabel={null}
                        onValueChange={choose}
                    />
                </FormField>
                {values.sender_type === OTHER && (
                    <FormField
                        label="اسم الجهة"
                        htmlFor="sender-name"
                        error={errors.sender_name}
                        required
                    >
                        <Input
                            id="sender-name"
                            className="min-h-11"
                            maxLength={FIELD_LIMITS.senderName}
                            value={values.sender_name}
                            onChange={(event) =>
                                onChange({
                                    ...values,
                                    sender_name: event.target.value,
                                })
                            }
                        />
                    </FormField>
                )}
            </FormGrid>
        </FormSection>
    );
}
