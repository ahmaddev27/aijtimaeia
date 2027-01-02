import { Badge } from '@/components/ui/badge';
import type { LinkStatus } from './types';

const VARIANTS = {
    open: 'neutral',
    pending: 'warning',
    closed: 'success',
    rejected: 'danger',
} as const;

export function LinkStatusBadge({ status }: { status: LinkStatus }) {
    const variant = VARIANTS[status.value as keyof typeof VARIANTS];

    return <Badge variant={variant ?? 'neutral'}>{status.label}</Badge>;
}
