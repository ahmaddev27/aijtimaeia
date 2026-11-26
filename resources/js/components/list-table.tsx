import { router } from '@inertiajs/react';
import type { ComponentProps, MouseEvent, ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** The table of a list page: from md up, a sticky header inside a scrolling frame. */
export function ListTable({ children }: { children: ReactNode }) {
    return (
        <div className="hidden max-h-[70vh] overflow-auto rounded-lg border md:block">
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
    return <td className={cn('p-3 align-middle', className)} {...props} />;
}

function open(event: MouseEvent<HTMLElement>, href: string) {
    if (!(event.target as HTMLElement).closest('a, button')) {
        router.visit(href);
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
        >
            {children}
        </tr>
    );
}

/** IDs, numbers, dates and amounts keep their order inside RTL text. */
export function LtrText({ children }: { children: ReactNode }) {
    return (
        <bdi dir="ltr" className="tabular-nums">
            {children}
        </bdi>
    );
}
