import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { MemberPersonSection } from '@/components/intake/member-person-section';
import type { MemberPersonFields } from '@/components/intake/member-person-section';
import { Button } from '@/components/ui/button';
import IntakeLayout from '@/layouts/intake-layout';
import { actionIcons } from '@/lib/action-icons';
import type { Option } from '@/lib/case-study';
import { CreateStudySection } from '@/pages/case-studies/create-study-section';
import type { StudyFields } from '@/pages/case-studies/create-study-section';

type Props = {
    letterhead_url: string | null;
    submit_url: string;
    options: {
        genders: Option[];
        marital_statuses: Option[];
        housing_types: Option[];
        currencies: Option[];
    };
};

type FormValues = MemberPersonFields & StudyFields;

/** Every field starts empty: nothing from the registry is shown, the name included. */
const EMPTY: FormValues = {
    full_name: '',
    gender: '',
    birth_date: '',
    marital_status: '',
    address: '',
    phone_primary: '',
    task_title: '',
    family_size: '',
    housing_type: '',
    housing_condition: '',
    rent_amount: '',
    rent_currency: '',
    case_description: '',
};

const TASK_HINT = 'مهمتك في الهيكل، إن وجدت.';

export default function IntakeForm({
    letterhead_url,
    submit_url,
    options,
}: Props) {
    const form = useForm<FormValues>(EMPTY);
    const change = (key: keyof FormValues, value: string) =>
        form.setData(key, value);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(submit_url, { preserveScroll: true });
    };

    return (
        <IntakeLayout letterheadUrl={letterhead_url}>
            <Head title="طلب مساعدة" />
            <form onSubmit={submit} className="grid gap-6" noValidate>
                <MemberPersonSection
                    values={form.data}
                    errors={form.errors}
                    genders={options.genders}
                    maritalStatuses={options.marital_statuses}
                    onChange={change}
                />
                <CreateStudySection
                    values={form.data}
                    errors={form.errors}
                    housingTypes={options.housing_types}
                    currencies={options.currencies}
                    taskHint={TASK_HINT}
                    onChange={change}
                />
                <Button
                    type="submit"
                    size="lg"
                    className="min-h-12 w-full"
                    icon={actionIcons.confirm}
                    loading={form.processing}
                >
                    إرسال الطلب
                </Button>
            </form>
        </IntakeLayout>
    );
}
