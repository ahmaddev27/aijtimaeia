import { Badge } from '@/components/ui/badge';

/** Marks a request whose decision already travelled to the committee in a letter. */
export function SentBadge() {
    return (
        <Badge variant="neutral" data-sent="true">
            مُرسل للجنة
        </Badge>
    );
}
