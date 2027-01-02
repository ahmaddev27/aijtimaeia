import { useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { FormSection } from '@/components/form-field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { actionIcons } from '@/lib/action-icons';
import { ChildCard } from './child-card';
import { ChildrenCount } from './children-count';
import {
    EMPTY_SPOUSE,
    MAX_SPOUSES,
    rowHasData,
    spouseTitle,
} from './form-values';
import { SpouseCard } from './spouse-card';
import type { MartyrFormApi } from './types';

function Spouses({ api }: { api: MartyrFormApi }) {
    const [asked, setAsked] = useState<number | null>(null);
    const rows = api.values.spouses;
    const title = spouseTitle(api.values.gender);
    const drop = (index: number) =>
        api.change('spouses', rows.filter((_, at) => at !== index));
    const remove = (index: number) =>
        rowHasData(rows[index]) ? setAsked(index) : drop(index);

    return (
        <div className="grid gap-3">
            {rows.map((_, index) => (
                <SpouseCard
                    key={index}
                    api={api}
                    index={index}
                    title={title}
                    onRemove={() => remove(index)}
                />
            ))}
            <InputError message={api.errors.spouses} />
            {rows.length < MAX_SPOUSES && (
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11 justify-self-start"
                    icon={actionIcons.add}
                    onClick={() =>
                        api.change('spouses', [...rows, { ...EMPTY_SPOUSE }])
                    }
                >
                    إضافة {title}
                </Button>
            )}
            <ConfirmDialog
                open={asked !== null}
                onOpenChange={(open) => !open && setAsked(null)}
                onConfirm={() => {
                    drop(asked ?? -1);
                    setAsked(null);
                }}
                destructive
                title={`حذف بيانات ${title}؟`}
                description="ستُحذف البيانات المكتوبة في هذه البطاقة."
                confirmLabel="حذف"
            />
        </div>
    );
}

export function FamilySection({ api }: { api: MartyrFormApi }) {
    return (
        <FormSection title={`${spouseTitle(api.values.gender)} والأبناء`}>
            <Spouses api={api} />
            <ChildrenCount api={api} />
            {api.values.children.map((_, index) => (
                <ChildCard key={index} api={api} index={index} />
            ))}
        </FormSection>
    );
}
