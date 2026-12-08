import { useId } from 'react';
import { FormDialog } from '@/components/form-dialog';
import { FormField } from '@/components/form-field';
import { Input } from '@/components/ui/input';
import { useInertiaDialogForm } from '@/hooks/use-inertia-dialog-form';
import { actionIcons } from '@/lib/action-icons';
import { store } from '@/routes/admin/users';
import type { GovernorateOption } from './types';
import { UserGovernorateField } from './user-governorate-field';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    governorates: GovernorateOption[];
};

export function UserCreateDialog({
    open,
    onOpenChange,
    governorates,
}: Props) {
    const uid = useId();
    const { form, submit, close, resetForm } = useInertiaDialogForm(
        { name: '', username: '', governorate_id: '' },
        () => onOpenChange(false),
    );

    return (
        <FormDialog
            open={open}
            onOpenChange={(next) => (next ? onOpenChange(true) : close())}
            title="مستخدم جديد"
            description="تُنشأ كلمة مرور مؤقتة تظهر مرة واحدة، ويُطلب من المستخدم تغييرها عند أول دخول."
            submitLabel="إنشاء المستخدم"
            submitIcon={actionIcons.addPerson}
            processing={form.processing}
            onSubmit={(event) => {
                event.preventDefault();
                // The server redirects to the new user's page, which shows the one-time
                // password; closing through onOpenChange would visit the list and lose it.
                submit('post', store.url(), resetForm);
            }}
        >
            <FormField
                label="الاسم"
                htmlFor={`${uid}-new-user-name`}
                error={form.errors.name}
                required
            >
                <Input
                    id={`${uid}-new-user-name`}
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                />
            </FormField>
            <FormField
                label="اسم المستخدم"
                htmlFor={`${uid}-new-user-username`}
                error={form.errors.username}
                hint="أحرف إنجليزية وأرقام والرموز . _ - فقط."
                required
            >
                <Input
                    id={`${uid}-new-user-username`}
                    dir="ltr"
                    className="text-start"
                    autoComplete="off"
                    value={form.data.username}
                    onChange={(event) =>
                        form.setData('username', event.target.value)
                    }
                />
            </FormField>
            <UserGovernorateField
                id={`${uid}-new-user-governorate`}
                value={form.data.governorate_id}
                options={governorates}
                error={form.errors.governorate_id}
                onChange={(value) => form.setData('governorate_id', value)}
            />
        </FormDialog>
    );
}
