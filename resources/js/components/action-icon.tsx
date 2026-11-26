import type { LucideProps } from 'lucide-react';
import { actionIcons } from '@/lib/action-icons';
import type { ActionIcon as ActionIconName } from '@/lib/action-icons';

/**
 * An icon from the shared action map, for a button that cannot take the `icon` prop
 * (`asChild`, where the child is the element). The button styles already size it.
 */
export function ActionIcon({
    name,
    ...props
}: { name: ActionIconName } & LucideProps) {
    const Icon = actionIcons[name];

    return <Icon aria-hidden="true" {...props} />;
}
