import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { actionIcons } from '@/lib/action-icons';
import type { ColumnOption } from '@/lib/persons';

type Props = {
    options: ColumnOption[];
    visible: string[];
    onChange: (columns: string[]) => void;
};

/** The label and one checkbox per column: shared by the columns button and the phone's menu. */
export function ColumnMenuItems({ options, visible, onChange }: Props) {
    const toggle = (key: string, checked: boolean) =>
        onChange(
            options
                .map((option) => option.key)
                .filter((k) => (k === key ? checked : visible.includes(k))),
        );

    return (
        <>
            <DropdownMenuLabel>الأعمدة الظاهرة</DropdownMenuLabel>
            <DropdownMenuSeparator />
            {options.map((option) => (
                <DropdownMenuCheckboxItem
                    key={option.key}
                    className="min-h-10"
                    checked={visible.includes(option.key)}
                    disabled={option.required}
                    onSelect={(event) => event.preventDefault()}
                    onCheckedChange={(checked) =>
                        toggle(option.key, checked === true)
                    }
                >
                    {option.label}
                </DropdownMenuCheckboxItem>
            ))}
        </>
    );
}

/** Show or hide columns; the choice is saved on the user, so it follows them to another device. */
export function ColumnPicker(props: Props) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="outline"
                    className="min-h-11"
                    icon={actionIcons.columns}
                >
                    الأعمدة
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="end"
                className="max-h-80 overflow-y-auto"
            >
                <ColumnMenuItems {...props} />
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
