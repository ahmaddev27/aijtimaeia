import { Link } from '@inertiajs/react';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import type { VisibleNavItem } from '@/lib/navigation';
import { groupVisibleNav } from '@/lib/navigation-groups';
import { cn } from '@/lib/utils';

/** The «المزيد» sheet of the bottom bar, loaded on first use (see mobile-tab-bar.tsx). */
export default function MoreSheet({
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
