import { Badge } from '@/components/ui/badge';

/** Marks a record whose family cannot open the public form with its id. */
export function IdProblemBadge({ problem }: { problem: string | null }) {
    return problem && <Badge variant="danger">{problem}</Badge>;
}
