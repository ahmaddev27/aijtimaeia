import { LtrText } from '@/components/ltr-text';
import { usagePercent } from '@/lib/intake-codes';

type Props = { used: number; generated: number };

/** «المستعملة X من Y» with a thin bar: how much of what a governorate was given has been spent. */
export function UsageBar({ used, generated }: Props) {
    const percent = usagePercent(used, generated);

    return (
        <div className="min-w-36 space-y-1">
            <p className="text-sm">
                المستعملة <LtrText>{String(used)}</LtrText> من{' '}
                <LtrText>{String(generated)}</LtrText>
            </p>
            <div
                role="progressbar"
                aria-label="نسبة الاستعمال"
                aria-valuemin={0}
                aria-valuemax={100}
                aria-valuenow={percent}
                className="h-1.5 w-full overflow-hidden rounded-full bg-muted"
            >
                <div
                    className="h-full rounded-full bg-primary"
                    style={{ width: `${percent}%` }}
                />
            </div>
        </div>
    );
}
