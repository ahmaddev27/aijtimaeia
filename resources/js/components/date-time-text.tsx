import { cn } from '@/lib/utils';

type Props = {
    /** A date and time already formatted by the server, such as 18-02-2026 10:00. */
    value: string | null | undefined;
    className?: string;
};

/**
 * Shows a date and time in one left-to-right run so the time never jumps in
 * front of the date inside Arabic text; one muted dash when it is missing.
 */
export function DateTimeText({ value, className }: Props) {
    if (!value) {
        return <span className="text-muted-foreground">—</span>;
    }

    return (
        <bdi dir="ltr" className={cn('tabular-nums', className)}>
            {value}
        </bdi>
    );
}
