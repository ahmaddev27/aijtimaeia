import { useId, useState } from 'react';
import { AppAlert } from '@/components/app-alert';
import { FormField, FormGrid } from '@/components/form-field';
import { OptionSelect } from '@/components/option-select';
import { Button } from '@/components/ui/button';
import { actionIcons } from '@/lib/action-icons';
import { COLUMN_ROLES, NO_COLUMN } from '@/lib/sheet-check';
import type {
    ColumnRole,
    SheetCheckResponse,
    SheetColumn,
} from '@/lib/sheet-check';

const ROLE_LABELS: Record<ColumnRole, string> = {
    name: 'عمود الاسم',
    id: 'عمود الهوية',
    governorate: 'عمود المحافظة',
    amount: 'عمود المبلغ',
    currency: 'عمود العملة',
    date: 'عمود التاريخ',
};

type Draft = Record<ColumnRole, string>;

type Props = {
    response: SheetCheckResponse;
    busy: boolean;
    onApply: (
        sheet: number,
        columns: Partial<Record<ColumnRole, number>>,
    ) => void;
};

function columnLabel(column: SheetColumn): string {
    const [sample] = column.samples;
    const title = `${column.letter}: ${column.header ?? 'بلا عنوان'}`;

    return sample ? `${title} (${sample})` : title;
}

function draftOf(response: SheetCheckResponse): Draft {
    return Object.fromEntries(
        COLUMN_ROLES.map((role) => [
            role,
            String(response.columns.chosen[role] ?? NO_COLUMN),
        ]),
    ) as Draft;
}

/** Only the columns the user moved are sent; the rest stay the server's to find. */
function changedColumns(
    before: Draft,
    after: Draft,
): Partial<Record<ColumnRole, number>> {
    return Object.fromEntries(
        COLUMN_ROLES.filter((role) => before[role] !== after[role]).map(
            (role) => [role, Number(after[role])],
        ),
    );
}

function readAs(response: SheetCheckResponse, role: ColumnRole): string {
    const { list, chosen } = response.columns;
    const column = list.find((item) => item.index === chosen[role]);

    return column
        ? `${column.letter}${column.header ? ` (${column.header})` : ''}`
        : 'بدون';
}

/** Which worksheet and columns were taken, said in words. */
function ReadingLines({ response }: { response: SheetCheckResponse }) {
    const sheet = response.sheets.find((item) => item.index === response.sheet);
    const others = response.other_sheets.map((name) => `«${name}»`).join('، ');

    return (
        <div className="space-y-1 text-sm">
            <p>
                الورقة «{sheet?.name}»، {ROLE_LABELS.name}:{' '}
                {readAs(response, 'name')}، {ROLE_LABELS.id}:{' '}
                {readAs(response, 'id')}.
            </p>
            {others !== '' && (
                <p className="font-medium">
                    فحصنا الورقة «{sheet?.name}» فقط، ولم تُفحص الأوراق: {others}
                    .
                </p>
            )}
            {!response.needs_columns && response.columns.chosen.id === null && (
                <p className="text-muted-foreground">
                    لم نجد عمود هوية، فطابقنا بالأسماء.
                </p>
            )}
        </div>
    );
}

function ColumnsForm({ response, busy, onApply }: Props) {
    const [read] = useState(() => draftOf(response));
    const [draft, setDraft] = useState(read);
    const [sheet, setSheet] = useState(String(response.sheet));
    const otherSheet = sheet !== String(response.sheet);
    const options = [
        { value: String(NO_COLUMN), label: 'بدون' },
        ...response.columns.list.map((column) => ({
            value: String(column.index),
            label: columnLabel(column),
        })),
    ];

    return (
        <div className="space-y-4">
            <FormGrid>
                <FormField label="الورقة" htmlFor="sheet-worksheet">
                    <OptionSelect
                        id="sheet-worksheet"
                        label="الورقة"
                        className="w-full min-w-0"
                        value={sheet}
                        emptyLabel={null}
                        onValueChange={setSheet}
                        options={response.sheets.map((item) => ({
                            value: String(item.index),
                            label: item.visible
                                ? item.name
                                : `${item.name} (مخفية)`,
                        }))}
                    />
                </FormField>
                {COLUMN_ROLES.map((role) => (
                    <FormField
                        key={role}
                        label={ROLE_LABELS[role]}
                        htmlFor={`sheet-column-${role}`}
                    >
                        <OptionSelect
                            id={`sheet-column-${role}`}
                            label={ROLE_LABELS[role]}
                            className="w-full min-w-0"
                            value={draft[role]}
                            emptyLabel={null}
                            disabled={otherSheet}
                            options={options}
                            onValueChange={(value) =>
                                setDraft((before) => ({
                                    ...before,
                                    [role]: value,
                                }))
                            }
                        />
                    </FormField>
                ))}
            </FormGrid>
            {otherSheet && (
                <p className="text-sm text-muted-foreground">
                    سنحدد أعمدة الورقة الجديدة تلقائياً، ويمكنك تعديلها بعد
                    الفحص.
                </p>
            )}
            <Button
                type="button"
                variant="outline"
                className="min-h-11"
                icon={actionIcons.apply}
                loading={busy}
                onClick={() =>
                    onApply(Number(sheet), changedColumns(read, draft))
                }
            >
                افحص حسب اختياري
            </Button>
        </div>
    );
}

export function ColumnsPanel(props: Props) {
    const { response } = props;
    const [open, setOpen] = useState(response.needs_columns);
    const headingId = useId();
    const formId = useId();

    return (
        <section
            aria-labelledby={headingId}
            className="space-y-3 rounded-lg border bg-card p-4 text-card-foreground shadow md:p-6"
        >
            <header className="flex flex-wrap items-center justify-between gap-3">
                <h2 id={headingId} className="text-base font-bold">
                    كيف قرأنا الملف
                </h2>
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11"
                    icon={actionIcons.edit}
                    aria-expanded={open}
                    aria-controls={formId}
                    onClick={() => setOpen(!open)}
                >
                    تعديل
                </Button>
            </header>
            {response.needs_columns && (
                <AppAlert tone="warning">
                    لم نتعرف على عمود الاسم أو الهوية. اختره من القائمة أدناه.
                </AppAlert>
            )}
            <ReadingLines response={response} />
            <div id={formId}>{open && <ColumnsForm {...props} />}</div>
        </section>
    );
}
