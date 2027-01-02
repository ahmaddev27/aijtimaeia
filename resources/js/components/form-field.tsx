import { useId } from 'react';
import type { ReactNode } from 'react';
import { FormFieldContext } from '@/components/form-field-context';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

type Props = {
    label: string;
    /** The control's id. Leave it out to use a generated one, handed to a `children` function. */
    htmlFor?: string;
    error?: string;
    hint?: string;
    required?: boolean;
    /** Marks an empty box that is still asked for with «ناقص». */
    missing?: boolean;
    /** Spans both columns of a FormGrid (long text, address, notes). */
    wide?: boolean;
    children: ReactNode | ((id: string) => ReactNode);
};

/**
 * Label, control, hint and server-side (Arabic) validation error in one block.
 * While there is an error the control (through `useFieldAria`) gets `aria-invalid` and
 * `aria-describedby`, which is also what the focus-first-error handler in app.tsx looks for.
 */
export function FormField({
    label,
    htmlFor,
    error,
    hint,
    required,
    missing,
    wide,
    children,
}: Props) {
    const generatedId = useId();
    const errorId = useId();
    const controlId = htmlFor ?? generatedId;
    const state = { controlId, errorId, invalid: Boolean(error) };

    return (
        <FormFieldContext value={state}>
            <div
                className={cn(
                    'grid content-start gap-2',
                    wide && 'md:col-span-2',
                )}
            >
                <div className="flex flex-wrap items-center gap-2">
                    <Label htmlFor={controlId}>
                        {label}
                        {required && (
                            <span className="text-destructive" aria-hidden="true">
                                {' *'}
                            </span>
                        )}
                    </Label>
                    {missing && <Badge variant="warning">ناقص</Badge>}
                </div>
                {typeof children === 'function'
                    ? children(controlId)
                    : children}
                {hint && !error && (
                    <p className="text-xs text-muted-foreground">{hint}</p>
                )}
                <InputError id={errorId} message={error} />
            </div>
        </FormFieldContext>
    );
}

type SectionProps = {
    title: string;
    description?: string;
    className?: string;
    children: ReactNode;
};

/** A titled group of fields: the only card on a form page, never nested. */
export function FormSection({
    title,
    description,
    className,
    children,
}: SectionProps) {
    const headingId = useId();

    return (
        <section
            aria-labelledby={headingId}
            className={cn(
                'grid gap-4 rounded-lg border bg-card p-4 text-card-foreground shadow md:p-6',
                className,
            )}
        >
            <header className="grid gap-1">
                <h2 id={headingId} className="text-base font-bold">
                    {title}
                </h2>
                {description && (
                    <p className="text-sm text-muted-foreground">
                        {description}
                    </p>
                )}
            </header>
            {children}
        </section>
    );
}

/** One column under `md`, two from `md`; a `wide` FormField spans both. */
export function FormGrid({
    className,
    children,
}: {
    className?: string;
    children: ReactNode;
}) {
    return (
        <div className={cn('grid gap-4 md:grid-cols-2', className)}>
            {children}
        </div>
    );
}

/**
 * Actions sit at the end side (the left in RTL). Put cancel first in the DOM and the primary
 * action last, so the primary lands at the far end and focus order matches the visual order.
 * The sticky bar sits above the fixed mobile tab bar (3.5rem, its border and the safe area) so it never covers inputs.
 * Its marker moves the toasts of a phone to the top, or they would lie over the buttons.
 * `flush` is for a bar that ends a PageContainer: on a phone it cancels the page padding, so the bar
 * spans the screen and rests on the tab bar.
 */
export function FormActions({
    sticky = false,
    flush = false,
    className,
    children,
}: {
    sticky?: boolean;
    flush?: boolean;
    className?: string;
    children: ReactNode;
}) {
    return (
        <div
            data-sticky-actions={sticky || undefined}
            className={cn(
                'flex flex-wrap items-center justify-end gap-3',
                className,
                sticky &&
                    'sticky bottom-[calc(3.5rem+1px+env(safe-area-inset-bottom))] z-10 border-t bg-background/95 py-3 backdrop-blur md:bottom-0',
                flush &&
                    'max-md:-mx-4 max-md:mt-auto max-md:-mb-4 max-md:px-4 max-md:[&>button]:flex-1',
            )}
        >
            {children}
        </div>
    );
}

/** The line above a form that explains the red star; shown only on forms that have a required field. */
export function RequiredNote({ className }: { className?: string }) {
    return (
        <p className={cn('text-sm text-muted-foreground', className)}>
            <span className="text-destructive" aria-hidden="true">
                *
            </span>{' '}
            حقل مطلوب
        </p>
    );
}
