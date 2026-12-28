import { AppAlert } from '@/components/app-alert';
import { LtrText } from '@/components/ltr-text';
import { Button } from '@/components/ui/button';
import { actionIcons } from '@/lib/action-icons';
import type { Lookups, Option, PersonFields } from '@/lib/case-study';
import type { TypedDifference } from '@/lib/close-names';
import { nameOfItem, takenInBulk } from '@/lib/close-names';
import { formatIsoDate } from '@/lib/date-input';

const LABELS: Record<TypedDifference, string> = {
    national_id: 'رقم الهوية',
    full_name: 'الاسم',
    gender: 'الجنس',
    birth_date: 'تاريخ الميلاد',
    marital_status: 'الحالة الاجتماعية',
    address: 'العنوان',
    phone_primary: 'رقم الجوال',
    governorate_id: 'المحافظة',
    sector_id: 'القاطع',
    region_id: 'المنطقة',
    org_task_id: 'المهمة التنظيمية',
};

type Props = {
    typed: PersonFields;
    storedName: string;
    differences: TypedDifference[];
    lookups: Lookups;
    options: { genders: Option[]; marital_statuses: Option[] };
    onBack: () => void;
    /** Missing without the permission to change a stored person. */
    onTakeTyped?: () => void;
    onTakeName?: () => void;
};

function typedText(
    key: TypedDifference,
    { typed, lookups, options }: Pick<Props, 'typed' | 'lookups' | 'options'>,
) {
    const label = (list: Option[], value: string) =>
        list.find((option) => option.value === value)?.label ?? value;

    switch (key) {
        case 'gender':
            return label(options.genders, typed.gender);
        case 'marital_status':
            return label(options.marital_statuses, typed.marital_status);
        case 'governorate_id':
            return nameOfItem(lookups.governorates, typed.governorate_id);
        case 'sector_id':
            return nameOfItem(lookups.sectors, typed.sector_id);
        case 'region_id':
            return nameOfItem(lookups.regions, typed.region_id);
        case 'org_task_id':
            return nameOfItem(lookups.orgTasks, typed.org_task_id);
        case 'birth_date':
            return <LtrText>{formatIsoDate(typed.birth_date)}</LtrText>;
        case 'national_id':
        case 'phone_primary':
            return <LtrText>{typed[key]}</LtrText>;
        default:
            return typed[key];
    }
}

/** After «اختيار»: the way back to a new name, and what was typed that the registry holds differently. */
export function ChosenNameNotice(props: Props) {
    const { differences, onBack, onTakeTyped, onTakeName } = props;
    const applicable = differences.some(takenInBulk);
    const otherName = differences.includes('full_name');

    return (
        <AppAlert tone="info" title="اخترت اسماً من الهيكل">
            {differences.length > 0 && (
                <>
                    <p>ما كتبته ويختلف عن المحفوظ في الهيكل:</p>
                    <ul className="mt-1 grid gap-1">
                        {differences.map((key) => (
                            <li key={key} className="break-words">
                                {key === 'full_name' ? (
                                    <>
                                        الاسم المحفوظ: {props.storedName}
                                        <br />
                                        الاسم المكتوب: {props.typed.full_name}
                                    </>
                                ) : (
                                    <>
                                        {LABELS[key]}: {typedText(key, props)}
                                    </>
                                )}
                            </li>
                        ))}
                    </ul>
                </>
            )}
            <div className="mt-2 flex flex-wrap gap-2">
                <Button
                    type="button"
                    variant="secondary"
                    className="min-h-11"
                    icon={actionIcons.cancel}
                    onClick={onBack}
                >
                    ليس هو، اسم جديد
                </Button>
                {onTakeTyped && applicable && (
                    <Button
                        type="button"
                        variant="secondary"
                        className="min-h-11"
                        icon={actionIcons.edit}
                        onClick={onTakeTyped}
                    >
                        استخدم ما كتبته
                    </Button>
                )}
                {onTakeName && otherName && (
                    <Button
                        type="button"
                        variant="secondary"
                        className="min-h-11"
                        icon={actionIcons.edit}
                        onClick={onTakeName}
                    >
                        استبدل الاسم بالمكتوب
                    </Button>
                )}
            </div>
        </AppAlert>
    );
}
