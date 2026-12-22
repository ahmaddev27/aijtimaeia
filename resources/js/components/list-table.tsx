import { router } from '@inertiajs/react';
import type { ComponentProps, MouseEvent, ReactNode } from 'react';
import { opensInNewTab, shouldIgnoreRowClick } from '@/lib/list-rules';
import type { RowClick } from '@/lib/list-rules';
import { cn } from '@/lib/utils';

/**
 * The table of a list page: from md up, a sticky header. The frame is only as tall as the
 * window (minus the header, the filters and the pager) so the wheel scrolls the page first.
 *
 * The frame is `relative` on purpose: the `sr-only` notes inside a row (an off icon's reason) are absolutely
 * positioned, and without a positioned frame their containing block is the whole page. A note of a row far down
 * the scrolled frame then sits below the pager and stretches the page into an empty area, the longer the more rows.
 */
export function ListTable({ children }: { children: ReactNode }) {
    return (
        <div className="relative hidden max-h-[calc(100dvh-13rem)] overflow-auto rounded-xl border bg-card shadow md:block">
            <table className="w-full text-sm">{children}</table>
        </div>
    );
}

export function Th({ className, ...props }: ComponentProps<'th'>) {
    return (
        <th
            className={cn(
                'sticky top-0 z-10 h-11 bg-muted px-3 text-start font-medium whitespace-nowrap text-muted-foreground',
                className,
            )}
            {...props}
        />
    );
}

export function Td({ className, ...props }: ComponentProps<'td'>) {
    return (
        <td
            className={cn('h-11 px-3 py-1 align-middle', className)}
            {...props}
        />
    );
}

function clickOf(event: MouseEvent<HTMLElement>): RowClick {
    return {
        button: event.button,
        shiftKey: event.shiftKey,
        onInteractive:
            (event.target as HTMLElement).closest('a, button') !== null,
        hasSelection: (window.getSelection()?.toString() ?? '') !== '',
    };
}

/** Ctrl or Cmd opens the page in a new tab, as a link would. */
function open(event: MouseEvent<HTMLElement>, href: string) {
    if (shouldIgnoreRowClick(clickOf(event))) {
        return;
    }

    if (event.ctrlKey || event.metaKey) {
        window.open(href, '_blank', 'noopener');

        return;
    }

    router.visit(href);
}

/** The middle button opens a new tab, as on a link. */
function openInNewTab(event: MouseEvent<HTMLElement>, href: string) {
    if (opensInNewTab(clickOf(event))) {
        event.preventDefault();
        window.open(href, '_blank', 'noopener');
    }
}

/**
 * A row that opens its details page where there is one. The link inside the row stays the
 * keyboard route; the click on the row is for the mouse.
 */
export function ClickableRow({
    href,
    className,
    children,
}: {
    href: string | null;
    className?: string;
    children: ReactNode;
}) {
    return (
        <tr
            className={cn(
                'border-t transition-colors hover:bg-muted/50',
                href && 'cursor-pointer',
                className,
            )}
            onClick={href ? (event) => open(event, href) : undefined}
            onAuxClick={href ? (event) => openInNewTab(event, href) : undefined}
        >
            {children}
        </tr>
    );
}
