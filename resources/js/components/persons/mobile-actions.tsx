import { Ellipsis } from 'lucide-react';
import { ActionIcon } from '@/components/action-icon';
import { ColumnMenuItems } from '@/components/persons/column-picker';
import type { Exporter } from '@/components/persons/export-button';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { ColumnOption } from '@/lib/persons';

type Props = {
    options: ColumnOption[];
    visible: string[];
    onColumns: (columns: string[]) => void;
    /** Null when the user may not export. */
    exporter: Exporter | null;
    exportDisabled: boolean;
};

/** On a phone, the columns and the export sit behind one «⋯» button so the header stays one row. */
export function PersonsMobileActions({
    options,
    visible,
    onColumns,
    exporter,
    exportDisabled,
}: Props) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="outline"
                    size="icon"
                    className="size-11"
                    icon={Ellipsis}
                    aria-label="المزيد"
                />
            </DropdownMenuTrigger>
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
