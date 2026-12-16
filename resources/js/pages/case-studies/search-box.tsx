import { useId } from 'react';
import { FilterField } from '@/components/filter-bar';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { actionIcons } from '@/lib/action-icons';

type Props = {
    value: string;
    /** Why the typed text cannot be searched yet; it belongs to the response being shown. */
    error: string | null;
    onChange: (value: string) => void;
};

/** The one box that finds studies by the person's name (any word order) or national id. */
export function CaseStudySearchBox({ value, error, onChange }: Props) {
    const id = useId();
    const errorId = `${id}-error`;

    return (
        <FilterField label="بحث بالاسم أو رقم الهوية" htmlFor={id}>
            <div className="relative">
                <Input
                    id={id}
                    value={value}
                    inputMode="search"
                    maxLength={100}
                    autoComplete="off"
                    aria-invalid={error !== null}
                    aria-describedby={error === null ? undefined : errorId}
                    placeholder="الاسم بأي ترتيب، أو 9 أرقام للهوية"
                    className="min-h-11 pe-12"
                    onChange={(event) => onChange(event.target.value)}
                />
                {value !== '' && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        icon={actionIcons.cancel}
                        aria-label="مسح البحث"
                        className="absolute inset-y-0 end-0"
                        onClick={() => onChange('')}
                    />
                )}
            </div>
            {error !== null && (
                <p id={errorId} className="text-sm text-destructive">
                    {error}
                </p>
            )}
        </FilterField>
    );
}
