import { Link } from '@inertiajs/react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useVisibleNav } from '@/hooks/use-visible-nav';
import { cn } from '@/lib/utils';

/** Bottom navigation for small screens; the sidebar takes over from md up. */
export function MobileTabBar() {
    const items = useVisibleNav();
    const { isCurrentUrl } = useCurrentUrl();

    return (
        <nav
            aria-label="التنقل الرئيسي"
            className="fixed inset-x-0 bottom-0 z-40 flex border-t bg-background pb-[env(safe-area-inset-bottom)] md:hidden"
        >
            {items.map((item) => (
                <Link
                    key={item.title}
                    href={item.href}
                    prefetch
                    preserveState
                    className={cn(
                        'flex min-h-14 min-w-0 flex-1 flex-col items-center justify-center gap-1 px-1 text-xs font-medium text-muted-foreground',
                        isCurrentUrl(item.href) && 'text-primary',
                    )}
                    aria-current={isCurrentUrl(item.href) ? 'page' : undefined}
                >
                    <item.icon className="size-5" />
                    <span className="max-w-full truncate">{item.title}</span>
                </Link>
            ))}
        </nav>
    );
}
