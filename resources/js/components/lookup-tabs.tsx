import { Link } from '@inertiajs/react';
import { cn } from '@/lib/utils';

export type LookupTab = { value: string; label: string };

type Props = {
    tabs: LookupTab[];
    active: string;
    hrefFor: (type: string) => string;
};

/** The five lookup tables as links, so every tab is a normal page load with its own URL. */
export function LookupTabs({ tabs, active, hrefFor }: Props) {
    return (
        <nav
            aria-label="الجداول المرجعية"
            className="flex flex-wrap gap-2 border-b pb-2"
        >
            {tabs.map((tab) => (
                <Link
                    key={tab.value}
                    href={hrefFor(tab.value)}
                    aria-current={tab.value === active ? 'page' : undefined}
                    className={cn(
                        'inline-flex min-h-11 items-center rounded-md px-3 py-2 text-sm font-medium',
                        tab.value === active
                            ? 'bg-primary text-primary-foreground'
                            : 'text-muted-foreground hover:bg-muted',
                    )}
                >
                    {tab.label}
                </Link>
            ))}
        </nav>
    );
}
