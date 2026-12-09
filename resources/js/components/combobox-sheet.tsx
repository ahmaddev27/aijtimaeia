import type { KeyboardEvent } from 'react';
import { OptionList } from '@/components/combobox-list';
import type { Listbox } from '@/components/combobox-list';
import { Input } from '@/components/ui/input';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import type { ComboboxOption } from '@/lib/combobox';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    label: string;
    box: Listbox;
    value: string;
    onChoose: (item: ComboboxOption | undefined) => void;
    onKeyDown: (event: KeyboardEvent<HTMLInputElement>) => void;
};

/** The phone's list as a sheet at the top, loaded when first opened (see combobox.tsx). */
export default function ComboboxSheet({
    open,
    onOpenChange,
    label,
    box,
    value,
    onChoose,
    onKeyDown,
}: Props) {
    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent side="top" className="max-h-[80dvh]">
                <SheetHeader>
                    <SheetTitle>{label}</SheetTitle>
                    <SheetDescription className="sr-only">
                        اكتب للبحث ثم اختر من القائمة.
                    </SheetDescription>
                </SheetHeader>
                <div className="flex min-h-0 flex-col gap-2 px-4 pb-4">
                    <Input
                        type="search"
                        aria-label="بحث في الخيارات"
                        aria-controls={box.listId}
                        aria-activedescendant={box.activeId}
                        autoComplete="off"
                        placeholder="ابحث"
                        value={box.query}
                        onChange={(event) => box.search(event.target.value)}
                        onKeyDown={onKeyDown}
                    />
                    <OptionList
                        box={box}
                        value={value}
                        onChoose={onChoose}
                        className="max-h-[50dvh]"
                    />
                </div>
            </SheetContent>
        </Sheet>
    );
}
