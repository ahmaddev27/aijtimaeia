import { FormGrid, FormSection } from '@/components/form-field';
import { SelectField, TextField } from './fields';
import { MARTYR_LIMITS } from './form-values';
import type { MartyrFormApi } from './types';

export function OrgSection({ api }: { api: MartyrFormApi }) {
    return (
        <FormSection title="البيانات التنظيمية">
            <FormGrid>
                <SelectField
                    api={api}
                    name="governorate_id"
                    label="المحافظة"
                    options={api.options.governorates}
                />
                <SelectField
                    api={api}
                    name="rank"
                    label="المرتبة التنظيمية"
                    options={api.options.ranks}
                />
                {api.values.rank === 'other' && (
                    <TextField
                        api={api}
                        name="rank_other"
                        label="اذكر المرتبة"
                        maxLength={MARTYR_LIMITS.name}
                    />
                )}
                <TextField
                    api={api}
                    name="org_area"
                    label="اسم المنطقة التنظيمية أو الشعبة"
                    maxLength={MARTYR_LIMITS.name}
                />
            </FormGrid>
        </FormSection>
    );
}
