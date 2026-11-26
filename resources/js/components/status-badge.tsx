import { Badge } from '@/components/ui/badge';

export type StudyStatus = 'pending' | 'disbursed' | 'rejected';

const VARIANTS = {
    pending: 'warning',
    disbursed: 'success',
    rejected: 'danger',
} as const satisfies Record<StudyStatus, string>;

type Props = { status: string; label: string; className?: string };

/** The one place a case-study status is drawn: amber while pending, green once disbursed, red when rejected. */
export function StatusBadge({ status, label, className }: Props) {
    const variant = VARIANTS[status as StudyStatus] ?? VARIANTS.pending;

    return (
        <Badge variant={variant} data-status={status} className={className}>
            {label}
        </Badge>
    );
}
