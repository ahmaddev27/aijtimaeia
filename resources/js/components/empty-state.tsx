import type { LucideIcon } from 'lucide-react';
import { Inbox } from 'lucide-react';
import type { ReactNode } from 'react';

type Props = {
    title?: string;
    description?: string;
    icon?: LucideIcon;
    action?: ReactNode;
};

export function EmptyState({
    title = 'لا توجد بيانات',
    description,
    icon: Icon = Inbox,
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
