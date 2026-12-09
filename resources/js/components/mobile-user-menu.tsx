import { usePage } from '@inertiajs/react';
import { createLazyMenu } from '@/components/lazy-menu';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { useInitials } from '@/hooks/use-initials';

const LazyAccountMenu = createLazyMenu(
    () => import('@/components/mobile-user-menu-content'),
);

/** Account menu for small screens, where the sidebar footer is not available. */
export function MobileUserMenu() {
    const { auth } = usePage().props;
    const getInitials = useInitials();

    return (
        <LazyAccountMenu
            user={auth.user}
            trigger={
                <Button
                    // button-icon-allow: the user's avatar is the icon of this account button
                    variant="ghost"
                    className="size-11 rounded-full p-1"
                    aria-label="قائمة الحساب"
                >
                    <Avatar className="size-8 overflow-hidden rounded-full">
                        <AvatarImage src={auth.user.avatar} alt="" />
                        <AvatarFallback className="rounded-lg bg-muted text-foreground">
                            {getInitials(auth.user.name)}
                        </AvatarFallback>
                    </Avatar>
                </Button>
            }
        />
    );
}
