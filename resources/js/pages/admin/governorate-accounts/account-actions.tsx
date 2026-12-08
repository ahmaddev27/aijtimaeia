import { Button } from '@/components/ui/button';
import { actionIcons } from '@/lib/action-icons';
import type { AccountAction, GovernorateRow } from './types';

type Props = {
    row: GovernorateRow;
    canCreate: boolean;
    onCreate: (row: GovernorateRow) => void;
    onAction: (action: AccountAction, row: GovernorateRow) => void;
};

/** One governorate's buttons: create when it has no account, otherwise the account's four actions. */
export function AccountActions({ row, canCreate, onCreate, onAction }: Props) {
    if (row.account === null) {
        return canCreate ? (
            <Button
                type="button"
                size="sm"
                className="min-h-11"
                icon={actionIcons.addPerson}
                onClick={() => onCreate(row)}
            >
                إنشاء حساب
            </Button>
        ) : null;
    }

    const active = row.status === 'active';

    return (
        <>
            <Button
                type="button"
                size="sm"
                variant="outline"
                className="min-h-11"
                icon={actionIcons.resetPassword}
                onClick={() => onAction('resetPassword', row)}
            >
                إعادة كلمة المرور
            </Button>
            <Button
                type="button"
                size="sm"
                variant="outline"
                className="min-h-11"
                icon={actionIcons.reset2fa}
                onClick={() => onAction('resetTwoFactor', row)}
            >
                إعادة التحقق الثنائي
            </Button>
            <Button
                type="button"
                size="sm"
                variant={active ? 'soft-destructive' : 'default'}
                className="min-h-11"
                icon={active ? actionIcons.disableUser : actionIcons.enableUser}
                onClick={() =>
                    onAction(active ? 'deactivate' : 'activate', row)
                }
            >
                {active ? 'تعطيل' : 'تفعيل'}
            </Button>
        </>
    );
}
