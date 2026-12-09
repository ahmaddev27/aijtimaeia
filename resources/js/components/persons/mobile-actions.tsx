import { Ellipsis } from 'lucide-react';
import { createLazyMenu } from '@/components/lazy-menu';
import type { Exporter } from '@/components/persons/export-button';
import { Button } from '@/components/ui/button';
import type { ColumnOption } from '@/lib/persons';

type Props = {
    options: ColumnOption[];
    visible: string[];
    onColumns: (columns: string[]) => void;
    /** Null when the user may not export. */
    exporter: Exporter | null;
    exportDisabled: boolean;
};

const LazyActionsMenu = createLazyMenu<Props>(
    () => import('@/components/persons/mobile-actions-menu'),
);

/** On a phone, the columns and the export sit behind one «⋯» button so the header stays one row. */
export function PersonsMobileActions(props: Props) {
    return (
        <LazyActionsMenu
            {...props}
            trigger={
                <Button
                    variant="outline"
                    size="icon"
                    className="size-11"
                    icon={Ellipsis}
                    aria-label="المزيد"
                />
            }
        />
    );
}
