import type { LucideIcon } from 'lucide-react';
import { Inbox, SearchX } from 'lucide-react';
import type { ReactNode } from 'react';

type Props = {
    /** «none»: nothing exists yet. «filtered»: something exists, but not with these filters. */
    kind?: 'none' | 'filtered';
    title?: string;
    description?: string;
    icon?: LucideIcon;
    action?: ReactNode;
};

export function EmptyState({
    kind = 'none',
    title = 'لا توجد بيانات',
    description,
    icon: Icon = kind === 'filtered' ? SearchX : Inbox,
    action,
}: Props) {
    return (
        <div className="flex flex-col items-center justify-center gap-3 rounded-lg border border-dashed p-8 text-center">
            <Icon
                className="size-10 text-muted-foreground"
                aria-hidden="true"
            />
            <p className="font-medium">{title}</p>
            {description && (
                <p className="max-w-sm text-sm text-muted-foreground">
                    {description}
                </p>
            )}
            {action}
        </div>
    );
}
