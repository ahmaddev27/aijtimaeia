import { useId } from 'react';
import { LtrText } from '@/components/ltr-text';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { LIST_ROLES, roleNames } from '@/lib/saved-lists';
import type { Preview } from '@/lib/saved-lists';
import { FileNumber } from './file-value';

type Props = {
    columns: Preview['columns'];
    dateLabel: string;
    checked: boolean;
    onCheckedChange: (checked: boolean) => void;
};

/** The ID is always named: a sheet without it is matched by names alone. */
function TakenColumns({
    columns,
    dateLabel,
}: Pick<Props, 'columns' | 'dateLabel'>) {
    const names = roleNames(dateLabel);
    const lines = LIST_ROLES.map((role) => ({
        role,
        column: columns.list.find(
            (item) => item.index === columns.chosen[role],
        ),
    })).filter(({ role, column }) => column !== undefined || role === 'id');

    return (
        <ul className="space-y-1">
            {lines.map(({ role, column }) => (
                <li key={role} className="break-words">
                    {names[role]}:{' '}
                    {column ? (
                        <>
                            العمود <LtrText>{column.letter}</LtrText>
                            {column.header && ` (${column.header})`}
                            {column.samples[0] && (
                                <>
                                    ، مثال:{' '}
                                    <FileNumber value={column.samples[0]} />
                                </>
                            )}
                        </>
                    ) : (
                        'بدون'
                    )}
                </li>
            ))}
        </ul>
    );
}

/** The server only guesses the columns, and a wrong one would write wrong data into the registry. */
export function ColumnsCheck({
    columns,
    dateLabel,
    checked,
    onCheckedChange,
}: Props) {
    const headingId = useId();
    const checkId = useId();

    return (
        <section aria-labelledby={headingId} className="min-w-0 space-y-2">
            <h3 id={headingId} className="text-sm font-bold">
                الأعمدة التي ستُؤخذ من الملف
            </h3>
            {/* Scrolls on its own so that the tick and the buttons stay on a phone screen. */}
            <div
                role="group"
                aria-labelledby={headingId}
                tabIndex={0}
                className="max-h-[30dvh] space-y-2 overflow-y-auto text-sm break-words"
            >
                <TakenColumns columns={columns} dateLabel={dateLabel} />
                <p className="text-muted-foreground">
                    رقم الهوية والجوال والتاريخ تُحفظ على أنها لصاحب الاسم نفسه.
                    إن كان عمود منها لغيره فأغلق هذه النافذة وغيّره من «تعديل».
                </p>
            </div>
            <div className="flex items-center gap-2">
                <Checkbox
                    id={checkId}
                    checked={checked}
                    onCheckedChange={(value) => onCheckedChange(value === true)}
                />
                <Label
                    htmlFor={checkId}
                    className="flex min-h-11 flex-1 items-center"
                >
                    الأعمدة صحيحة
                </Label>
            </div>
        </section>
    );
}
