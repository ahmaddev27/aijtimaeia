import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

type SectionProps = {
    title: string;
    icon: LucideIcon;
    children: ReactNode;
    className?: string;
};

/** A titled card that groups one kind of detail; the icon uses one stroke width everywhere. */
export function DetailSection({
    title,
    icon: Icon,
    children,
    className,
}: SectionProps) {
    return (
        <section
            aria-label={title}
            className={cn('rounded-lg border bg-card p-4 shadow md:p-5', className)}
        >
            <h2 className="mb-4 flex items-center gap-2 text-base font-bold">
                <Icon
                    aria-hidden="true"
                    strokeWidth={1.75}
                    className="size-5 text-primary"
                />
                {title}
            </h2>
            {children}
        </section>
    );
}

/** A label/value grid: one column on mobile, two from `sm`. */
export function DetailGrid({
    children,
    columns = 2,
}: {
    children: ReactNode;
    columns?: 1 | 2 | 3;
}) {
    const cols = {
        1: 'grid-cols-1',
        2: 'grid-cols-1 sm:grid-cols-2',
        3: 'grid-cols-1 sm:grid-cols-2 xl:grid-cols-3',
    }[columns];

    return <dl className={cn('grid gap-x-6 gap-y-4', cols)}>{children}</dl>;
}

type FieldProps = {
    label: string;
    value: ReactNode;
    /** IDs, phones, amounts and dates: shown in a bdi with dir ltr so they never flip. */
    numeric?: boolean;
    /** Long text spans the whole row. */
    wide?: boolean;
};

const isEmpty = (value: ReactNode) =>
    value === null || value === undefined || value === '' || value === false;

/** One label and value; an empty value shows a muted dash. */
export function DetailField({ label, value, numeric, wide }: FieldProps) {
    return (
        <div
            className={cn('flex flex-col gap-1', wide && 'sm:col-span-full')}
        >
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="font-medium break-words">
                {isEmpty(value) ? (
                    <span className="text-muted-foreground">—</span>
                ) : numeric ? (
                    <bdi dir="ltr" className="tabular-nums">
                        {value}
                    </bdi>
                ) : (
                    value
                )}
            </dd>
        </div>
    );
}
