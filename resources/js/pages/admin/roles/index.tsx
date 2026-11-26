import { Head, router, usePage } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { useMemo, useState } from 'react';
import { AppAlert } from '@/components/app-alert';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { EmptyState } from '@/components/empty-state';
import { FormDialog } from '@/components/form-dialog';
import { FormField } from '@/components/form-field';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useBusy } from '@/hooks/use-busy';
import AppLayout from '@/layouts/app-layout';
import { changedRoles, toggleSelection } from '@/lib/role-matrix';
import type { Selection } from '@/lib/role-matrix';
import { destroy, index, store, update } from '@/routes/roles';
import { update as updateMatrix } from '@/routes/roles/matrix';
import type { BreadcrumbItem } from '@/types';

type RoleRow = {
    id: number;
    label: string;
    built_in: boolean;
    locked: boolean;
    users_count: number;
    permissions: string[];
};

type Group = {
    key: string;
    label: string;
    permissions: { name: string; label: string }[];
};

type Props = { roles: RoleRow[]; groups: Group[] };

type NameDialog = { mode: 'create' } | { mode: 'rename'; role: RoleRow };

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'مصفوفة صلاحيات الأدوار', href: index() },
];

const toSelection = (roles: RoleRow[]): Selection =>
    Object.fromEntries(roles.map((role) => [role.id, role.permissions]));

