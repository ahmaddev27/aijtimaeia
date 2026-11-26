import { Link } from '@inertiajs/react';
import { Ellipsis } from 'lucide-react';
import { useState } from 'react';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useVisibleNav } from '@/hooks/use-visible-nav';
import type { VisibleNavItem } from '@/lib/navigation';
import { activeNavItem, groupVisibleNav } from '@/lib/navigation-groups';
import { cn } from '@/lib/utils';

const MAX_TABS = 5;

const TAB_CLASS =
    'flex min-h-14 min-w-0 flex-1 flex-col items-center justify-center gap-1 px-1 text-xs font-medium text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset focus-visible:outline-hidden';

/** Up to five tabs fit as they are; more become four tabs plus a "more" entry. */
function splitTabs(items: VisibleNavItem[]) {
    if (items.length <= MAX_TABS) {
        return { tabs: items, overflow: [] as VisibleNavItem[] };
    }

    return {
        tabs: items.slice(0, MAX_TABS - 1),
        overflow: items.slice(MAX_TABS - 1),
    };
}

const ICON_PILL = 'rounded-full px-4 py-0.5 transition-colors duration-150';

function TabIcon({
    icon: Icon,
    active,
}: {
    icon: VisibleNavItem['icon'];
    active: boolean;
}) {
    return (
        <span className={cn(ICON_PILL, active && 'bg-primary/10')}>
            <Icon className="size-5" />
        </span>
    );
}

function MoreSheet({
    items,
    activeTitle,
    open,
    onOpenChange,
}: {
    items: VisibleNavItem[];
    activeTitle: string | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent side="bottom" className="max-h-[80dvh] overflow-y-auto">
                <SheetHeader>
                    <SheetTitle>كل الأقسام</SheetTitle>
                    <SheetDescription className="sr-only">
                        قائمة بجميع أقسام النظام مجمّعة
                    </SheetDescription>
                </SheetHeader>
                <nav
                    aria-label="كل الأقسام"
                    className="grid gap-4 px-4 pb-[calc(1rem+env(safe-area-inset-bottom))]"
                >
                    {groupVisibleNav(items).map((group) => (
                        <section key={group.id} className="grid gap-1">
                            {group.label && (
                                <h3 className="px-2 text-xs font-bold text-muted-foreground">
                                    {group.label}
                                </h3>
                            )}
                            {group.items.map((item) => {
                                const active = item.title === activeTitle;

                                return (
                                    <Link
                                        key={item.title}
                                        href={item.href}
                                        prefetch
                                        onClick={() => onOpenChange(false)}
                                        aria-current={active ? 'page' : undefined}
                                        className={cn(
                                            'flex min-h-11 items-center gap-3 rounded-md px-2 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-hidden',
                                            active
                                                ? 'bg-accent font-medium text-accent-foreground'
                                                : 'hover:bg-accent/60',
                                        )}
                                    >
                                        <item.icon className="size-5" />
                                        {item.title}
                                    </Link>
                                );
                            })}
                        </section>
                    ))}
                </nav>
            </SheetContent>
        </Sheet>
    );
}

/** Bottom navigation for small screens; the sidebar takes over from md up. */
export function MobileTabBar() {
    const items = useVisibleNav();
    const { currentUrl } = useCurrentUrl();
    const [moreOpen, setMoreOpen] = useState(false);
    const { tabs, overflow } = splitTabs(items);
    const activeTitle = activeNavItem(currentUrl, items)?.title ?? null;
    const moreActive = overflow.some((item) => item.title === activeTitle);

    return (
        <>
            <nav
                aria-label="التنقل الرئيسي"
                className="fixed inset-x-0 bottom-0 z-40 flex border-t bg-background pb-[env(safe-area-inset-bottom)] md:hidden"
            >
                {tabs.map((item) => {
                    const active = item.title === activeTitle;

                    return (
                        <Link
                            key={item.title}
                            href={item.href}
                            prefetch
                            preserveState
                            className={cn(TAB_CLASS, active && 'text-primary')}
                            aria-current={active ? 'page' : undefined}
                        >
                            <TabIcon icon={item.icon} active={active} />
                            <span className="max-w-full truncate">
                                {item.shortTitle ?? item.title}
                            </span>
                        </Link>
                    );
                })}
                {overflow.length > 0 && (
                    <button
                        type="button"
                        className={cn(TAB_CLASS, moreActive && 'text-primary')}
                        aria-haspopup="dialog"
                        aria-expanded={moreOpen}
                        aria-current={moreActive ? 'page' : undefined}
                        onClick={() => setMoreOpen(true)}
                    >
                        <TabIcon icon={Ellipsis} active={moreActive} />
                        <span>المزيد</span>
                    </button>
                )}
            </nav>
            {overflow.length > 0 && (
                <MoreSheet
                    items={items}
                    activeTitle={activeTitle}
                    open={moreOpen}
                    onOpenChange={setMoreOpen}
                />
            )}
        </>
    );
}
