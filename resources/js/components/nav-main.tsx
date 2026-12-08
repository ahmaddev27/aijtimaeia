import { Link, usePage } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarSeparator,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useOpenNavGroups } from '@/hooks/use-open-nav-groups';
import type { VisibleNavGroup } from '@/lib/navigation-groups';
import { activeGroupId, activeNavItem } from '@/lib/navigation-groups';
import { cn } from '@/lib/utils';

type ItemsProps = {
    group: VisibleNavGroup;
    activeTitle: string | null;
};

function GroupItems({ group, activeTitle }: ItemsProps) {
    const { incomingLetters } = usePage().props;
    const counters = { incomingLetters };

    return (
        <SidebarMenu>
            {group.items.map((item) => {
                const active = item.title === activeTitle;
                const count = item.badge ? counters[item.badge] : null;

                return (
                    <SidebarMenuItem key={item.title}>
                        <SidebarMenuButton
                            asChild
                            isActive={active}
                            tooltip={{ children: item.title }}
                        >
                            <Link
                                href={item.href}
                                prefetch
                                aria-current={active ? 'page' : undefined}
                            >
                                <item.icon />
                                <span>{item.groupTitle ?? item.title}</span>
                            </Link>
                        </SidebarMenuButton>
                        {typeof count === 'number' && count > 0 && (
                            <SidebarMenuBadge aria-label={`${count} غير مفتوح`}>
                                {String(count)}
                            </SidebarMenuBadge>
                        )}
                    </SidebarMenuItem>
                );
            })}
        </SidebarMenu>
    );
}

type CollapsibleGroupProps = ItemsProps & {
    open: boolean;
    holdsActivePage: boolean;
    onOpenChange: (open: boolean) => void;
};

/** The heading row is the toggle; the sidebar's icon mode keeps every item reachable. */
function CollapsibleGroup({
    group,
    activeTitle,
    open,
    holdsActivePage,
    onOpenChange,
}: CollapsibleGroupProps) {
    const { state, isMobile } = useSidebar();
    const iconMode = state === 'collapsed' && !isMobile;

    return (
        <Collapsible open={open || iconMode} onOpenChange={onOpenChange}>
            <SidebarGroupLabel asChild>
                <CollapsibleTrigger
                    className={cn(
                        'h-9 w-full cursor-pointer justify-between text-sm font-medium hover:bg-sidebar-accent hover:text-sidebar-accent-foreground',
                        holdsActivePage && !open && 'text-sidebar-primary',
                    )}
                >
                    {group.label}
                    <ChevronDown className="transition-transform duration-150 motion-reduce:transition-none [[data-state=open]>&]:rotate-180" />
                </CollapsibleTrigger>
            </SidebarGroupLabel>
            <CollapsibleContent>
                <GroupItems group={group} activeTitle={activeTitle} />
            </CollapsibleContent>
        </Collapsible>
    );
}

export function NavMain({ groups = [] }: { groups: VisibleNavGroup[] }) {
    const { currentUrl } = useCurrentUrl();
    const active = activeNavItem(
        currentUrl,
        groups.flatMap((group) => group.items),
    );
    const currentGroupId = activeGroupId(currentUrl, groups);
    const { isOpen, setOpen, navRef } = useOpenNavGroups(
        groups,
        currentGroupId,
    );

    return (
        <nav ref={navRef} aria-label="القائمة الرئيسية">
            {groups.map((group, index) => (
                <div key={group.id}>
                    {index > 0 && <SidebarSeparator className="mx-0 my-1" />}
                    <SidebarGroup className="px-2 py-1">
                        {group.collapsible && group.label ? (
                            <CollapsibleGroup
                                group={group}
                                activeTitle={active?.title ?? null}
                                open={isOpen(group.id)}
                                holdsActivePage={group.id === currentGroupId}
                                onOpenChange={(next) => setOpen(group.id, next)}
                            />
                        ) : (
                            <>
                                {group.label && (
                                    <SidebarGroupLabel>
                                        {group.label}
                                    </SidebarGroupLabel>
                                )}
                                <GroupItems
                                    group={group}
                                    activeTitle={active?.title ?? null}
                                />
                            </>
                        )}
                    </SidebarGroup>
                </div>
            ))}
        </nav>
    );
}
