import { Link } from '@inertiajs/react';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarSeparator,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import type { VisibleNavGroup } from '@/lib/navigation-groups';
import { isActiveNavItem } from '@/lib/navigation-groups';

export function NavMain({ groups = [] }: { groups: VisibleNavGroup[] }) {
    const { currentUrl } = useCurrentUrl();

    return (
        <nav aria-label="القائمة الرئيسية">
            {groups.map((group, index) => (
                <div key={group.id}>
                    {index > 0 && <SidebarSeparator className="mx-0 my-1" />}
                    <SidebarGroup className="px-2 py-1">
                        {group.label && (
                            <SidebarGroupLabel>{group.label}</SidebarGroupLabel>
                        )}
                        <SidebarMenu>
                            {group.items.map((item) => {
                                const active = isActiveNavItem(
                                    currentUrl,
                                    item.href,
                                );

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
                                                aria-current={
                                                    active ? 'page' : undefined
                                                }
                                            >
                                                <item.icon />
                                                <span>{item.title}</span>
                                            </Link>
                                        </SidebarMenuButton>
                                    </SidebarMenuItem>
                                );
                            })}
                        </SidebarMenu>
                    </SidebarGroup>
                </div>
            ))}
        </nav>
    );
}
