import { useEffect, useId, useState } from 'react';
import { AppAlert } from '@/components/app-alert';
import { FormField, FormGrid } from '@/components/form-field';
import { OptionSelect } from '@/components/option-select';
import { Button } from '@/components/ui/button';
import { actionIcons } from '@/lib/action-icons';
import { COLUMN_ROLES, NO_COLUMN } from '@/lib/sheet-check';
import type {
    SheetCheckResponse,
    SheetColumn,
    SheetColumns,
} from '@/lib/sheet-check';

const ROLE_LABELS: Record<string, string> = {
    name: 'عمود الاسم',
    id: 'عمود الهوية',
    governorate: 'عمود المحافظة',
    amount: 'عمود المبلغ',
    currency: 'عمود العملة',
    date: 'عمود التاريخ',
};

type Draft = Record<string, string>;

/** The part of an answer this panel reads, whatever roles the screen asks for. */
export type ColumnsReading = Pick<
    SheetCheckResponse,
    'sheets' | 'sheet' | 'other_sheets' | 'needs_columns'
> & {
    columns: Omit<SheetColumns, 'chosen'> & {
        chosen: Partial<Record<string, number | null>>;
    };
};

type Props<R extends string> = {
    response: ColumnsReading;
    busy: boolean;
    onApply: (sheet: number, columns: Partial<Record<R, number>>) => void;
    /** Another screen reads other columns; the sheet check's own are the default. */
    roles?: readonly R[];
    labels?: Record<string, string>;
    title?: string;
    /** For a screen that stores what it reads: every column it found is named, not only the name and the ID. */
    namesEveryColumn?: boolean;
    /** Told whether what is picked here differs from what was read and is not applied yet. */
    onDraft?: (dirty: boolean) => void;
};

function columnLabel(column: SheetColumn): string {
    const [sample] = column.samples;
    const title = `${column.letter}: ${column.header ?? 'بلا عنوان'}`;

    return sample ? `${title} (${sample})` : title;
}

function draftOf(response: ColumnsReading, roles: readonly string[]): Draft {
    return Object.fromEntries(
        roles.map((role) => [
            role,
            String(response.columns.chosen[role] ?? NO_COLUMN),
        ]),
    );
}

/** Only the columns the user moved are sent; the rest stay the server's to find. */
function changedColumns<R extends string>(
    roles: readonly R[],
    before: Draft,
    after: Draft,
): Partial<Record<R, number>> {
    return Object.fromEntries(
        roles
            .filter((role) => before[role] !== after[role])
            .map((role) => [role, Number(after[role])]),
    ) as Partial<Record<R, number>>;
}

function readAs(response: ColumnsReading, role: string): string {
    const { list, chosen } = response.columns;
    const column = list.find((item) => item.index === chosen[role]);

    return column
        ? `${column.letter}${column.header ? ` (${column.header})` : ''}`
        : 'بدون';
}

/** Which worksheet and columns were taken, said in words. */
function ReadingLines({
    response,
    labels,
    more,
}: {
    response: ColumnsReading;
    labels: Record<string, string>;
    more: readonly string[];
}) {
    const sheet = response.sheets.find((item) => item.index === response.sheet);
    const others = response.other_sheets.map((name) => `«${name}»`).join('، ');

    return (
        <div className="space-y-1 text-sm">
            <p>
                الورقة «{sheet?.name}»، {labels.name}:{' '}
                {readAs(response, 'name')}، {labels.id}:{' '}
                {readAs(response, 'id')}.
            </p>
            {more.length > 0 && (
                <p>
                    {more
                        .map(
                            (role) =>
                                `${labels[role]}: ${readAs(response, role)}`,
                        )
                        .join('، ')}
                    .
                </p>
            )}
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

type FormProps<R extends string> = Omit<
    Props<R>,
    'title' | 'namesEveryColumn'
> & {
    roles: readonly R[];
    labels: Record<string, string>;
};

function ColumnsForm<R extends string>({
    response,
    busy,
    onApply,
    roles,
    labels,
    onDraft,
}: FormProps<R>) {
    const [read] = useState(() => draftOf(response, roles));
    const [draft, setDraft] = useState(read);
    const [sheet, setSheet] = useState(String(response.sheet));
    const otherSheet = sheet !== String(response.sheet);
    const dirty =
        otherSheet || roles.some((role) => draft[role] !== read[role]);
    const options = [
        { value: String(NO_COLUMN), label: 'بدون' },
        ...response.columns.list.map((column) => ({
            value: String(column.index),
            label: columnLabel(column),
        })),
    ];

    useEffect(() => {
        onDraft?.(dirty);

        // A panel that goes away takes its draft with it.
        return () => onDraft?.(false);
    }, [dirty, onDraft]);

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
                {roles.map((role) => (
                    <FormField
                        key={role}
                        label={labels[role]}
                        htmlFor={`sheet-column-${role}`}
                    >
                        <OptionSelect
                            id={`sheet-column-${role}`}
                            label={labels[role]}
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
                    onApply(Number(sheet), changedColumns(roles, read, draft))
                }
            >
                افحص حسب اختياري
            </Button>
        </div>
    );
}

export function ColumnsPanel<R extends string>({
    roles = COLUMN_ROLES as readonly string[] as readonly R[],
    labels = ROLE_LABELS,
    title = 'كيف قرأنا الملف',
    namesEveryColumn = false,
    ...props
}: Props<R>) {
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
                    {title}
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
            <ReadingLines
                response={response}
                labels={labels}
                more={
                    namesEveryColumn
                        ? roles.filter(
                              (role) =>
                                  role !== 'name' &&
                                  role !== 'id' &&
                                  (response.columns.chosen[role] ?? null) !==
                                      null,
                          )
                        : []
                }
            />
            <div id={formId}>
                {open && (
                    <ColumnsForm {...props} roles={roles} labels={labels} />
                )}
            </div>
        </section>
    );
}
