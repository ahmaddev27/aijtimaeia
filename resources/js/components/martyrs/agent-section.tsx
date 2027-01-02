import { FormGrid, FormSection } from '@/components/form-field';
import { DigitsField, SelectField, TextField } from './fields';
import { MARTYR_LIMITS } from './form-values';
import type { MartyrFormApi } from './types';

export function AgentSection({ api }: { api: MartyrFormApi }) {
    return (
        <FormSection title="الوكيل ومقدم المعلومات">
            <FormGrid>
                <TextField
                    api={api}
                    name="agent_name"
                    label="اسم الوكيل"
                    maxLength={MARTYR_LIMITS.name}
                />
                <TextField
                    api={api}
                    name="agent_relation"
                    label="صلة القرابة بالشهيد"
                    maxLength={MARTYR_LIMITS.relation}
                />
                <DigitsField
                    api={api}
                    name="agent_national_id"
                    label="رقم هوية الوكيل"
                    maxLength={MARTYR_LIMITS.nationalId}
                />
                <DigitsField
                    api={api}
                    name="agent_phone"
                    label="رقم التواصل"
                    maxLength={MARTYR_LIMITS.phone}
                />
                <DigitsField
                    api={api}
                    name="agent_phone_alt"
                    label="رقم جوال بديل"
                    maxLength={MARTYR_LIMITS.phone}
                />
                <SelectField
                    api={api}
                    name="info_source"
                    label="مصدر المعلومات"
                    options={api.options.info_sources}
                />
            </FormGrid>
        </FormSection>
    );
}
