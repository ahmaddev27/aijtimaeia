import { Head, router, useForm } from '@inertiajs/react';
import { Copy } from 'lucide-react';
import { useState } from 'react';
import { AppAlert } from '@/components/app-alert';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { FormField } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useClipboard } from '@/hooks/use-clipboard';
import AppLayout from '@/layouts/app-layout';
import { dashboard } from '@/routes';
import {
    activate,
    deactivate,
    index,
    resetPassword,
    resetTwoFactor,
    show,
    update,
} from '@/routes/admin/users';
import { update as updateAccess } from '@/routes/admin/users/access';
import { update as updateExemption } from '@/routes/admin/users/two-factor-exemption';
import type { BreadcrumbItem } from '@/types';
import type {
    EffectivePermission,
    ManagedUser,
    PermissionGroup,
    RoleOption,
} from './types';

type Props = {
    user: ManagedUser;
    roleOptions: RoleOption[];
    assignedRoles: string[];
    directPermissions: string[];
    permissionGroups: PermissionGroup[];
    effectivePermissions: EffectivePermission[];
    canToggleExemption: boolean;
    isSelf: boolean;
    status: string | null;
    generatedPassword: string | null;
};

type ConfirmAction = 'deactivate' | 'resetPassword' | 'resetTwoFactor';

const CONFIRM_TEXT: Record<ConfirmAction, { title: string; body: string }> = {
    deactivate: {
        title: 'تعطيل المستخدم',
        body: 'سيُخرج من النظام في طلبه التالي ولن يستطيع الدخول.',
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
                    onClick={() => copy(password)}
                >
                    <Copy />
                    نسخ
                </Button>
                <span>تظهر مرة واحدة فقط.</span>
            </div>
        </AppAlert>
    );
}

function DetailsCard({ user }: { user: ManagedUser }) {
    const form = useForm({ name: user.name, username: user.username });

    return (
        <Card>
            <CardHeader>
                <CardTitle>بيانات الحساب</CardTitle>
            </CardHeader>
            <CardContent>
                <form
                    className="space-y-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.submit(update(user.id));
                    }}
                >
                    <FormField
                        label="الاسم"
                        htmlFor="name"
                        error={form.errors.name}
                    >
                        <Input
                            id="name"
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                        />
                    </FormField>
                    <FormField
                        label="اسم المستخدم"
                        htmlFor="username"
                        error={form.errors.username}
                    >
                        <Input
                            id="username"
                            dir="ltr"
                            className="text-start"
                            value={form.data.username}
                            onChange={(event) =>
                                form.setData('username', event.target.value)
                            }
                        />
                    </FormField>
                    <Button disabled={form.processing}>حفظ</Button>
                </form>
            </CardContent>
        </Card>
    );
}

function AccessCard({
    user,
    roleOptions,
    assignedRoles,
    directPermissions,
    permissionGroups,
}: Pick<
    Props,
    | 'user'
    | 'roleOptions'
    | 'assignedRoles'
    | 'directPermissions'
    | 'permissionGroups'
>) {
    const form = useForm({
        roles: assignedRoles,
        permissions: directPermissions,
    });

    const accessError = (form.errors as Record<string, string | undefined>)
        .user;

    return (
        <Card>
            <CardHeader>
                <CardTitle>الأدوار والصلاحيات المباشرة</CardTitle>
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
                            </div>
                        ))}
                    </fieldset>

                    {permissionGroups.map((group) => (
                        <fieldset key={group.label} className="space-y-2">
                            <legend className="mb-2 font-medium">
                                {group.label}
                            </legend>
                            {group.permissions.map((permission) => (
                                <div
                                    key={permission.name}
                                    className="flex items-center gap-2"
                                >
                                    <Checkbox
                                        id={`perm-${permission.name}`}
                                        checked={form.data.permissions.includes(
                                            permission.name,
                                        )}
                                        onCheckedChange={(checked) =>
                                            form.setData(
                                                'permissions',
                                                toggle(
                                                    form.data.permissions,
                                                    permission.name,
                                                    checked === true,
                                                ),
                                            )
                                        }
                                    />
                                    <Label htmlFor={`perm-${permission.name}`}>
                                        {permission.label}
                                    </Label>
                                </div>
                            ))}
                        </fieldset>
                    ))}

                    {accessError && (
                        <p className="text-sm text-destructive">
                            {accessError}
                        </p>
                    )}
                    <Button disabled={form.processing}>
                        حفظ الأدوار والصلاحيات
                    </Button>
                </form>
            </CardContent>
        </Card>
    );
}

