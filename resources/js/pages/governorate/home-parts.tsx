import { Link } from '@inertiajs/react';
import { useId } from 'react';
import type { ReactNode } from 'react';
import { LtrText } from '@/components/ltr-text';
import { formatNumber } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { HomeBudgetLine } from './home-types';

const CARD =
    'flex min-h-11 flex-col gap-1 rounded-lg border bg-card p-4 text-card-foreground';
const CARD_LINK =
    'transition-colors hover:border-primary/50 hover:bg-accent/40 focus-visible:ring-2 focus-visible:ring-ring';

type StatProps = {
    title: string;
    value: ReactNode;
    /** Where the number leads; absent when the account cannot open that list. */
    href?: string;
    hint?: string;
};

/** One number with its title. With a link, the whole card is the link. */
export function Stat({ title, value, href, hint }: StatProps) {
    const body = (
        <>
            <span className="text-sm text-muted-foreground">{title}</span>
            <span className="text-2xl font-bold">{value}</span>
            {hint && (
                <span className="text-xs text-muted-foreground">{hint}</span>
            )}
        </>
    );

    if (href === undefined) {
        return <div className={CARD}>{body}</div>;
    }

    return (
        <Link href={href} className={cn(CARD, CARD_LINK)}>
            {body}
        </Link>
    );
}

export const Count = ({ value }: { value: number }) => (
    <LtrText>{formatNumber(value)}</LtrText>
);

/** An amount with its own currency; never added to an amount of another one. */
export function Money({ amount, label }: { amount: string; label: string }) {
    return (
        <span className="inline-flex items-baseline gap-1 whitespace-nowrap">
            <LtrText>{formatNumber(Number(amount), 2)}</LtrText>
            <span className="text-xs font-normal text-muted-foreground">
                {label}
            </span>
        </span>
    );
}

export function Section({
    title,
    note,
    children,
}: {
    title: string;
    note?: string;
    children: ReactNode;
}) {
    const id = useId();

    return (
        <section aria-labelledby={id} className="flex flex-col gap-3">
            <h2 id={id} className="text-base font-bold">
                {title}
            </h2>
            {note && <p className="text-sm text-muted-foreground">{note}</p>}
            {children}
        </section>
    );
}

export const Grid = ({ children }: { children: ReactNode }) => (
    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
        {children}
    </div>
);

const FIGURES: { key: keyof HomeBudgetLine; title: string }[] = [
    { key: 'monthly', title: 'المخصص الشهري' },
    { key: 'carried', title: 'المرحّل' },
    { key: 'extra', title: 'الإضافي' },
    { key: 'spent', title: 'المصروف (بتاريخ الصرف)' },
    { key: 'remaining', title: 'المتبقي' },
];

/** The governorate's budget line of one currency; a negative remainder shows in the warning colour. */
export function BudgetCard({ line }: { line: HomeBudgetLine }) {
    const overspent = line.remaining.startsWith('-');

    return (
        <div className="rounded-lg border bg-card p-4">
            <h3 className="mb-2 font-bold">{line.currency_label}</h3>
            <dl className="grid gap-1 text-sm">
                {FIGURES.map(({ key, title }) => (
                    <div key={key} className="flex justify-between gap-2">
                        <dt className="text-muted-foreground">{title}</dt>
                        <dd
                            data-negative={
                                key === 'remaining' && overspent
                                    ? 'true'
                                    : undefined
                            }
                            className={cn(
                                key === 'remaining' && 'font-bold',
                                key === 'remaining' &&
                                    overspent &&
                                    'text-destructive',
                            )}
                        >
                            <Money
                                amount={line[key]}
                                label={line.currency_label}
                            />
                        </dd>
                    </div>
                ))}
            </dl>
        </div>
    );
}
