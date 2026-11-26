import type { ReactNode } from 'react';
import { EmptyState } from '@/components/empty-state';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { cn } from '@/lib/utils';

type Props = {
    title: string;
    description?: string;
    action?: ReactNode;
    /** Shows the Arabic empty state instead of the chart. */
    empty?: boolean;
    className?: string;
    children: ReactNode;
};

/** The frame every dashboard chart shares: a title, a short line, and an empty state. */
export function ChartCard({
    title,
    description,
    action,
    empty = false,
    className,
    children,
}: Props) {
    return (
        <Card className={cn('gap-4 py-5', className)}>
            <CardHeader className="flex-row items-start justify-between gap-3">
                <div className="flex flex-col gap-1">
                    <CardTitle className="text-base">{title}</CardTitle>
                    {description && (
                        <CardDescription>{description}</CardDescription>
                    )}
                </div>
                {action}
            </CardHeader>
            <CardContent>
                {empty ? (
                    <EmptyState
                        title="لا توجد بيانات بعد"
                        description="ستظهر هنا الأرقام عند توفر بيانات."
                    />
                ) : (
                    children
                )}
            </CardContent>
        </Card>
    );
}
