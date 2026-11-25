import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

type Props = { children: ReactNode; className?: string };

/** Shared page width and padding for list and admin pages. */
export function PageContainer({ children, className }: Props) {
    return (
        <div
            className={cn(
                'mx-auto flex w-full max-w-7xl flex-1 flex-col gap-4 p-4 md:p-6',
                className,
            )}
        >
            {children}
        </div>
    );
}
