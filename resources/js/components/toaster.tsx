import { X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { startDismissTimer, toast, useToasts } from '@/hooks/use-toast';
import type { ToastItem } from '@/hooks/use-toast';
import { cn } from '@/lib/utils';

const TONE_CLASS: Record<ToastItem['tone'], string> = {
    success:
        'border-green-600/40 bg-green-50 text-green-900 dark:bg-green-950 dark:text-green-100',
    error: 'border-red-600/40 bg-red-50 text-red-900 dark:bg-red-950 dark:text-red-100',
    info: 'border-border bg-card text-card-foreground',
};

function ToastCard({ item }: { item: ToastItem }) {
    const [paused, setPaused] = useState(false);

    useEffect(() => {
        if (paused) {
            return;
        }

        return startDismissTimer(item.id, item.duration);
    }, [paused, item.id, item.duration]);

    return (
        <div
            role={item.tone === 'error' ? 'alert' : 'status'}
            aria-live={item.tone === 'error' ? 'assertive' : 'polite'}
            className={cn(
                'pointer-events-auto flex items-start gap-3 rounded-lg border p-3 text-sm shadow-md motion-safe:animate-in motion-safe:fade-in-0 motion-safe:slide-in-from-bottom-2',
                TONE_CLASS[item.tone],
            )}
            onMouseEnter={() => setPaused(true)}
            onMouseLeave={() => setPaused(false)}
            onFocus={() => setPaused(true)}
            onBlur={() => setPaused(false)}
        >
            <p className="flex-1 self-center">{item.message}</p>
            {item.action && (
                <Button
                    type="button"
                    size="sm"
                    variant="secondary"
                    className="-my-1.5 shrink-0"
                    icon={item.action.icon}
                    onClick={() => {
                        toast.dismiss(item.id);
                        item.action?.onSelect();
                    }}
                >
                    {item.action.label}
                </Button>
            )}
            <button
                type="button"
                aria-label="إغلاق الإشعار"
                className="-m-2 flex size-11 shrink-0 items-center justify-center rounded-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-hidden lg:m-0 lg:size-6"
                onClick={() => toast.dismiss(item.id)}
            >
                <X className="size-4" />
            </button>
        </div>
    );
}

/** The single region toasts render into; mount it once in the app layout. */
export function Toaster() {
    const items = useToasts();

    return (
        <div className="pointer-events-none fixed inset-x-4 bottom-20 z-[60] flex flex-col gap-2 max-md:in-[body:has([data-sticky-actions])]:top-4 max-md:in-[body:has([data-sticky-actions])]:bottom-auto md:inset-x-auto md:end-4 md:top-4 md:bottom-auto md:w-96">
            {items.map((item) => (
                <ToastCard key={item.id} item={item} />
            ))}
        </div>
    );
}
