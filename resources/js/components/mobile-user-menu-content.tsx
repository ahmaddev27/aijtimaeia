import type { LazyMenuBase } from '@/components/lazy-menu';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { UserMenuContent } from '@/components/user-menu-content';
import type { User } from '@/types';

type Props = LazyMenuBase & { user: User };

/** The phone's account menu, loaded on first use (see lazy-menu.tsx). */
export default function MobileUserMenuContent({
    trigger,
    defaultOpen,
    user,
}: Props) {
    return (
        <DropdownMenu defaultOpen={defaultOpen}>
            <DropdownMenuTrigger asChild>{trigger}</DropdownMenuTrigger>
            <DropdownMenuContent className="w-56" align="end">
                <UserMenuContent user={user} />
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
