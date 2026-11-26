import { ChevronDown } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { nextVisibleCount } from '@/lib/list-rules';

/** A phone shows this many cards first; the rest are one tap away, so a page of 50 is not 9000px tall. */
export const MOBILE_STEP = 15;

type Props<T> = {
    items: T[];
    /** Returns the `<li>` of one item. */
    renderItem: (item: T) => ReactNode;
    className?: string;
};

/** The cards of a list under md, 15 at a time. Below md only: from md the table shows every row. */
export function MobileList<T>({
    items,
    renderItem,
    className = 'space-y-3',
}: Props<T>) {
    const [shown, setShown] = useState(MOBILE_STEP);
    const [seen, setSeen] = useState(items);

    if (seen !== items) {
        setSeen(items);
        setShown(MOBILE_STEP);
    }

    return (
        <div className="md:hidden">
            <ul className={className}>
                {items.slice(0, shown).map(renderItem)}
            </ul>
            {items.length > shown && (
                <Button
                    type="button"
                    variant="outline"
                    className="mt-3 min-h-11 w-full"
                    icon={ChevronDown}
                    onClick={() =>
                        setShown(
                            nextVisibleCount(
                                shown,
                                MOBILE_STEP,
                                items.length,
                            ),
                        )
                    }
                >
                    عرض المزيد ({items.length - shown})
                </Button>
            )}
        </div>
    );
}
