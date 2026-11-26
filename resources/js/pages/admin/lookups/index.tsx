import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { ActionIcon } from '@/components/action-icon';
import { AppAlert } from '@/components/app-alert';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { EmptyState } from '@/components/empty-state';
import { FormDialog } from '@/components/form-dialog';
import { FormField } from '@/components/form-field';
import { LookupTabs } from '@/components/lookup-tabs';
import type { LookupTab } from '@/components/lookup-tabs';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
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
import { actionIcons } from '@/lib/action-icons';
import { destroy, index, store, update } from '@/routes/admin/lookups';
import { index as aliasesIndex } from '@/routes/admin/lookups/aliases';
import type { BreadcrumbItem } from '@/types';

type Option = { id: number; name: string };
type Row = {
    id: number;
    name: string;
    is_active: boolean;
    parent_id: number | null;
};

type Props = {
    type: string;
    types: LookupTab[];
    search: string;
    rows: Row[];
    pagination: { current: number; last: number; total: number };
    parents: Option[];
    parentLabel: string | null;
};

type Editing = { mode: 'create' } | { mode: 'edit'; row: Row };

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'الجداول المرجعية', href: index() },
];

export default function LookupsIndex(props: Props) {
    const { type, types, rows, parents, pagination } = props;
    const { errors } = usePage().props;
    const [editing, setEditing] = useState<Editing | null>(null);
    const [toDelete, setToDelete] = useState<Row | null>(null);
    const [search, setSearch] = useState(props.search);
    const { busy, handlers } = useBusy();
    const removal = useBusy();
    const parentNames = new Map(
        parents.map((parent) => [parent.id, parent.name]),
    );

    const go = (query: Record<string, string | number>) =>
        router.get(
            index.url(),
            { type, ...query },
            { preserveState: true, ...handlers },
        );

    const remove = () => {
        if (!toDelete) {
            return;
        }

        router.delete(destroy.url({ type, id: toDelete.id }), {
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
            <Head title="الجداول المرجعية" />
            <PageContainer>
                <PageHeader
                    title="الجداول المرجعية"
                    description="التعطيل يُخفي القيمة من القوائم الجديدة ويُبقيها في البيانات القديمة. لا تُحذف قيمة مرتبطة بأشخاص أو أدوار."
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link
                                    href={aliasesIndex.url({ query: { type } })}
                                >
                                    <ActionIcon name="aliases" />
                                    الأسماء البديلة
                                </Link>
                            </Button>
                            <Button
                                icon={actionIcons.add}
                                onClick={() => setEditing({ mode: 'create' })}
                            >
                                إضافة
                            </Button>
                        </>
                    }
                />

                <LookupTabs
                    tabs={types}
                    active={type}
                    hrefFor={(value) => index.url({ query: { type: value } })}
                />

                {errors.lookup && (
                    <AppAlert tone="error">{errors.lookup}</AppAlert>
                )}

                <form
                    className="flex gap-2"
                    onSubmit={(event: FormEvent) => {
                        event.preventDefault();
                        go({ search });
                    }}
                >
                    <Input
                        value={search}
                        placeholder="بحث بالاسم"
                        aria-label="بحث بالاسم"
                        maxLength={100}
                        onChange={(event) => setSearch(event.target.value)}
                    />
                    <Button
                        type="submit"
                        variant="secondary"
                        icon={actionIcons.search}
                        loading={busy}
                    >
                        بحث
                    </Button>
                </form>

                {rows.length === 0 ? (
                    <EmptyState
                        title="لا توجد قيم مطابقة"
                        action={
                            <Button
                                variant="secondary"
                                icon={actionIcons.add}
                                onClick={() => setEditing({ mode: 'create' })}
                            >
                                إضافة
                            </Button>
                        }
                    />
                ) : (
                    <div className="overflow-x-auto rounded-xl border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>الاسم</TableHead>
                                    {props.parentLabel && (
                                        <TableHead>{props.parentLabel}</TableHead>
                                    )}
                                    <TableHead>الحالة</TableHead>
                                    <TableHead className="w-28" />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rows.map((row) => (
                                    <TableRow key={row.id}>
                                        <TableCell>{row.name}</TableCell>
                                        {props.parentLabel && (
                                            <TableCell>
                                                {parentNames.get(
                                                    row.parent_id ?? 0,
                                                ) ?? '—'}
                                            </TableCell>
                                        )}
                                        <TableCell>
                                            <Badge
                                                variant={
                                                    row.is_active
                                                        ? 'default'
                                                        : 'secondary'
                                                }
                                            >
                                                {row.is_active ? 'فعّال' : 'معطّل'}
                                            </Badge>
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex gap-1">
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    className="size-11 md:size-9"
                                                    icon={actionIcons.edit}
                                                    aria-label={`تعديل ${row.name}`}
                                                    onClick={() =>
                                                        setEditing({
                                                            mode: 'edit',
                                                            row,
                                                        })
                                                    }
                                                />
                                                <Button
                                                    variant="soft-destructive"
                                                    size="icon"
                                                    icon={actionIcons.delete}
                                                    aria-label={`حذف ${row.name}`}
                                                    onClick={() => setToDelete(row)}
                                                />
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}

                <div className="flex items-center justify-between text-sm text-muted-foreground tabular-nums">
                    <span>الإجمالي: {pagination.total}</span>
                    <div className="flex items-center gap-2">
                        <Button
                            variant="outline"
                            icon={actionIcons.back}
                            disabled={pagination.current <= 1}
                            onClick={() =>
                                go({ search, page: pagination.current - 1 })
                            }
                        >
                            السابق
                        </Button>
                        <span>
                            {pagination.current} / {pagination.last}
                        </span>
                        <Button
                            variant="outline"
                            icon={actionIcons.next}
                            disabled={pagination.current >= pagination.last}
                            onClick={() =>
                                go({ search, page: pagination.current + 1 })
                            }
                        >
                            التالي
                        </Button>
                    </div>
                </div>
            </PageContainer>

            {editing && (
                <LookupDialog
                    key={editing.mode === 'edit' ? editing.row.id : 'new'}
                    editing={editing}
                    type={type}
                    parents={parents}
                    parentLabel={props.parentLabel}
                    onClose={() => setEditing(null)}
                />
            )}

            <ConfirmDialog
                open={toDelete !== null}
                onOpenChange={(open) => !open && setToDelete(null)}
                onConfirm={remove}
                processing={removal.busy}
                title="حذف القيمة"
                description={`ستُحذف «${toDelete?.name ?? ''}» مع أسمائها البديلة. إن كانت مرتبطة بأشخاص فسيُرفض الحذف.`}
                confirmLabel="حذف"
                destructive
            />
        </AppLayout>
    );
}

type DialogProps = {
    editing: Editing;
    type: string;
    parents: Option[];
    parentLabel: string | null;
    onClose: () => void;
};

function LookupDialog({
    editing,
    type,
    parents,
    parentLabel,
    onClose,
}: DialogProps) {
    const { errors } = usePage().props;
    const row = editing.mode === 'edit' ? editing.row : null;
    const [name, setName] = useState(row?.name ?? '');
    const [isActive, setIsActive] = useState(row?.is_active ?? true);
    const [parentId, setParentId] = useState(
        row?.parent_id ?? parents[0]?.id ?? 0,
    );
    const [processing, setProcessing] = useState(false);

    const submit = () => {
        const options = {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: onClose,
        };

        if (row) {
            router.put(
                update.url({ type, id: row.id }),
                { name, is_active: isActive },
                options,
            );

            return;
        }

        router.post(
            store.url({ type }),
            {
                name,
                is_active: isActive,
                ...(parentLabel ? { parent_id: parentId } : {}),
            },
            options,
        );
    };

    return (
        <FormDialog
            open
            onOpenChange={(open) => !open && onClose()}
            title={row ? 'تعديل قيمة' : 'إضافة قيمة'}
            description="لا يُقبل اسمان متطابقان بعد التوحيد تحت الأب نفسه."
            processing={processing}
            onSubmit={(event) => {
                event.preventDefault();
                submit();
            }}
        >
            {parentLabel && !row && (
                <FormField
                    label={parentLabel}
                    htmlFor="lookup-parent"
                    error={errors.parent_id}
                >
                    <select
                        id="lookup-parent"
                        className="h-9 rounded-md border bg-background px-3 text-sm"
                        value={parentId}
                        onChange={(event) =>
                            setParentId(Number(event.target.value))
                        }
                    >
                        {parents.map((parent) => (
                            <option key={parent.id} value={parent.id}>
                                {parent.name}
                            </option>
                        ))}
                    </select>
                </FormField>
            )}
            <FormField
                label="الاسم"
                htmlFor="lookup-name"
                error={errors.name}
                required
            >
                <Input
                    id="lookup-name"
                    value={name}
                    onChange={(event) => setName(event.target.value)}
                />
            </FormField>
            <label className="flex items-center gap-2 text-sm">
                <Checkbox
                    checked={isActive}
                    onCheckedChange={(on) => setIsActive(on === true)}
                />
                فعّال
            </label>
        </FormDialog>
    );
}
