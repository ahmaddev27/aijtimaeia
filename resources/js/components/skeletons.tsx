import { Skeleton } from '@/components/ui/skeleton';

type TableSkeletonProps = { rows?: number; columns?: number };

export function TableSkeleton({ rows = 5, columns = 4 }: TableSkeletonProps) {
    return (
        <div className="space-y-2" role="status" aria-label="جاري التحميل">
            {Array.from({ length: rows }, (_, row) => (
                <div key={row} className="flex gap-3">
                    {Array.from({ length: columns }, (_, column) => (
                        <Skeleton key={column} className="h-11 flex-1" />
                    ))}
                </div>
            ))}
        </div>
    );
}

export function CardSkeleton({ count = 3 }: { count?: number }) {
    return (
        <div className="space-y-3" role="status" aria-label="جاري التحميل">
            {Array.from({ length: count }, (_, index) => (
                <Skeleton key={index} className="h-24 w-full" />
            ))}
        </div>
    );
}
