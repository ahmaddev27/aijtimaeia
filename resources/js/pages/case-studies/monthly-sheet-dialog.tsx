import { useState } from 'react';
import { DownloadButton } from '@/components/download-button';
import { FormField } from '@/components/form-field';
import { OptionSelect } from '@/components/option-select';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { actionIcons } from '@/lib/action-icons';
import { todayIso } from '@/lib/date-input';
import { toOptions } from '@/lib/select-value';
import { download } from '@/routes/exports';
import {
    clampMonth,
    monthOf,
    monthOptions,
    sheetQuery,
    yearOptions,
} from './monthly-sheet-query';

type IdOption = { id: number; name: string };
type Option = { value: string; label: string };

export type SheetOptions = {
    statuses: Option[];
    governorates: IdOption[];
    committees: IdOption[];
    /** The label of the date that decides the month, by status value; «» is every other status. */
    sheet_bases: Record<string, string>;
};

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    options: SheetOptions;
    /** The page's filters: status, governorate and sender start from them. */
    filters: Record<string, string | number>;
};

const TYPE = 'case_study_contact_sheet';

/** On a phone the dialog is a sheet at the bottom edge, like FormDialog. */
const SHEET_CLASS =
    'sm:max-w-lg max-sm:top-auto max-sm:bottom-0 max-sm:max-w-full max-sm:translate-y-0 max-sm:rounded-b-none';

function Fields({ options, filters }: Omit<Props, 'open' | 'onOpenChange'>) {
    const now = monthOf(todayIso());
    const [year, setYear] = useState(now.year);
    const [month, setMonth] = useState(now.month);
    const [status, setStatus] = useState(String(filters.status ?? ''));
    const [governorate, setGovernorate] = useState(
        String(filters.governorate_id ?? ''),
    );
    const [sender, setSender] = useState(String(filters.sender ?? ''));
    const basis = options.sheet_bases[status] ?? options.sheet_bases[''];
    const href = download.url(
        { type: TYPE },
        { query: sheetQuery({ year, month, status, governorate, sender }) },
    );

    return (
        <div className="grid gap-4">
            <div className="grid grid-cols-2 gap-4">
                <FormField label="الشهر" htmlFor="sheet-month">
                    <OptionSelect
                        id="sheet-month"
                        label="الشهر"
                        value={String(month)}
                        emptyLabel={null}
                        options={monthOptions(year, now)}
                        onValueChange={(value) => setMonth(Number(value))}
                    />
                </FormField>
                <FormField label="السنة" htmlFor="sheet-year">
                    <OptionSelect
                        id="sheet-year"
                        label="السنة"
                        value={String(year)}
                        emptyLabel={null}
                        options={yearOptions(now)}
                        onValueChange={(value) => {
                            setYear(Number(value));
                            setMonth(clampMonth(Number(value), month, now));
                        }}
                    />
                </FormField>
            </div>
            <FormField label="الحالة" htmlFor="sheet-status">
                <OptionSelect
                    id="sheet-status"
                    label="الحالة"
                    value={status}
                    emptyLabel="الكل"
                    options={options.statuses}
                    onValueChange={setStatus}
                />
            </FormField>
            <FormField label="المحافظة" htmlFor="sheet-governorate">
                <OptionSelect
                    id="sheet-governorate"
                    label="المحافظة"
                    value={governorate}
                    emptyLabel="الكل"
                    options={toOptions(options.governorates)}
                    onValueChange={setGovernorate}
                />
            </FormField>
            <FormField label="الجهة المرسلة" htmlFor="sheet-sender">
                <OptionSelect
                    id="sheet-sender"
                    label="الجهة المرسلة"
                    value={sender}
                    emptyLabel="الكل"
                    options={[
                        ...toOptions(options.committees),
                        { value: 'other', label: 'أخرى' },
                    ]}
                    onValueChange={setSender}
                />
            </FormField>
            <p
                className="text-sm text-muted-foreground"
                data-testid="sheet-note"
            >
                يُحسب الشهر حسب {basis}. يحتوي الملف على الاسم ورقم الهوية
                ورقم الجوال والمحافظة والقاطع والمنطقة والمهمة والمبلغ والعملة
                واليوم والتاريخ والجهة المرسلة فقط.
            </p>
            <DialogFooter className="gap-2">
                <DownloadButton
                    href={href}
                    icon={actionIcons.exportExcel}
                    className="min-h-11"
                >
                    تنزيل الكشف
                </DownloadButton>
            </DialogFooter>
        </div>
    );
}

/** The «كشف شهري» dialog: picks the month and the filters, then downloads the four-column Excel file. */
export function MonthlySheetDialog({
    open,
    onOpenChange,
    options,
    filters,
}: Props) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent data-sheet className={SHEET_CLASS}>
                <DialogHeader>
                    <DialogTitle>كشف شهري</DialogTitle>
                    <DialogDescription>
                        ملف Excel لدراسات شهر واحد، سطر لكل دراسة.
                    </DialogDescription>
                </DialogHeader>
                <Fields options={options} filters={filters} />
            </DialogContent>
        </Dialog>
    );
}
