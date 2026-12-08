import { useId } from 'react';
import { FormDialog } from '@/components/form-dialog';
import { FormField } from '@/components/form-field';
import { Input } from '@/components/ui/input';
import { useInertiaDialogForm } from '@/hooks/use-inertia-dialog-form';
import { update } from '@/routes/admin/users';
import type { ManagedUser } from './types';

type Props = {
    user: ManagedUser;
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

export function UserEditDialog({ user, open, onOpenChange }: Props) {
    const uid = useId();
    const { form, submit, close } = useInertiaDialogForm(
        {
            name: user.name,
            username: user.username,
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
        </FormDialog>
    );
}
