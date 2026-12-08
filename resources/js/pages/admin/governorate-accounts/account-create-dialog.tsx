import { useId } from 'react';
import { AppAlert } from '@/components/app-alert';
import { FormDialog } from '@/components/form-dialog';
import { FormField } from '@/components/form-field';
import { Input } from '@/components/ui/input';
import { useInertiaDialogForm } from '@/hooks/use-inertia-dialog-form';
import { actionIcons } from '@/lib/action-icons';
import { store } from '@/routes/admin/governorate-accounts';
import type { GovernorateRow } from './types';

type Props = {
    row: GovernorateRow;
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

/** The governorate is fixed by the row the admin pressed; only the name and username are typed. */
export function AccountCreateDialog({ row, open, onOpenChange }: Props) {
    const uid = useId();
    const { form, submit, close } = useInertiaDialogForm(
        { name: '', username: '', governorate_id: row.governorate_id },
        () => onOpenChange(false),
    );

    return (
        <FormDialog
            open={open}
            onOpenChange={(next) => (next ? onOpenChange(true) : close())}
            title={`إنشاء حساب لمحافظة ${row.governorate}`}
            description="تُنشأ كلمة مرور مؤقتة تظهر مرة واحدة، ويُطلب من صاحب الحساب تغييرها عند أول دخول."
            submitLabel="إنشاء الحساب"
            submitIcon={actionIcons.addPerson}
            processing={form.processing}
            onSubmit={(event) => {
                event.preventDefault();
                submit('post', store.url());
            }}
        >
            {form.errors.governorate_id && (
                <AppAlert tone="error">{form.errors.governorate_id}</AppAlert>
            )}
            <FormField
                label="الاسم"
                htmlFor={`${uid}-account-name`}
                error={form.errors.name}
                required
            >
                <Input
                    id={`${uid}-account-name`}
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                />
            </FormField>
            <FormField
                label="اسم المستخدم"
                htmlFor={`${uid}-account-username`}
                error={form.errors.username}
                hint="أحرف إنجليزية وأرقام والرموز . _ - فقط."
                required
            >
                <Input
                    id={`${uid}-account-username`}
                    dir="ltr"
                    className="text-start"
                    autoComplete="off"
                    value={form.data.username}
                    onChange={(event) =>
                        form.setData('username', event.target.value)
                    }
                />
            </FormField>
        </FormDialog>
    );
}
