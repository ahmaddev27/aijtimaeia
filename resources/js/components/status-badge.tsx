import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';

export type StudyStatus = 'pending' | 'disbursed' | 'rejected';

const TONES: Record<StudyStatus, string> = {
    pending:
        'border-amber-600/30 bg-amber-50 text-amber-900 dark:bg-amber-950 dark:text-amber-100',
    disbursed:
        'border-green-700/30 bg-green-50 text-green-900 dark:bg-green-950 dark:text-green-100',
    rejected:
        'border-red-600/30 bg-red-50 text-red-900 dark:bg-red-950 dark:text-red-100',
};

type Props = { status: string; label: string; className?: string };

/** The one place a case-study status is drawn: amber while pending, green once disbursed, red when rejected. */
export function StatusBadge({ status, label, className }: Props) {
    const tone = TONES[status as StudyStatus] ?? TONES.pending;

    return (
        <Badge
            variant="outline"
            data-status={status}
            className={cn(tone, className)}
        >
            {label}
        </Badge>
    );
}
