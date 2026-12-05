import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { FormDialog } from '@/components/form-dialog';
import { FormField } from '@/components/form-field';
import { OptionSelect } from '@/components/option-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useBusy } from '@/hooks/use-busy';
import { actionIcons } from '@/lib/action-icons';
import { FIELD_LIMITS } from '@/lib/field-limits';
import { toOptions, toSelectValue } from '@/lib/select-value';
import { destroy, store } from '@/routes/persons/roles';
import type { PageErrors } from '@/types/ui';

export type PersonRole = {
    id: number;
    title: string | null;
    source: string;
    org_task: string | null;
    committee: string | null;
};

export type CommitteeOption = { id: number; name: string };

type Props = {
    personId: number;
    roles: PersonRole[];
    committees: CommitteeOption[];
    canManage: boolean;
};

type AddProps = {
    personId: number;
    committees: CommitteeOption[];
    open: boolean;
    onClose: () => void;
};

function AddRoleDialog({ personId, committees, open, onClose }: AddProps) {
    const { errors } = usePage<{ errors: PageErrors }>().props;
    const [title, setTitle] = useState('');
    const [committee, setCommittee] = useState('');
    // The page's errors outlive the dialog, so they show only for a submit made since it last opened.
    const [submitted, setSubmitted] = useState(false);
    const { busy, handlers } = useBusy();

    const close = () => {
        setTitle('');
        setCommittee('');
        setSubmitted(false);
        onClose();
    };
    const shown = (field: string) => (submitted ? errors[field] : undefined);

    const submit = () => {
        setSubmitted(true);
        router.post(
            store.url(personId),
            { title, committee_id: committee === '' ? null : committee },
            {
                ...handlers,
                preserveScroll: true,
                onSuccess: close,
            },
        );
    };

    return (
        <FormDialog
            open={open}
            onOpenChange={(next) => !next && close()}
            title="إضافة دور"
            description="يُسجَّل الدور بمصدر «يدوي» ولا يتكرر لنفس الشخص."
            processing={busy}
            onSubmit={(event) => {
                event.preventDefault();
                submit();
            }}
        >
            <FormField
                label="المسمى التنظيمي"
                htmlFor="role-title"
                error={shown('title')}
                required
            >
                <Input
                    id="role-title"
                    value={title}
                    onChange={(event) => setTitle(event.target.value)}
                    maxLength={FIELD_LIMITS.roleTitle}
                    className="min-h-11"
                />
            </FormField>
            <FormField
                label="اللجنة"
                htmlFor="role-committee"
                error={shown('committee_id')}
            >
                <OptionSelect
                    id="role-committee"
                    label="اللجنة"
                    value={toSelectValue(committee)}
                    onValueChange={setCommittee}
                    options={toOptions(committees)}
                    emptyLabel="بدون لجنة"
                    searchable
                />
            </FormField>
        </FormDialog>
    );
}

function RoleRow({
    role,
    canManage,
    onRemove,
}: {
    role: PersonRole;
    canManage: boolean;
    onRemove: (role: PersonRole) => void;
}) {
    return (
        <li className="flex flex-wrap items-center gap-x-4 gap-y-2 p-3">
            <span className="font-medium">{role.title || '—'}</span>
            {role.org_task && <span>{role.org_task}</span>}
            {role.committee && <span>{role.committee}</span>}
            <Badge variant="secondary">{role.source}</Badge>
            {canManage && (
                <Button
                    type="button"
                    variant="soft-destructive"
                    className="min-h-11 sm:ms-auto"
                    icon={actionIcons.delete}
                    aria-label={`حذف الدور ${role.title || role.committee || ''}`.trim()}
                    onClick={() => onRemove(role)}
                >
                    حذف
                </Button>
            )}
        </li>
    );
}

/** The organisational roles of a person; adding and removing one needs `persons.update`. */
export function RolesTab({ personId, roles, committees, canManage }: Props) {
    const [adding, setAdding] = useState(false);
    const [removing, setRemoving] = useState<PersonRole | null>(null);
    // The role stays set after the dialog closes, so its name does not blank while the dialog fades out.
    const [confirming, setConfirming] = useState(false);
    const removal = useBusy();
    const named = removing;

    const confirmRemove = () =>
        removing &&
        router.delete(destroy.url({ person: personId, role: removing.id }), {
            ...removal.handlers,
            preserveScroll: true,
            onSuccess: () => setConfirming(false),
        });

    return (
        <div className="flex flex-col gap-3">
            {canManage && (
                <Button
                    type="button"
                    className="min-h-11 self-start"
                    icon={actionIcons.add}
                    onClick={() => setAdding(true)}
                >
                    إضافة دور
                </Button>
            )}
            {roles.length === 0 ? (
                <p className="text-muted-foreground">لا توجد أدوار تنظيمية.</p>
            ) : (
                <ul className="divide-y rounded-md border">
                    {roles.map((role) => (
                        <RoleRow
                            key={role.id}
                            role={role}
                            canManage={canManage}
                            onRemove={(role) => {
                                setRemoving(role);
                                setConfirming(true);
                            }}
                        />
                    ))}
                </ul>
            )}
            {canManage && (
                <AddRoleDialog
                    personId={personId}
                    committees={committees}
                    open={adding}
                    onClose={() => setAdding(false)}
                />
            )}
            <ConfirmDialog
                open={confirming}
                onOpenChange={setConfirming}
                onConfirm={confirmRemove}
                processing={removal.busy}
                title="حذف الدور التنظيمي"
                description={`سيُحذف دور «${named?.title || named?.committee || ''}» من هذا الشخص، ويظهر الحذف في سجل التعديلات.`}
                confirmLabel="حذف"
                destructive
            />
        </div>
    );
}
