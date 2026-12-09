import { Deferred } from '@inertiajs/react';
import { DateTimeText } from '@/components/date-time-text';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Skeleton } from '@/components/ui/skeleton';
import type { TimelineItem } from './types';

type Props = {
    open: boolean;
    timeline: TimelineItem[] | null;
    onClose: () => void;
};

function Steps({ items }: { items: TimelineItem[] }) {
    return (
        <ol className="grid gap-4 px-4 pb-6" aria-label="سجل التذكرة">
            {items.map((item, index) => (
                <li
                    key={`${item.kind}-${index}`}
                    className="grid gap-1 border-s-2 ps-3"
                >
                    <span className="font-medium">{item.label}</span>
                    {item.by && (
                        <span className="text-sm text-muted-foreground">
                            بواسطة {item.by}
                        </span>
                    )}
                    {item.detail && (
                        <span className="text-sm">{item.detail}</span>
                    )}
                    <DateTimeText
                        value={item.at}
                        className="text-xs text-muted-foreground"
                    />
                </li>
            ))}
        </ol>
    );
}

/** The story of one ticket. Its data is a deferred prop: the list never waits for it. */
export function TimelinePanel({ open, timeline, onClose }: Props) {
    return (
        <Sheet open={open} onOpenChange={(next) => !next && onClose()}>
            <SheetContent side="right" className="overflow-y-auto">
                <SheetHeader>
                    <SheetTitle>سجل التذكرة</SheetTitle>
                    <SheetDescription>
                        من ولّدها ومن كشف رقمها ومن استعملها أو ألغاها. الهويات
                        التي كُتبت خطأً لا تُحفظ، يُحفظ عدد المحاولات ووقتها فقط.
                    </SheetDescription>
                </SheetHeader>
                <Deferred
                    data="timeline"
                    fallback={<Skeleton className="mx-4 h-32" />}
                >
                    <Steps items={timeline ?? []} />
                </Deferred>
            </SheetContent>
        </Sheet>
    );
}
