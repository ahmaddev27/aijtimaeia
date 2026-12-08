import { LtrText } from '@/components/ltr-text';
import type { CurrencyTotal } from './types';

/** One total per currency; the currencies are never added together. */
export function Totals({ totals }: { totals: CurrencyTotal[] }) {
    if (totals.length === 0) {
        return <span>—</span>;
    }

    return (
        <span className="flex flex-col gap-0.5">
            {totals.map((total) => (
                <span key={total.currency} className="whitespace-nowrap">
                    <LtrText>{total.total}</LtrText>{' '}
                    <span className="text-xs text-muted-foreground">
                        {total.currency_label}
                    </span>
                </span>
            ))}
        </span>
    );
}
