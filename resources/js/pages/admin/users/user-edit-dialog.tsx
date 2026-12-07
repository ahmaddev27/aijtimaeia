import { useId } from 'react';
import { FormDialog } from '@/components/form-dialog';
import { FormField } from '@/components/form-field';
import { Input } from '@/components/ui/input';
import { useInertiaDialogForm } from '@/hooks/use-inertia-dialog-form';
import { update } from '@/routes/admin/users';
import type { GovernorateOption, ManagedUser } from './types';
import { UserGovernorateField } from './user-governorate-field';

type Props = {
    user: ManagedUser;
    governorates: GovernorateOption[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

export function UserEditDialog({
    user,
    governorates,
    open,
    onOpenChange,
}: Props) {
    const uid = useId();
    const { form, submit, close } = useInertiaDialogForm(
        {
            name: user.name,
            username: user.username,
            governorate_id:
                user.governorate_id === null ? '' : String(user.governorate_id),
        },
        () => onOpenChange(false),
    );

    return (
        <FormDialog
            open={open}
            onOpenChange={(next) => (next ? onOpenChange(true) : close())}
            title="تعديل بيانات الحساب"
            processing={form.processing}
            onSubmit={(event) => {
                event.preventDefault();
                submit('put', update.url(user.id));
            }}
        >
            <FormField
                label="الاسم"
                htmlFor={`${uid}-edit-user-name`}
                error={form.errors.name}
            >
                <Input
                    id={`${uid}-edit-user-name`}
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                />
            </FormField>
            <FormField
                label="اسم المستخدم"
                htmlFor={`${uid}-edit-user-username`}
                error={form.errors.username}
            >
                <Input
                    id={`${uid}-edit-user-username`}
                    dir="ltr"
                    className="text-start"
                    value={form.data.username}
                    onChange={(event) =>
                        form.setData('username', event.target.value)
                    }
                />
            </FormField>
            <UserGovernorateField
                id={`${uid}-edit-user-governorate`}
                value={form.data.governorate_id}
                options={governorates}
                error={form.errors.governorate_id}
                onChange={(value) => form.setData('governorate_id', value)}
            />
        </FormDialog>
    );
}
