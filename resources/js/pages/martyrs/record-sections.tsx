import { DateTimeText } from '@/components/date-time-text';
import { FormSection } from '@/components/form-field';
import { FamilyList } from './family-list';
import type { MartyrDetail, UpdateHistory } from './types';

export function RecordSections({ martyr }: { martyr: MartyrDetail }) {
    return (
        <>
            {martyr.sections.map((section) => (
                <FormSection key={section.title} title={section.title}>
                    <dl className="grid gap-3 sm:grid-cols-2">
                        {section.rows.map((row) => (
                            <div key={row.label} className="grid gap-1">
                                <dt className="text-sm text-muted-foreground">
                                    {row.label}
                                </dt>
                                <dd className="font-medium break-words">
                                    {row.value ?? (
                                        <span className="text-muted-foreground">
                                            ناقص
                                        </span>
                                    )}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </FormSection>
            ))}
            <FormSection title="الزوج/ة والأبناء">
                <FamilyList family={martyr} />
            </FormSection>
        </>
    );
}

export function UpdateRecord({ history }: { history: UpdateHistory[] }) {
    if (history.length === 0) {
        return null;
    }

    return (
        <FormSection title="تحديث الأسرة">
            <ul className="grid gap-2">
                {history.map((item) => (
                    <li key={item.id} className="rounded-md border p-3">
                        <p className="font-medium">{item.status.label}</p>
                        <p className="text-sm text-muted-foreground">
                            أُرسل <DateTimeText value={item.submitted_at} />
                            {item.reviewed_at && (
                                <>
                                    {' · روجع '}
                                    <DateTimeText value={item.reviewed_at} />
                                </>
                            )}
                            {item.reviewer && ` · ${item.reviewer}`}
                        </p>
                        {item.note && (
                            <p className="text-sm break-words">{item.note}</p>
                        )}
                    </li>
                ))}
            </ul>
        </FormSection>
    );
}
