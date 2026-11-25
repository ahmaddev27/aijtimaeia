import { Link } from '@inertiajs/react';
import { Card, CardContent } from '@/components/ui/card';

export type Shortcut = { key: string; label: string; href: string };

export function Shortcuts({ shortcuts }: { shortcuts: Shortcut[] }) {
    if (shortcuts.length === 0) {
        return null;
    }

    return (
        <section aria-label="اختصارات" className="flex flex-col gap-3">
            <h2 className="text-lg font-semibold">اختصارات</h2>
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                {shortcuts.map((shortcut) => (
                    <Link
                        key={shortcut.key}
                        href={shortcut.href}
                        className="block rounded-xl focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <Card className="min-h-14 justify-center py-4 transition-colors hover:bg-accent">
                            <CardContent className="font-medium">
                                {shortcut.label}
                            </CardContent>
                        </Card>
                    </Link>
                ))}
            </div>
        </section>
    );
}
