import { Head, router } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { GeneratedPassword } from '@/components/generated-password';
import { LastLogin } from '@/components/last-login';
import { ListTable, Td, Th } from '@/components/list-table';
import { LtrText } from '@/components/ltr-text';
import { MobileList } from '@/components/mobile-list';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { useBusy } from '@/hooks/use-busy';
import { useDialogExit } from '@/hooks/use-dialog-exit';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { dashboard } from '@/routes';
import {
    activate,
    deactivate,
    index,
    resetPassword,
    resetTwoFactor,
} from '@/routes/admin/governorate-accounts';
import type { BreadcrumbItem } from '@/types';
import { AccountActions } from './account-actions';
import { AccountCreateDialog } from './account-create-dialog';
import { STATUS_LABELS, STATUS_VARIANTS } from './types';
import type { AccountAction, GovernorateRow } from './types';

type Props = {
    rows: GovernorateRow[];
    can_create: boolean;
    status: string | null;
    generatedPassword: string | null;
    generatedUsername: string | null;
};

type Confirming = { action: AccountAction; row: GovernorateRow };

const TITLE = 'حسابات المحافظات';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'الرئيسية', href: dashboard() },
    { title: TITLE, href: index() },
];

const CONFIRM_TEXT: Record<AccountAction, { title: string; body: string }> = {
    resetPassword: {
        title: 'إعادة كلمة المرور',
        body: 'ستُنشأ كلمة مرور مؤقتة جديدة وتُلغى الحالية.',
    },
    resetTwoFactor: {
        title: 'إعادة التحقق الثنائي',
        body: 'سيُمسح السر ورموز الاسترداد، ويُطلب من صاحب الحساب إعداده من جديد.',
    },
    deactivate: {
        title: 'تعطيل الحساب',
        body: 'سيُخرج صاحب الحساب من النظام في طلبه التالي ولن يستطيع الدخول.',
    },
    activate: {
        title: 'تفعيل الحساب',
        body: 'سيتمكن صاحب الحساب من الدخول إلى النظام من جديد.',
    },
};

const CONFIRM_ICON: Record<AccountAction, LucideIcon> = {
    resetPassword: actionIcons.resetPassword,
    resetTwoFactor: actionIcons.reset2fa,
    deactivate: actionIcons.disableUser,
    activate: actionIcons.enableUser,
};

const routeOf = (action: AccountAction, accountId: number) =>
    ({
        resetPassword: resetPassword(accountId),
        resetTwoFactor: resetTwoFactor(accountId),
        deactivate: deactivate(accountId),
        activate: activate(accountId),
    })[action];

function StatusCell({ row }: { row: GovernorateRow }) {
    return (
        <Badge variant={STATUS_VARIANTS[row.status]} data-status={row.status}>
            {STATUS_LABELS[row.status]}
        </Badge>
    );
}

const twoFactorText = (row: GovernorateRow) =>
    row.account === null
        ? '—'
        : row.account.two_factor_enabled
          ? 'مفعّل'
          : 'غير مفعّل';

type RowProps = {
    row: GovernorateRow;
    canCreate: boolean;
    onCreate: (row: GovernorateRow) => void;
    onAction: (action: AccountAction, row: GovernorateRow) => void;
};

function GovernorateRowView(props: RowProps) {
    const { row } = props;

    return (
        <tr className="border-t transition-colors hover:bg-muted/50">
            <Td className="font-medium">{row.governorate}</Td>
            <Td>
                <StatusCell row={row} />
            </Td>
            <Td>
                {row.account ? <LtrText>{row.account.username}</LtrText> : '—'}
            </Td>
            <Td>{twoFactorText(row)}</Td>
            <Td>
                {row.account ? (
                    <LastLogin value={row.account.last_login_at} />
                ) : (
                    '—'
                )}
            </Td>
            <Td>
                <div className="flex flex-wrap justify-end gap-2">
                    <AccountActions {...props} />
                </div>
            </Td>
        </tr>
    );
}

function GovernorateCard(props: RowProps) {
    const { row } = props;

    return (
        <li className="flex flex-col gap-3 rounded-xl border p-4">
            <div className="flex items-center justify-between gap-2">
                <span className="font-bold">{row.governorate}</span>
                <StatusCell row={row} />
            </div>
            {row.account && (
                <div className="flex flex-wrap justify-between gap-2 text-sm text-muted-foreground">
                    <LtrText>{row.account.username}</LtrText>
                    <span>التحقق الثنائي: {twoFactorText(row)}</span>
                    <span>
                        آخر دخول: <LastLogin value={row.account.last_login_at} />
                    </span>
                </div>
            )}
            <div className="flex flex-wrap gap-2">
                <AccountActions {...props} />
            </div>
        </li>
    );
}

export default function GovernorateAccountsIndex({
    rows,
    can_create: canCreate,
    generatedPassword,
    generatedUsername,
}: Props) {
    const [creating, setCreating] = useState<GovernorateRow | null>(null);
    const [confirming, setConfirming] = useState<Confirming | null>(null);
    const createExit = useDialogExit(creating);
    const confirmExit = useDialogExit(confirming);
    const { busy, handlers } = useBusy();

    const run = ({ action, row }: Confirming) => {
        if (row.account === null) {
            return;
        }

        router.visit(routeOf(action, row.account.id), {
            preserveScroll: true,
            ...handlers,
            onFinish: () => {
                handlers.onFinish();
                setConfirming(null);
            },
        });
    };

    const rowProps = {
        canCreate,
        onCreate: setCreating,
        onAction: (action: AccountAction, row: GovernorateRow) =>
            setConfirming({ action, row }),
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={TITLE} />
            <PageContainer>
                <PageHeader
                    title={TITLE}
                    description="لكل محافظة حساب واحد يدخل إلى بوابة المحافظة فقط."
                />

                {generatedPassword && (
                    <GeneratedPassword
                        password={generatedPassword}
                        username={generatedUsername}
                    />
                )}

                <ListTable>
                    <thead>
                        <tr>
                            <Th>المحافظة</Th>
                            <Th>الحالة</Th>
                            <Th>اسم المستخدم</Th>
                            <Th>التحقق الثنائي</Th>
                            <Th>آخر دخول</Th>
                            <Th className="text-end">الإجراءات</Th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((row) => (
                            <GovernorateRowView
                                key={row.governorate_id}
                                row={row}
                                {...rowProps}
                            />
                        ))}
                    </tbody>
                </ListTable>
                <MobileList
                    items={rows}
                    renderItem={(row) => (
                        <GovernorateCard
                            key={row.governorate_id}
                            row={row}
                            {...rowProps}
                        />
                    )}
                    className="flex flex-col gap-3"
                />
            </PageContainer>

            {createExit.value && (
                <AccountCreateDialog
                    key={createExit.session}
                    row={createExit.value}
                    open={createExit.open}
                    onOpenChange={(open) => !open && setCreating(null)}
                />
            )}

            {confirmExit.value && (
                <ConfirmDialog
                    open={confirmExit.open}
                    onOpenChange={(open) => !open && setConfirming(null)}
                    onConfirm={() => confirming && run(confirming)}
                    title={CONFIRM_TEXT[confirmExit.value.action].title}
                    description={CONFIRM_TEXT[confirmExit.value.action].body}
                    confirmIcon={CONFIRM_ICON[confirmExit.value.action]}
                    destructive={confirmExit.value.action === 'deactivate'}
                    processing={busy}
                />
            )}
        </AppLayout>
    );
}