export default function RolesIndex({ roles, groups }: Props) {
    const { errors } = usePage().props;
    const saved = useMemo(() => toSelection(roles), [roles]);
    const [edits, setEdits] = useState<Selection>({});
    const draft = useMemo(() => ({ ...saved, ...edits }), [saved, edits]);
    const [processing, setProcessing] = useState(false);
    const [nameDialog, setNameDialog] = useState<NameDialog | null>(null);
    const [toDelete, setToDelete] = useState<RoleRow | null>(null);
    const removal = useBusy();

    const changes = changedRoles(saved, draft);
    const dirty = Object.keys(changes).length > 0;

    const save = () =>
        router.put(
            updateMatrix.url(),
            { permissions: changes },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => setEdits({}),
            },
        );

    const remove = () => {
        if (!toDelete) {
            return;
        }

        router.delete(destroy.url(toDelete.id), {
            preserveScroll: true,
            onStart: removal.handlers.onStart,
            onFinish: () => {
                removal.handlers.onFinish();
                setToDelete(null);
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="مصفوفة صلاحيات الأدوار" />
            <PageContainer>
                <PageHeader
                    title="مصفوفة صلاحيات الأدوار"
                    description="الأدوار أعمدة والصلاحيات صفوف. تُطبَّق التغييرات على المستخدمين من طلبهم التالي."
                    actions={
                        <>
                            <Button
                                variant="secondary"
                                onClick={() =>
                                    setNameDialog({ mode: 'create' })
                                }
                            >
                                <Plus />
                                دور جديد
                            </Button>
                            <Button
                                onClick={save}
                                loading={processing}
                                disabled={!dirty}
                            >
                                حفظ التغييرات
                            </Button>
                        </>
                    }
                />

                {errors.role && <AppAlert tone="error">{errors.role}</AppAlert>}

                {roles.length === 0 ? (
                    <EmptyState
                        title="لا توجد أدوار بعد"
                        action={
                            <Button
                                variant="secondary"
                                onClick={() =>
                                    setNameDialog({ mode: 'create' })
                                }
                            >
                                <Plus />
                                دور جديد
                            </Button>
                        }
                    />
                ) : (
                    <div className="overflow-x-auto rounded-xl border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead className="min-w-48">
                                        الصلاحية
                                    </TableHead>
                                    {roles.map((role) => (
                                        <RoleHead
                                            key={role.id}
                                            role={role}
                                            onRename={() =>
                                                setNameDialog({
                                                    mode: 'rename',
                                                    role,
                                                })
                                            }
                                            onDelete={() => setToDelete(role)}
                                        />
                                    ))}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {groups.map((group) => (
                                    <GroupRows
                                        key={group.key}
                                        group={group}
                                        roles={roles}
                                        draft={draft}
                                        onToggle={(roleId, name, on) =>
                                            setEdits(
                                                changedRoles(
                                                    saved,
                                                    toggleSelection(
                                                        draft,
                                                        roleId,
                                                        name,
                                                        on,
                                                    ),
                                                ),
                                            )
                                        }
                                    />
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
            </PageContainer>

            {nameDialog && (
                <NameFormDialog
                    dialog={nameDialog}
                    onClose={() => setNameDialog(null)}
                />
            )}

            <ConfirmDialog
                open={toDelete !== null}
                onOpenChange={(open) => !open && setToDelete(null)}
                onConfirm={remove}
                processing={removal.busy}
                title="حذف الدور"
                description={`سيُحذف الدور «${toDelete?.label ?? ''}» نهائياً. لا يمكن حذف دور مُسند إلى مستخدمين.`}
                confirmLabel="حذف"
                destructive
            />
        </AppLayout>
    );
}

type RoleHeadProps = {
    role: RoleRow;
    onRename: () => void;
    onDelete: () => void;
};

function RoleHead({ role, onRename, onDelete }: RoleHeadProps) {
    return (
        <TableHead className="min-w-32 text-center align-top">
            <div className="flex flex-col items-center gap-1 py-1">
                <span className="font-semibold">{role.label}</span>
                <span className="text-xs font-normal text-muted-foreground">
                    {role.users_count} مستخدم
                </span>
                {!role.built_in && (
                    <div className="flex gap-1">
                        <Button
                            variant="ghost"
                            size="icon"
                            className="size-11 md:size-9"
                            aria-label={`إعادة تسمية ${role.label}`}
                            onClick={onRename}
                        >
                            <Pencil />
                        </Button>
                        <Button
                            variant="ghost"
                            size="icon"
                            className="size-11 md:size-9"
                            aria-label={`حذف ${role.label}`}
                            onClick={onDelete}
                        >
                            <Trash2 />
                        </Button>
                    </div>
                )}
            </div>
        </TableHead>
    );
}

type GroupRowsProps = {
    group: Group;
    roles: RoleRow[];
    draft: Selection;
    onToggle: (roleId: number, name: string, on: boolean) => void;
};

function GroupRows({ group, roles, draft, onToggle }: GroupRowsProps) {
    return (
        <>
            <TableRow className="bg-muted/50 hover:bg-muted/50">
                <TableCell colSpan={roles.length + 1} className="font-semibold">
                    {group.label}
                </TableCell>
            </TableRow>
            {group.permissions.map((permission) => (
                <TableRow key={permission.name}>
                    <TableCell>{permission.label}</TableCell>
                    {roles.map((role) => (
                        <TableCell key={role.id} className="text-center">
                            <label className="mx-auto flex size-11 cursor-pointer items-center justify-center">
                                <Checkbox
                                    checked={(draft[role.id] ?? []).includes(
                                        permission.name,
                                    )}
                                    disabled={role.locked}
                                    aria-label={`${permission.label} — ${role.label}`}
                                    onCheckedChange={(on) =>
                                        onToggle(
                                            role.id,
                                            permission.name,
                                            on === true,
                                        )
                                    }
                                />
                            </label>
                        </TableCell>
                    ))}
                </TableRow>
            ))}
        </>
    );
}

function NameFormDialog({
    dialog,
    onClose,
}: {
    dialog: NameDialog;
    onClose: () => void;
}) {
    const { errors } = usePage().props;
    const [name, setName] = useState(
        dialog.mode === 'rename' ? dialog.role.label : '',
    );
    const [processing, setProcessing] = useState(false);

    const submit = () => {
        const options = {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: onClose,
        };

        if (dialog.mode === 'create') {
            router.post(store.url(), { name }, options);
        } else {
            router.put(update.url(dialog.role.id), { name }, options);
        }
    };

    return (
        <FormDialog
            open
            onOpenChange={(open) => !open && onClose()}
            title={
                dialog.mode === 'rename' ? 'إعادة تسمية الدور' : 'دور جديد'
            }
            description="اسم الدور يظهر في المصفوفة وعند إسناده للمستخدمين."
            processing={processing}
            submitDisabled={!name.trim()}
            onSubmit={(event) => {
                event.preventDefault();
                submit();
            }}
        >
            <FormField
                label="اسم الدور"
                htmlFor="role-name"
                error={errors.name}
            >
                <Input
                    id="role-name"
                    value={name}
                    maxLength={60}
                    onChange={(event) => setName(event.target.value)}
                />
            </FormField>
        </FormDialog>
    );
}
