import { FormField, FormSection } from '@/components/form-field';
import { Input } from '@/components/ui/input';

type Props = {
    /** A new key empties the input, so that picking the same edited file fires again. */
    inputKey: number;
    error?: string;
    hint: string;
    disabled: boolean;
    onPick: (file: File | null) => void;
};

/** The card that takes the Excel file of the screens that read one. */
export function FileCard({ inputKey, error, hint, disabled, onPick }: Props) {
    return (
        <FormSection title="الملف">
            <FormField
                label="ملف Excel"
                htmlFor="sheet-file"
                error={error}
                hint={hint}
                required
            >
                <Input
                    key={inputKey}
                    id="sheet-file"
                    type="file"
                    accept=".xlsx"
                    className="min-h-11"
                    disabled={disabled}
                    onChange={(event) =>
                        onPick(event.target.files?.[0] ?? null)
                    }
                />
            </FormField>
        </FormSection>
    );
}
