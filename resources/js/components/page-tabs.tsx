import { Link } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import type { KeyboardEvent } from 'react';
import { cn } from '@/lib/utils';

export type PageTab = {
    key: string;
    label: string;
    /** Shown as a small badge next to the label when it is a number. */
    count?: number;
    /** A tab with a link is a normal page load with its own URL (the lookup tables). */
    href?: string;
    /** Shows a red dot: the tab holds a field that failed validation. */
    invalid?: boolean;
};

type Props = {
    tabs: PageTab[];
    active: string;
    /** The accessible name of the strip. */
    label: string;
    /** Called when a button tab is chosen, by click or by the arrow keys. */
    onChange?: (key: string) => void;
    /** Ties each tab to the panel `tabPanelId(idPrefix, key)` it controls. */
    idPrefix?: string;
};

export const tabId = (idPrefix: string, key: string) =>
    `${idPrefix}-tab-${key}`;

export const tabPanelId = (idPrefix: string, key: string) =>
    `${idPrefix}-panel-${key}`;

/**
 * The tab the arrow keys move to. In RTL the first tab sits at the right, so the left arrow moves forward and the
 * right arrow back; Home and End jump to the ends. Any other key keeps the current tab.
 */
export function nextTabIndex(
    current: number,
    count: number,
    key: string,
    rtl: boolean,
): number {
    if (key === 'Home') {
        return 0;
    }

    if (key === 'End') {
        return count - 1;
    }

    const forward = rtl ? 'ArrowLeft' : 'ArrowRight';
    const backward = rtl ? 'ArrowRight' : 'ArrowLeft';

    if (key === forward) {
        return (current + 1) % count;
    }

    return key === backward ? (current - 1 + count) % count : current;
}

const STRIP_CLASS =
    '-mx-4 flex snap-x snap-mandatory overflow-x-auto border-b px-4 md:mx-0 md:px-0';

const TAB_CLASS =
    'relative inline-flex min-h-11 shrink-0 snap-start items-center gap-2 border-b-2 px-4 py-2 text-sm font-medium whitespace-nowrap transition-colors duration-150 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 motion-reduce:transition-none';

const stateClass = (selected: boolean) =>
    selected
        ? 'border-primary text-primary'
        : 'border-transparent text-muted-foreground hover:border-border hover:text-foreground';

function InvalidDot({ invalid }: { invalid?: boolean }) {
    if (!invalid) {
        return null;
    }

    return (
        <span
            role="img"
            aria-label="يحتوي على أخطاء"
            className="size-2 rounded-full bg-destructive"
        />
    );
}

function Count({ value }: { value?: number }) {
    if (value === undefined) {
        return null;
    }

    return (
        <span className="rounded-full bg-muted px-1.5 py-0.5 text-xs text-foreground tabular-nums">
            {value}
        </span>
    );
}

/**
 * One tab strip for the whole app: the accessible tablist pattern (roving tabindex, arrow keys, Home and End), an
 * underline in the accent colour, an optional count and horizontal scrolling with snap on narrow screens.
 */
export function PageTabs({ tabs, active, label, onChange, idPrefix }: Props) {
    const strip = useRef<HTMLDivElement>(null);
    const linked = tabs.some((tab) => tab.href !== undefined);

    useEffect(() => {
        strip.current
            ?.querySelector('[data-active="true"]')
            ?.scrollIntoView?.({ block: 'nearest', inline: 'nearest' });
    }, [active]);

    const onKeyDown = (event: KeyboardEvent<HTMLDivElement>) => {
        const current = tabs.findIndex((tab) => tab.key === active);
        const rtl = document.documentElement.dir === 'rtl';
        const next = nextTabIndex(current, tabs.length, event.key, rtl);

        if (next === current) {
            return;
        }

        event.preventDefault();
        onChange?.(tabs[next].key);
        strip.current
            ?.querySelectorAll<HTMLElement>('[role="tab"]')
            [next]?.focus();
    };

    if (linked) {
        return (
            <nav aria-label={label} ref={strip} className={STRIP_CLASS}>
                {tabs.map((tab) => (
                    <Link
                        key={tab.key}
                        href={tab.href ?? '#'}
                        aria-current={tab.key === active ? 'page' : undefined}
                        data-active={tab.key === active}
                        className={cn(TAB_CLASS, stateClass(tab.key === active))}
                    >
                        {tab.label}
                        <Count value={tab.count} />
                    </Link>
                ))}
            </nav>
        );
    }

    return (
        <div
            role="tablist"
            aria-label={label}
            ref={strip}
            onKeyDown={onKeyDown}
            className={STRIP_CLASS}
        >
            {tabs.map((tab) => {
                const selected = tab.key === active;

                return (
                    <button
                        key={tab.key}
                        type="button"
                        role="tab"
                        id={idPrefix ? tabId(idPrefix, tab.key) : undefined}
                        aria-selected={selected}
                        aria-controls={
                            idPrefix ? tabPanelId(idPrefix, tab.key) : undefined
                        }
                        tabIndex={selected ? 0 : -1}
                        data-active={selected}
                        onClick={() => onChange?.(tab.key)}
                        className={cn(TAB_CLASS, stateClass(selected))}
                    >
                        {tab.label}
                        <Count value={tab.count} />
                        <InvalidDot invalid={tab.invalid} />
                    </button>
                );
            })}
        </div>
    );
}
