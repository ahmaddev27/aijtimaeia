import type { KeyboardEvent } from 'react';
import { FormField } from '@/components/form-field';
import { LtrText } from '@/components/ltr-text';
import { Input } from '@/components/ui/input';
import { FIELD_LIMITS } from '@/lib/field-limits';
import type { LetterLine } from './types';

type RoleChange = (lineId: number, role: string) => void;

/** Enter goes to the next name's role: in one form it would save, print and log once per name. */
function focusNextRole(event: KeyboardEvent<HTMLInputElement>): void {
    if (event.key !== 'Enter' || event.nativeEvent.isComposing) {
        return;
    }

    event.preventDefault();
    const inputs = Array.from(
        event.currentTarget.closest('ul')?.querySelectorAll('input') ?? [],
    );
    inputs[inputs.indexOf(event.currentTarget) + 1]?.focus();
}

function RoleRow({
    line,
    value,
    error,
    onChange,
}: {
    line: LetterLine;
    value: string;
    error?: string;
    onChange: RoleChange;
}) {
    const id = `letter-role-${line.id}`;

    return (
        <li className="grid gap-2 p-3 md:grid-cols-[minmax(0,3fr)_minmax(6rem,2fr)_minmax(0,2fr)_minmax(0,2fr)_minmax(0,4fr)] md:items-start">
            <span className="font-bold break-words">{line.name}</span>
            <div className="flex flex-wrap justify-between gap-x-3 gap-y-1 text-sm text-muted-foreground md:contents">
                <div>
                    <div>
                        <LtrText>
                            {line.national_id || 'الهوية غير مسجّلة'}
                        </LtrText>
                    </div>
                    <div>
                        <LtrText>{line.phone || 'الجوال غير مسجّل'}</LtrText>
                    </div>
                </div>
                <span>{line.governorate ?? '—'}</span>
                <span>{line.amount_text}</span>
            </div>
            <FormField label="الصفة" htmlFor={id} error={error}>
                <Input
                    id={id}
                    aria-label={`صفة ${line.name}`}
                    className="min-h-11"
                    maxLength={FIELD_LIMITS.taskTitle}
                    value={value}
                    onChange={(event) => onChange(line.id, event.target.value)}
                    onKeyDown={focusNextRole}
                />
            </FormField>
        </li>
    );
}

/** One list for every screen size, so each name has exactly one field and a refusal can focus it. */
export function RoleList({
    lines,
    roles,
    errors,
    onChange,
}: {
    lines: LetterLine[];
    roles: Record<string, string>;
    errors: Record<string, string>;
    onChange: RoleChange;
}) {
    return (
        <ul aria-label="صفات الأسماء" className="divide-y rounded-lg border">
            {lines.map((line) => (
                <RoleRow
                    key={line.id}
                    line={line}
                    value={roles[line.id] ?? line.role}
                    error={errors[`roles.${line.id}`]}
                    onChange={onChange}
                />
            ))}
        </ul>
    );
}