function EffectiveCard({ items }: { items: EffectivePermission[] }) {
    return (
        <Card>
            <CardHeader>
                <CardTitle>الصلاحيات الفعلية</CardTitle>
            </CardHeader>
            <CardContent>
                {items.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        لا يملك المستخدم أي صلاحية.
                    </p>
                ) : (
                    <ul className="divide-y">
                        {items.map((item) => (
                            <li
                                key={item.name}
                                className="flex flex-wrap items-center justify-between gap-2 py-2 text-sm"
                            >
                                <span>
                                    {item.group}: {item.label}
                                </span>
                                <span className="flex flex-wrap gap-1">
                                    {item.sources.map((source) => (
                                        <Badge
                                            key={`${source.type}-${source.label}`}
                                            variant={
                                                source.type === 'direct'
                                                    ? 'outline'
                                                    : 'secondary'
                                            }
                                        >
                                            {source.type === 'role'
                                                ? `دور: ${source.label}`
                                                : source.label}
                                        </Badge>
                                    ))}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </CardContent>
        </Card>
    );
}

export default function ShowUser(props: Props) {
    const { user, isSelf, canToggleExemption, status, generatedPassword } =
        props;
    const [confirming, setConfirming] = useState<ConfirmAction | null>(null);
    const [processing, setProcessing] = useState(false);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'الرئيسية', href: dashboard() },
        { title: 'المستخدمون', href: index() },
        { title: user.name, href: show(user.id) },
    ];

    const run = (action: ConfirmAction) => {
        const target = {
            deactivate: deactivate(user.id),
            resetPassword: resetPassword(user.id),
            resetTwoFactor: resetTwoFactor(user.id),
        }[action];

        router.visit(target, {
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

            <div className="max-w-3xl space-y-6 p-4">
                <PageHeader
                    title={user.name}
                    description={user.username}
                    actions={
                        <Badge
                            variant={user.is_active ? 'default' : 'secondary'}
                        >
                            {user.is_active ? 'مفعّل' : 'معطّل'}
                        </Badge>
                    }
                />

                {status && <AppAlert tone="success">{status}</AppAlert>}
                {generatedPassword && (
                    <GeneratedPassword password={generatedPassword} />
                )}

                <DetailsCard user={user} />

                <Card>
                    <CardHeader>
                        <CardTitle>إجراءات الحساب</CardTitle>
                    </CardHeader>
                    <CardContent className="flex flex-wrap gap-2">
                        {user.is_active ? (
                            <Button
                                variant="destructive"
                                disabled={isSelf}
                                onClick={() => setConfirming('deactivate')}
                            >
                                تعطيل
                            </Button>
                        ) : (
                            <Button
                                onClick={() =>
                                    router.visit(activate(user.id), {
                                        preserveScroll: true,
                                    })
                                }
                            >
                                تفعيل
                            </Button>
                        )}
                        <Button
                            variant="outline"
                            onClick={() => setConfirming('resetPassword')}
                        >
                            إعادة كلمة المرور
                        </Button>
                        <Button
                            variant="outline"
                            onClick={() => setConfirming('resetTwoFactor')}
                        >
                            إعادة التحقق الثنائي
                        </Button>
                        {canToggleExemption && (
                            <Button
                                variant="outline"
                                onClick={() =>
                                    router.visit(updateExemption(user.id), {
                                        data: {
                                            exempt: !user.two_factor_exempt,
                                        },
                                        preserveScroll: true,
                                    })
                                }
                            >
                                {user.two_factor_exempt
                                    ? 'إلغاء الإعفاء من التحقق الثنائي'
                                    : 'إعفاء من التحقق الثنائي'}
                            </Button>
                        )}
                    </CardContent>
                </Card>

                <AccessCard {...props} />
                <EffectiveCard items={props.effectivePermissions} />
            </div>

            {confirming && (
                <ConfirmDialog
                    open
                    onOpenChange={(open) => !open && setConfirming(null)}
                    onConfirm={() => run(confirming)}
                    title={CONFIRM_TEXT[confirming].title}
                    description={CONFIRM_TEXT[confirming].body}
                    destructive={confirming === 'deactivate'}
                    processing={processing}
                />
            )}
        </AppLayout>
    );
}
