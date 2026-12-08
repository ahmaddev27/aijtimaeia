import { Badge } from '@/components/ui/badge';
import type { IncomingStatus } from './types';

const VARIANTS = {
    new: 'warning',
    processing: 'secondary',
    finished: 'success',
} as const satisfies Record<IncomingStatus, string>;

/** A new letter is highlighted amber until the committee opens it; green once every name is handled. */
export function LetterStatusBadge({
    status,
    label,
}: {
    status: IncomingStatus;
    label: string;
}) {
    return (
        <Badge variant={VARIANTS[status] ?? VARIANTS.new} data-status={status}>
            {label}
        </Badge>
    );
}
