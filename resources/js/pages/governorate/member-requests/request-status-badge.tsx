import { Badge } from '@/components/ui/badge';
import type { RequestStatus } from './types';

const VARIANTS = {
    pending: 'warning',
    approved: 'success',
    rejected: 'danger',
} as const satisfies Record<RequestStatus, string>;

/** The one place a member request's status is drawn: amber while pending, green once approved, red when rejected. */
export function RequestStatusBadge({
    status,
    label,
}: {
    status: RequestStatus;
    label: string;
}) {
    return (
        <Badge variant={VARIANTS[status] ?? VARIANTS.pending} data-status={status}>
            {label}
        </Badge>
    );
}
