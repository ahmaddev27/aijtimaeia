import { Head, router, useForm } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { AppAlert } from '@/components/app-alert';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { useClipboard } from '@/hooks/use-clipboard';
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
    show,
} from '@/routes/admin/users';
import { update as updateAccess } from '@/routes/admin/users/access';
import { update as updateExemption } from '@/routes/admin/users/two-factor-exemption';
import type { BreadcrumbItem } from '@/types';
import type {
    GovernorateOption,
    ManagedUser,
    PermissionGroup,
    RoleOption,
} from './types';
import { UserEditDialog } from './user-edit-dialog';

type Props = {
    user: ManagedUser;
    roleOptions: RoleOption[];
    governorates: GovernorateOption[];
    assignedRoles: string[];
    permissionGroups: PermissionGroup[];
    rolePermissions: Record<string, string[]>;
    canToggleExemption: boolean;
    twoFactorRequired: boolean;
    isSelf: boolean;
    status: string | null;
    generatedPassword: string | null;
};

type ConfirmAction =
    | 'deactivate'
    | 'activate'
    | 'resetPassword'
    | 'resetTwoFactor'
    | 'toggleExemption';

const CONFIRM_TEXT: Record<ConfirmAction, { title: string; body: string }> = {
    deactivate: {
        title: 'تعطيل المستخدم',
        body: 'سيُخرج من النظام في طلبه التالي ولن يستطيع الدخول.',
    },
    activate: {
        title: 'تفعيل المستخدم',
        body: 'سيتمكن المستخدم من الدخول إلى النظام من جديد.',
    },
    toggleExemption: {
        title: 'تغيير الإعفاء من التحقق الثنائي',
        body: 'سيتغير شرط التحقق الثنائي لهذا الحساب في دخوله التالي.',
    },
    resetPassword: {
        title: 'إعادة كلمة المرور',
        body: 'ستُنشأ كلمة مرور مؤقتة جديدة وتُلغى الحالية.',
    },
    resetTwoFactor: {
        title: 'إعادة التحقق الثنائي',
        body: 'سيُمسح السر ورموز الاسترداد، ويُطلب من المستخدم إعداده من جديد.',
    },
};

const CONFIRM_ICON: Record<ConfirmAction, LucideIcon> = {
    deactivate: actionIcons.disableUser,
    activate: actionIcons.enableUser,
    toggleExemption: actionIcons.exemptTwoFactor,
    resetPassword: actionIcons.resetPassword,
    resetTwoFactor: actionIcons.reset2fa,
};

function toggle(list: string[], name: string, checked: boolean): string[] {
    const without = list.filter((item) => item !== name);

    return checked ? [...without, name] : without;
}

function GeneratedPassword({ password }: { password: string }) {
    const [, copy] = useClipboard();

    return (
        <AppAlert tone="warning" title="كلمة المرور المؤقتة">
            <div className="mt-2 flex flex-wrap items-center gap-3">
                <code
                    dir="ltr"
                    className="rounded bg-background px-2 py-1 text-base"
                >
                    {password}
                </code>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    icon={actionIcons.copy}
                    onClick={() => copy(password)}
                >
                    نسخ
                </Button>
                <span>تظهر مرة واحدة فقط.</span>
            </div>
        </AppAlert>
    );
}

function EffectivePermissionsSummary({
    groups,
    granted,
}: {
    groups: PermissionGroup[];
    granted: Set<string>;
}) {
    const visible = groups
        .map((group) => ({
            label: group.label,
            permissions: group.permissions.filter((permission) =>
                granted.has(permission.name),
            ),
        }))
        .filter((group) => group.permissions.length > 0);

    return (
        <section className="space-y-3 border-t pt-4">
            <div>
                <h3 className="font-medium">الصلاحيات الناتجة عن الأدوار</h3>
                <p className="text-sm text-muted-foreground">
                    تُدار الصلاحيات من شاشة الأدوار
                </p>
            </div>
            {visible.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    لا تمنح الأدوار المحددة أي صلاحية.
                </p>
            ) : (
                visible.map((group) => (
                    <div key={group.label} className="space-y-1">
                        <p className="text-sm font-medium">{group.label}</p>
                        <ul className="list-inside list-disc text-sm text-muted-foreground">
                            {group.permissions.map((permission) => (
                                <li key={permission.name}>
                                    {permission.label}
                                </li>
                            ))}
                        </ul>
                    </div>
                ))
            )}
        </section>
    );
}

