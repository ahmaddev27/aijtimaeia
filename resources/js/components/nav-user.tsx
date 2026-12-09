import { usePage } from '@inertiajs/react';
import { ChevronsUpDown } from 'lucide-react';
import { createLazyMenu } from '@/components/lazy-menu';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { UserInfo } from '@/components/user-info';
import { useIsMobile } from '@/hooks/use-mobile';

const LazyUserMenu = createLazyMenu(() => import('@/components/nav-user-menu'));

export function NavUser() {
    const { auth } = usePage().props;
    const { state } = useSidebar();
    const isMobile = useIsMobile();

    return (
        <SidebarMenu>
            <SidebarMenuItem>
                <LazyUserMenu
                    user={auth.user}
                    side={!isMobile && state === 'collapsed' ? 'left' : 'bottom'}
                    trigger={
                        <SidebarMenuButton
                            size="lg"
                            className="group text-sidebar-accent-foreground data-[state=open]:bg-sidebar-accent"
                            data-test="sidebar-menu-button"
                        >
                            <UserInfo user={auth.user} />
                            <ChevronsUpDown className="ms-auto size-4" />
                        </SidebarMenuButton>
                    }
                />
            </SidebarMenuItem>
        </SidebarMenu>
    );
}
