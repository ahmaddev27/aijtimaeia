import { Badge } from '@/components/ui/badge';
import type { PersonFields } from '@/lib/case-study';

type Props = {
    person: PersonFields;
    governorate?: string;
};

/** A compact reminder of who the letter is for, shown after the lookup and above the alerts. */
export function PersonSummary({ person, governorate }: Props) {
    if (person.full_name === '' && person.national_id === '') {
        return null;
    }

    return (
        <section
            aria-label="ملخص الشخص"
            className="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-lg border bg-card p-4 text-card-foreground shadow"
        >
            <span className="font-bold">{person.full_name || '—'}</span>
            <bdi dir="ltr" className="text-sm tabular-nums">
                {person.national_id || '—'}
            </bdi>
            {governorate && <Badge variant="neutral">{governorate}</Badge>}
        </section>
    );
}
