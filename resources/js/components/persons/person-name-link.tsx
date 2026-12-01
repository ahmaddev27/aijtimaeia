import { Link } from '@inertiajs/react';
import { personLink } from '@/lib/persons';

/** The person's name as a link to the details page; hovering prefetches it. */
export function PersonNameLink({ id, name }: { id: number; name: string }) {
    return (
        <Link
            {...personLink(id)}
            className="font-medium text-primary hover:underline max-md:inline-flex max-md:min-h-11 max-md:items-center"
        >
            {name}
        </Link>
    );
}
