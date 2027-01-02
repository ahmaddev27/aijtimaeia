import { FormGrid, FormSection } from '@/components/form-field';
import { SelectField, TextField } from './fields';
import { MARTYR_LIMITS } from './form-values';
import type { MartyrFormApi } from './types';

export function HousingSection({ api }: { api: MartyrFormApi }) {
    return (
        <FormSection title="السكن">
            <FormGrid>
                <SelectField
                    api={api}
                    name="housing_status"
                    label="السكن الحالي"
                    options={api.options.housing_statuses}
                />
                <TextField
                    api={api}
                    name="address"
                    label="العنوان كاملاً"
                    maxLength={MARTYR_LIMITS.address}
                />
                <SelectField
                    api={api}
                    name="before_governorate_id"
                    label="محافظة إقامة الشهيد قبل الاستشهاد"
                    options={api.options.governorates}
                />
                <TextField
                    api={api}
                    name="before_area"
                    label="منطقة إقامة الشهيد قبل الاستشهاد"
                    maxLength={MARTYR_LIMITS.name}
                />
                <SelectField
                    api={api}
                    name="family_governorate_id"
                    label="محافظة إقامة الأسرة حالياً"
                    options={api.options.governorates}
                />
                <TextField
                    api={api}
                    name="family_area"
                    label="منطقة إقامة الأسرة حالياً"
                    maxLength={MARTYR_LIMITS.name}
                />
            </FormGrid>
        </FormSection>
    );
}
