import type { ReactNode } from 'react';

type Props = {
    title: ReactNode;
    description?: ReactNode;
    actions?: ReactNode;
};

export function PageHeader({ title, description, actions }: Props) {
    return (
        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div className="space-y-1">
                <h1 className="text-xl font-bold tracking-tight md:text-2xl">
                    {title}
                </h1>
                {description && (
                    <p className="text-sm text-muted-foreground">
                        {description}
                    </p>
                )}
            </div>
            {actions && (
                <div className="flex flex-wrap items-center gap-2">
                    {actions}
                </div>
            )}
        </div>
    );
}
