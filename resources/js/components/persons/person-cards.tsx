import { MobileList } from '@/components/mobile-list';
import { columnCell } from '@/components/persons/cell-value';
import { OtherNamesLine } from '@/components/persons/other-names-line';
import { PersonNameLink } from '@/components/persons/person-name-link';
import type { PersonRow } from '@/lib/persons';

const FIELDS: [key: string, label: string][] = [
    ['national_id', 'الهوية'],
    ['phone_primary', 'الجوال'],
    ['governorate', 'المحافظة'],
    ['org_task', 'المهمة'],
];

/** Mobile layout, under 768px: name, ID, phone, governorate and task; a field the user hid is not sent, so it is not shown. */
export function PersonCards({
    rows,
    columns,
}: {
    rows: PersonRow[];
    columns: string[];
}) {
    const fields = FIELDS.filter(([key]) => columns.includes(key));

    return (
        <MobileList
            items={rows}
            renderItem={(row) => (
                <li
                    key={row.id}
                    className="space-y-2 rounded-lg border p-4 text-sm"
                >
                    <div>
                        <p className="text-base font-bold break-words">
                            <PersonNameLink id={row.id} name={row.full_name} />
                        </p>
                        <OtherNamesLine names={row.other_names} />
                    </div>
                    <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
                        {fields.map(([key, label]) => (
                            <div key={key} className="contents">
                                <dt className="text-muted-foreground">
                                    {label}
                                </dt>
                                <dd className="min-w-0 break-words">
                                    {columnCell(key, row[key])}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </li>
            )}
        />
    );
}
