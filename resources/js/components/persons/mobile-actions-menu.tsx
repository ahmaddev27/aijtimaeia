import { ActionIcon } from '@/components/action-icon';
import type { LazyMenuBase } from '@/components/lazy-menu';
import { ColumnMenuItems } from '@/components/persons/column-picker-menu';
import type { Exporter } from '@/components/persons/export-button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { ColumnOption } from '@/lib/persons';

type Props = LazyMenuBase & {
    options: ColumnOption[];
    visible: string[];
    onColumns: (columns: string[]) => void;
    /** Null when the user may not export. */
    exporter: Exporter | null;
    exportDisabled: boolean;
};

/** The phone's «⋯» menu, loaded on first use (see lazy-menu.tsx). */
export default function PersonsMobileActionsMenu({
    trigger,
    defaultOpen,
    options,
    visible,
    onColumns,
    exporter,
    exportDisabled,
}: Props) {
    return (
        <DropdownMenu defaultOpen={defaultOpen}>
            <DropdownMenuTrigger asChild>{trigger}</DropdownMenuTrigger>
            <DropdownMenuContent
                align="end"
                className="max-h-96 overflow-y-auto"
            >
                {exporter && (
                    <>
                        <DropdownMenuItem
                            className="min-h-11"
                            disabled={exportDisabled || exporter.busy}
                            onSelect={() => void exporter.download()}
                        >
                            <ActionIcon name="exportExcel" />
                            تصدير Excel
                        </DropdownMenuItem>
                        <DropdownMenuSeparator />
                    </>
                )}
                <ColumnMenuItems
                    options={options}
                    visible={visible}
                    onChange={onColumns}
                />
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
