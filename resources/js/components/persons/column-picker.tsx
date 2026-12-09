import { createLazyMenu } from '@/components/lazy-menu';
import { Button } from '@/components/ui/button';
import { actionIcons } from '@/lib/action-icons';
import type { ColumnOption } from '@/lib/persons';

type Props = {
    options: ColumnOption[];
    visible: string[];
    onChange: (columns: string[]) => void;
};

const LazyColumnMenu = createLazyMenu<Props>(
    () => import('@/components/persons/column-picker-menu'),
);

/** Show or hide columns; the choice is saved on the user, so it follows them to another device. */
export function ColumnPicker(props: Props) {
    return (
        <LazyColumnMenu
            {...props}
            trigger={
                <Button
                    variant="outline"
                    className="min-h-11"
                    icon={actionIcons.columns}
                >
                    الأعمدة
                </Button>
            }
        />
    );
}
