import { businessTimeZone } from '@/lib/business-time-zone';
import { formatDateTime } from '@/lib/format';

/** «آخر دخول» of an account: date and time in business time, or a note while it never signed in. */
export function LastLogin({ value }: { value: string | null }) {
    const text = formatDateTime(value, businessTimeZone(), true);

    if (text === '') {
        return <span className="text-muted-foreground">لم يسجل دخول</span>;
    }

    return <bdi dir="ltr">{text}</bdi>;
}
