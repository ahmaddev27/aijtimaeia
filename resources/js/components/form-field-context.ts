import { createContext, useContext } from 'react';
import { mergeDescribedBy } from '@/lib/form-errors';

type FieldState = { controlId: string; errorId: string; invalid: boolean };

export const FormFieldContext = createContext<FieldState | null>(null);

type AriaProps = {
    'aria-invalid'?: boolean | 'true' | 'false' | 'grammar' | 'spelling';
    'aria-describedby'?: string;
};

/**
 * The aria props that tie a control to the error of the FormField around it. A control spreads
 * the result after its own props and keeps whatever it already described itself with.
 */
export function useFieldAria(
    id: string | undefined,
    own: AriaProps,
): AriaProps {
    const field = useContext(FormFieldContext);

    if (!field?.invalid || id !== field.controlId) {
        return {};
    }

    return {
        'aria-invalid': true,
        'aria-describedby': mergeDescribedBy(
            own['aria-describedby'],
            field.errorId,
        ),
    };
}