function AccessCard({
    user,
    roleOptions,
    assignedRoles,
    permissionGroups,
    rolePermissions,
}: Pick<
    Props,
    | 'user'
    | 'roleOptions'
    | 'assignedRoles'
    | 'permissionGroups'
    | 'rolePermissions'
>) {
    const form = useForm({ roles: assignedRoles });

    const accessError = (form.errors as Record<string, string | undefined>)
        .user;
    const granted = new Set(
        form.data.roles.flatMap((role) => rolePermissions[role] ?? []),
    );

    return (
        <Card>
            <CardHeader>
                <CardTitle>الأدوار</CardTitle>
            </CardHeader>
            <CardContent>
                <form
                    className="space-y-6"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.submit(updateAccess(user.id));
                    }}
                >
                    <fieldset className="space-y-2">
                        <legend className="mb-2 font-medium">الأدوار</legend>
                        {roleOptions.map((role) => (
                            <div
                                key={role.name}
                                className="flex items-center gap-2"
                            >
                                <Checkbox
                                    id={`role-${role.name}`}
                                    disabled={role.grantable === false}
                                    checked={form.data.roles.includes(
                                        role.name,
                                    )}
                                    onCheckedChange={(checked) =>
                                        form.setData(
                                            'roles',
                                            toggle(
                                                form.data.roles,
                                                role.name,
                                                checked === true,
                                            ),
                                        )
                                    }
                                />
                                <Label htmlFor={`role-${role.name}`}>
                                    {role.label}
                                </Label>
                                {role.grantable === false && (
                                    <span className="text-xs text-muted-foreground">
                                        يتضمن صلاحيات لا تملكها
                                    </span>
                                )}
                            </div>
                        ))}
                    </fieldset>

                    <EffectivePermissionsSummary
                        groups={permissionGroups}
                        granted={granted}
                    />

                    {accessError && (
                        <p className="text-sm text-destructive">
                            {accessError}
                        </p>
                    )}
                    <Button icon={actionIcons.save} loading={form.processing}>
                        حفظ الأدوار
                    </Button>
                </form>
            </CardContent>
        </Card>
    );
}

export default function ShowUser(props: Props) {
    const {
        user,
        governorates,
        isSelf,
        canToggleExemption,
        twoFactorRequired,
        generatedPassword,
    } = props;
    const [editing, setEditing] = useState(false);
    const [confirming, setConfirming] = useState<ConfirmAction | null>(null);
    const editExit = useDialogExit(editing || null);
    const confirmExit = useDialogExit(confirming);
    const [processing, setProcessing] = useState(false);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'الرئيسية', href: dashboard() },
        { title: 'المستخدمون', href: index() },
        { title: user.name, href: show(user.id) },
    ];

    const run = (action: ConfirmAction) => {
        const target = {
            deactivate: deactivate(user.id),
            activate: activate(user.id),
            resetPassword: resetPassword(user.id),
            resetTwoFactor: resetTwoFactor(user.id),
            toggleExemption: updateExemption(user.id),
        }[action];

        router.visit(target, {
            data:
                action === 'toggleExemption'
                    ? { exempt: !user.two_factor_exempt }
                    : undefined,
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => {
                setProcessing(false);
                setConfirming(null);
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={user.name} />

            <PageContainer className="gap-6">
                <PageHeader
                    title={user.name}
                    description={user.username}
                    actions={
                        <>
                            <Badge
                                variant={user.is_active ? 'success' : 'neutral'}
                            >
                                {user.is_active ? 'مفعّل' : 'معطّل'}
                            </Badge>
                            <Button
                                variant="secondary"
                                icon={actionIcons.edit}
                                onClick={() => setEditing(true)}
                            >
                                تعديل البيانات
                            </Button>
                        </>
                    }
                />

                {generatedPassword && (
                    <GeneratedPassword password={generatedPassword} />
                )}

                <div className="grid items-start gap-6 xl:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>إجراءات الحساب</CardTitle>
                        </CardHeader>
                        <CardContent className="flex flex-wrap justify-end gap-2">
                            {user.is_active ? (
                                <Button
                                    variant="soft-destructive"
                                    icon={actionIcons.disableUser}
                                    disabled={isSelf}
                                    onClick={() => setConfirming('deactivate')}
                                >
                                    تعطيل
                                </Button>
                            ) : (
                                <Button
                                    icon={actionIcons.enableUser}
                                    onClick={() => setConfirming('activate')}
                                >
                                    تفعيل
                                </Button>
                            )}
                            <Button
                                variant="outline"
                                icon={actionIcons.resetPassword}
                                onClick={() => setConfirming('resetPassword')}
                            >
                                إعادة كلمة المرور
                            </Button>
                            <Button
                                variant="outline"
                                icon={actionIcons.reset2fa}
                                onClick={() => setConfirming('resetTwoFactor')}
                            >
                                إعادة التحقق الثنائي
                            </Button>
                            {canToggleExemption && (
                                <Button
                                    variant="outline"
                                    icon={
                                        user.two_factor_exempt
                                            ? actionIcons.requireTwoFactor
                                            : actionIcons.exemptTwoFactor
                                    }
                                    onClick={() =>
                                        setConfirming('toggleExemption')
                                    }
                                >
                                    {user.two_factor_exempt
                                        ? 'إلغاء الإعفاء من التحقق الثنائي'
                                        : 'إعفاء من التحقق الثنائي'}
                                </Button>
                            )}
                            {canToggleExemption && !twoFactorRequired && (
                                <p className="w-full text-sm text-muted-foreground">
                                    التحقق الثنائي اختياري حالياً للجميع، ولا
                                    يُفرض على أي مستخدم.
                                </p>
                            )}
                        </CardContent>
                    </Card>

                    <AccessCard {...props} />
                </div>
            </PageContainer>

            <UserEditDialog
                key={editExit.session}
                user={user}
                governorates={governorates}
                open={editing}
                onOpenChange={setEditing}
            />

            {confirmExit.value && (
                <ConfirmDialog
                    open={confirmExit.open}
                    onOpenChange={(open) => !open && setConfirming(null)}
                    onConfirm={() => confirming && run(confirming)}
                    title={CONFIRM_TEXT[confirmExit.value].title}
                    description={CONFIRM_TEXT[confirmExit.value].body}
                    confirmIcon={CONFIRM_ICON[confirmExit.value]}
                    destructive={confirmExit.value === 'deactivate'}
                    processing={processing}
                />
            )}
        </AppLayout>
    );
}
