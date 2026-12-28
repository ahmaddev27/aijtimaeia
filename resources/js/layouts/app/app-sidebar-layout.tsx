import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { MobileTabBar } from '@/components/mobile-tab-bar';
import { Toaster } from '@/components/toaster';
import { useFlashToast } from '@/hooks/use-toast';
import type { AppLayoutProps } from '@/types';

/** First stop for keyboard users: jumps over the whole menu to the page content. */
function SkipLink() {
    return (
        <a
            href="#main"
            className="sr-only focus:not-sr-only focus:fixed focus:start-2 focus:top-2 focus:z-50 focus:rounded-md focus:bg-background focus:px-4 focus:py-2 focus:text-sm focus:font-medium focus:text-foreground focus:shadow-md focus:ring-2 focus:ring-ring focus:outline-none"
        >
            تخطي إلى المحتوى
        </a>
    );
}

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    useFlashToast();

    return (
        <AppShell variant="sidebar">
            <SkipLink />
            <AppSidebar />
            {/* clip, not hidden: hidden makes this element the scroller, and nothing inside sticks to the screen. */}
            <AppContent
                variant="sidebar"
                id="main"
                tabIndex={-1}
                className="min-w-0 overflow-x-clip pb-[calc(3.5rem+env(safe-area-inset-bottom))] outline-none md:pb-0"
            >
                <AppSidebarHeader breadcrumbs={breadcrumbs} />
                {children}
            </AppContent>
            <MobileTabBar />
            <Toaster />
        </AppShell>
    );
}
