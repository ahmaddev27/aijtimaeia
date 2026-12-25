import { Breadcrumbs } from '@/components/breadcrumbs';
import { MobileUserMenu } from '@/components/mobile-user-menu';
import { PwaWidget } from '@/components/pwa-widget';
import { ThemeToggle } from '@/components/theme-toggle';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    return (
        <header className="flex h-12 shrink-0 items-center gap-2 border-b border-sidebar-border/50 px-4 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12">
            <div className="flex min-w-0 flex-1 items-center gap-2">
                <SidebarTrigger className="-ms-1 hidden md:inline-flex" />
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
            <PwaWidget />
            <ThemeToggle />
            <div className="md:hidden">
                <MobileUserMenu />
            </div>
        </header>
    );
}
