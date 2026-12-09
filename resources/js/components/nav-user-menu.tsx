import type { LazyMenuBase } from '@/components/lazy-menu';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { UserMenuContent } from '@/components/user-menu-content';
import type { User } from '@/types';

type Props = LazyMenuBase & {
    user: User;
    side: 'bottom' | 'left';
};

/** The sidebar's account menu, loaded on first use (see lazy-menu.tsx). */
export default function NavUserMenu({
    trigger,
    defaultOpen,
    user,
    side,
}: Props) {
    return (
        <DropdownMenu defaultOpen={defaultOpen}>
            <DropdownMenuTrigger asChild>{trigger}</DropdownMenuTrigger>
            <DropdownMenuContent
                className="w-(--radix-dropdown-menu-trigger-width) min-w-56 rounded-lg"
                align="end"
                side={side}
            >
                <UserMenuContent user={user} />
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
