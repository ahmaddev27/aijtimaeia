import { LtrText } from '@/components/ltr-text';

/** The amount as a number, then the currency's Arabic name in small gray text. */
export function Amount({
    amount,
    currency,
}: {
    amount: string | null;
    currency: string | null;
}) {
    // A study has no amount until it is disbursed.
    if (!amount) {
        return <span>—</span>;
    }

    return (
        <span className="inline-flex items-baseline gap-1 whitespace-nowrap">
            <LtrText>{amount}</LtrText>
            <span className="text-xs text-muted-foreground">{currency ?? ''}</span>
        </span>
    );
}
