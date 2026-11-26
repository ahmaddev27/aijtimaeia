import { Link } from '@inertiajs/react';
import {
    ArrowLeftIcon,
    BarChart3Icon,
    ClipboardCheckIcon,
    ClockIcon,
    FilePlus2Icon,
    FolderCogIcon,
    HistoryIcon,
    SearchIcon,
    ShieldCheckIcon,
    UserCogIcon,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

export type Shortcut = { key: string; label: string; href: string };

const ICONS: Record<string, LucideIcon> = {
    'persons.view': SearchIcon,
    'case_studies.create': FilePlus2Icon,
    'disbursements.view': ClipboardCheckIcon,
    'disbursements.pending': ClockIcon,
    'reports.view': BarChart3Icon,
    'data_review.manage': ShieldCheckIcon,
    'lookups.manage': FolderCogIcon,
    'users.manage': UserCogIcon,
    'roles.manage': ShieldCheckIcon,
    'audit.view': HistoryIcon,
};

/** The four everyday entries; the rest are already in the sidebar and the tab bar. */
const MAIN_KEYS = [
    'case_studies.create',
    'persons.view',
    'disbursements.pending',
    'disbursements.view',
];

export function Shortcuts({ shortcuts: all }: { shortcuts: Shortcut[] }) {
    const shortcuts = all.filter((shortcut) => MAIN_KEYS.includes(shortcut.key));

    if (shortcuts.length === 0) {
        return null;
    }

    return (
        <Card
            aria-label="اختصارات"
            className="gap-4 py-5 lg:col-span-5"
            role="region"
        >
            <CardHeader>
                <CardTitle className="text-base">اختصارات</CardTitle>
            </CardHeader>
            <CardContent className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                {shortcuts.map((shortcut) => {
                    const Icon = ICONS[shortcut.key] ?? SearchIcon;

                    return (
                        <Link
                            key={shortcut.key}
                            href={shortcut.href}
                            className="group flex min-h-12 items-center gap-3 rounded-lg border px-3 transition-colors duration-150 hover:bg-accent active:scale-[0.98] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        >
                            <Icon
                                className="size-5 shrink-0 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <span className="flex-1 text-sm font-medium">
                                {shortcut.label}
                            </span>
                            <ArrowLeftIcon
                                className="size-4 text-muted-foreground opacity-0 transition-opacity group-hover:opacity-100"
                                aria-hidden="true"
                            />
                        </Link>
                    );
                })}
            </CardContent>
        </Card>
    );
}
