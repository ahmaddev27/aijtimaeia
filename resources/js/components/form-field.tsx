import { useId } from 'react';
import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

type Props = {
    label: string;
    htmlFor: string;
    error?: string;
    hint?: string;
    required?: boolean;
    /** Spans both columns of a FormGrid (long text, address, notes). */
    wide?: boolean;
    children: ReactNode;
};

/** Label, control, hint and server-side (Arabic) validation error in one block. */
export function FormField({
    label,
    htmlFor,
    error,
    hint,
    required,
    wide,
    children,
}: Props) {
    return (
        <div className={cn('grid gap-2', wide && 'md:col-span-2')}>
            <Label htmlFor={htmlFor}>
                {label}
                {required && (
                    <span className="text-destructive" aria-hidden="true">
                        {' *'}
                    </span>
                )}
            </Label>
            {children}
            {hint && !error && (
                <p className="text-sm text-muted-foreground">{hint}</p>
            )}
            <InputError message={error} />
        </div>
    );
}

type SectionProps = {
    title: string;
    description?: string;
    children: ReactNode;
};

/** A titled group of fields: the only card on a form page, never nested. */
export function FormSection({ title, description, children }: SectionProps) {
    const headingId = useId();

    return (
        <section
            aria-labelledby={headingId}
            className="grid gap-4 rounded-lg border bg-card p-4 text-card-foreground md:p-6"
        >
            <header className="grid gap-1">
                <h2 id={headingId} className="text-base font-semibold">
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
 * The primary action goes first (the start side in RTL), then cancel. The sticky bar
 * sits above the fixed mobile tab bar (4rem plus the safe area) so it never covers inputs.
 */
export function FormActions({
    sticky = false,
    children,
}: {
    sticky?: boolean;
    children: ReactNode;
}) {
    return (
        <div
            className={cn(
                'flex flex-wrap items-center gap-3',
                sticky &&
                    'sticky bottom-[calc(4rem+env(safe-area-inset-bottom))] z-10 border-t bg-background/95 py-3 backdrop-blur md:bottom-0',
            )}
        >
            {children}
        </div>
    );
}

/** The line above a form that explains the red star; shown only on forms that have a required field. */
export function RequiredNote() {
    return (
        <p className="text-sm text-muted-foreground">
            <span className="text-destructive" aria-hidden="true">
                *
            </span>{' '}
            حقل مطلوب
        </p>
    );
}
