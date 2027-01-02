import { useState } from 'react';
import type { KeyboardEvent } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { FormField } from '@/components/form-field';
import { LtrText } from '@/components/ltr-text';
import { NumericInput } from '@/components/numeric-input';
import { dropsData, MAX_CHILDREN, resizeChildren } from './form-values';
import type { MartyrFormApi } from './types';

/**
 * «عدد الأبناء» builds the child cards. A bigger number applies while typing; a smaller one only when the box is
 * left, so «1» on the way to «12» drops nothing, and rows that hold data are dropped only after a yes.
 */
export function ChildrenCount({ api }: { api: MartyrFormApi }) {
    const rows = api.values.children;
    const [draft, setDraft] = useState<string | null>(null);
    const [asked, setAsked] = useState<number | null>(null);
    const apply = (count: number) =>
        api.change('children', resizeChildren(rows, count));

    const type = (value: string) => {
        setDraft(value);

        if (value !== '' && Number(value) > rows.length) {
            apply(Number(value));
        }
    };

    const commit = () => {
        const count = Number(draft);
        setDraft(null);

        if (draft === null || draft === '' || count >= rows.length) {
            return;
        }

        if (dropsData(rows, count)) {
            setAsked(count);
        } else {
            apply(count);
        }
    };

    const onEnter = (event: KeyboardEvent) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            commit();
        }
    };

    return (
        <>
            <FormField
                label="عدد الأبناء"
                htmlFor="martyr-children-count"
                hint={`حتى ${MAX_CHILDREN}. تظهر بطاقة لكل ابن أو ابنة.`}
                error={api.errors.children}
            >
                <NumericInput
                    id="martyr-children-count"
                    className="min-h-11 text-start"
                    dir="ltr"
                    maxLength={2}
                    value={draft ?? (rows.length > 0 ? `${rows.length}` : '')}
                    onValueChange={type}
                    onBlur={commit}
                    onKeyDown={onEnter}
                />
            </FormField>
            <ConfirmDialog
                open={asked !== null}
                onOpenChange={(open) => !open && setAsked(null)}
                onConfirm={() => {
                    apply(asked ?? rows.length);
                    setAsked(null);
                }}
                destructive
                title="حذف بيانات أبناء؟"
                description="الأبناء بعد العدد الجديد لهم بيانات مكتوبة، وستُحذف."
                confirmLabel="حذف"
            >
                <p className="text-sm">
                    العدد الجديد: <LtrText>{asked}</LtrText>
                </p>
            </ConfirmDialog>
        </>
    );
}
