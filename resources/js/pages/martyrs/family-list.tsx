import { LtrText } from '@/components/ltr-text';
import type { Child, Family, Spouse } from './types';

function SpouseLine({ spouse }: { spouse: Spouse }) {
    return (
        <li className="rounded-md border p-2">
            <p className="font-medium break-words">{spouse.full_name}</p>
            <p className="text-sm text-muted-foreground">
                <LtrText>{spouse.national_id ?? '—'}</LtrText>
                {spouse.is_alive && ` · على قيد الحياة: ${spouse.is_alive}`}
            </p>
        </li>
    );
}

function ChildLine({ child }: { child: Child }) {
    const details = [child.gender, child.health_status]
        .filter(Boolean)
        .join('، ');

    return (
        <li className="rounded-md border p-2">
            <p className="font-medium break-words">{child.full_name}</p>
            <p className="text-sm text-muted-foreground">
                {details}
                {child.birth_date && (
                    <>
                        {' · '}
                        <LtrText>{child.birth_date}</LtrText>
                    </>
                )}
            </p>
        </li>
    );
}

/** The spouses and children of a record or of an update. */
export function FamilyList({ family }: { family: Family }) {
    const { spouses, children } = family;

    if (spouses.length + children.length === 0) {
        return <p className="text-sm text-muted-foreground">لا يوجد.</p>;
    }

    return (
        <ul className="grid gap-2">
            {spouses.map((spouse, index) => (
                <SpouseLine key={`spouse-${index}`} spouse={spouse} />
            ))}
            {children.map((child, index) => (
                <ChildLine key={`child-${index}`} child={child} />
            ))}
        </ul>
    );
}
