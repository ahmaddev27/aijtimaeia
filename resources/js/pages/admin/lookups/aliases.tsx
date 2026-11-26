import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ActionIcon } from '@/components/action-icon';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { EmptyState } from '@/components/empty-state';
import { FormDialog } from '@/components/form-dialog';
import { FormField } from '@/components/form-field';
import { LookupTabs } from '@/components/lookup-tabs';
import type { LookupTab } from '@/components/lookup-tabs';
import { LtrText } from '@/components/ltr-text';
import { OptionSelect } from '@/components/option-select';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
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
import { useDialogExit } from '@/hooks/use-dialog-exit';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { toOptions, toSelectValue } from '@/lib/select-value';
import { index as lookupsIndex } from '@/routes/admin/lookups';
import { apply, destroy, index, store } from '@/routes/admin/lookups/aliases';
import type { BreadcrumbItem } from '@/types';

type Option = { id: number; name: string };
type AliasRow = {
    id: number;
    alias: string;
    scope_id: number;
    target_id: number;
};
type Result = { applied: number; finished_at: string };

type Props = {
    type: string;
    types: LookupTab[];
    search: string;
    rows: AliasRow[];
    pagination: { current: number; last: number; total: number };
    targets: Option[];
    scopes: Option[];
    scopeLabel: string | null;
    results: Record<string, Result>;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'الجداول المرجعية', href: lookupsIndex() },
    { title: 'الأسماء البديلة', href: index() },
];

export default function LookupAliases(props: Props) {
    const { type, targets, scopes, rows, results } = props;
    const [creating, setCreating] = useState(false);
    const [toDelete, setToDelete] = useState<AliasRow | null>(null);
    const createExit = useDialogExit(creating || null);
    const deleteExit = useDialogExit(toDelete);
    const removal = useBusy();
    const [applyingId, setApplyingId] = useState<number | null>(null);
    const targetNames = new Map(
        targets.map((option) => [option.id, option.name]),
    );
    const scopeNames = new Map(
        scopes.map((option) => [option.id, option.name]),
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
            <Head title="الأسماء البديلة" />
            <PageContainer>
                <PageHeader
                    title="الأسماء البديلة"
                    description="تُربط الكتابة البديلة بقيمة واحدة فقط ضمن النوع والنطاق، ويُطبَّق الربط على الأشخاص في الخلفية."
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link
                                    href={lookupsIndex.url({ query: { type } })}
                                >
                                    <ActionIcon name="lookups" />
                                    الجداول المرجعية
                                </Link>
                            </Button>
                            <Button
                                icon={actionIcons.add}
                                onClick={() => setCreating(true)}
                            >
                                إضافة اسم بديل
                            </Button>
                        </>
                    }
                />

                <LookupTabs
                    tabs={props.types}
                    active={type}
                    hrefFor={(value) => index.url({ query: { type: value } })}
                />

                {rows.length === 0 ? (
                    <EmptyState
                        title="لا توجد أسماء بديلة"
                        action={
                            <Button
                                variant="secondary"
                                icon={actionIcons.add}
                                onClick={() => setCreating(true)}
                            >
                                إضافة اسم بديل
                            </Button>
                        }
                    />
                ) : (
                    <div className="overflow-x-auto rounded-xl border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>الكتابة البديلة</TableHead>
                                    {props.scopeLabel && (
                                        <TableHead>{props.scopeLabel}</TableHead>
                                    )}
                                    <TableHead>القيمة الهدف</TableHead>
                                    <TableHead>آخر تطبيق</TableHead>
                                    <TableHead className="w-28" />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rows.map((row) => (
                                    <TableRow key={row.id}>
                                        <TableCell>{row.alias}</TableCell>
                                        {props.scopeLabel && (
                                            <TableCell>
                                                {row.scope_id === 0
                                                    ? 'عام'
                                                    : (scopeNames.get(
                                                          row.scope_id,
                                                      ) ?? '—')}
                                            </TableCell>
                                        )}
                                        <TableCell>
                                            {targetNames.get(row.target_id) ?? '—'}
                                        </TableCell>
                                        <TableCell className="tabular-nums">
                                            {results[row.id]
                                                ? `${results[row.id].applied} شخص`
                                                : 'بانتظار التطبيق'}
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex gap-1">
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    icon={actionIcons.apply}
                                                    aria-label={`تطبيق الربط ${row.alias}`}
                                                    loading={applyingId === row.id}
                                                    onClick={() =>
                                                        router.post(
                                                            apply.url(row.id),
                                                            {},
                                                            {
                                                                preserveScroll: true,
                                                                onStart: () =>
                                                                    setApplyingId(
                                                                        row.id,
                                                                    ),
                                                                onFinish: () =>
                                                                    setApplyingId(
                                                                        null,
                                                                    ),
                                                            },
                                                        )
                                                    }
                                                />
                                                <Button
                                                    variant="soft-destructive"
                                                    size="icon"
                                                    icon={actionIcons.delete}
                                                    aria-label={`حذف ${row.alias}`}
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
                <p className="text-sm text-muted-foreground tabular-nums">
                    الإجمالي: <LtrText>{props.pagination.total}</LtrText>
                </p>
            </PageContainer>

            {createExit.value && (
                <AliasDialog
                    key={createExit.session}
                    open={createExit.open}
                    type={type}
                    targets={targets}
                    scopes={scopes}
                    scopeLabel={props.scopeLabel}
                    onClose={() => setCreating(false)}
                />
            )}

            <ConfirmDialog
                open={deleteExit.open}
                onOpenChange={(open) => !open && setToDelete(null)}
                onConfirm={remove}
                processing={removal.busy}
                title="حذف الاسم البديل"
                description={`سيُحذف «${deleteExit.value?.alias ?? ''}». لا يتراجع ذلك عن ربط الأشخاص الذين طُبّق عليهم.`}
                confirmLabel="حذف"
                destructive
            />
        </AppLayout>
    );
}

type DialogProps = {
    open: boolean;
    type: string;
    targets: Option[];
    scopes: Option[];
    scopeLabel: string | null;
    onClose: () => void;
};

function AliasDialog({
    open,
    type,
    targets,
    scopes,
    scopeLabel,
    onClose,
}: DialogProps) {
    const { errors } = usePage().props;
    const [alias, setAlias] = useState('');
    const [scopeId, setScopeId] = useState(0);
    const [targetId, setTargetId] = useState(targets[0]?.id ?? 0);
    const [processing, setProcessing] = useState(false);

    const submit = () =>
        router.post(
            store.url(),
            { type, scope_id: scopeId, alias, target_id: targetId },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: onClose,
            },
        );

    return (
        <FormDialog
            open={open}
            onOpenChange={(next) => !next && onClose()}
            title="إضافة اسم بديل"
            description="بعد الحفظ يبدأ تطبيق الربط على الأشخاص في الخلفية."
            processing={processing}
            onSubmit={(event) => {
                event.preventDefault();
                submit();
            }}
        >
            <FormField
                label="الكتابة البديلة"
                htmlFor="alias-text"
                error={errors.alias}
                required
            >
                <Input
                    id="alias-text"
                    value={alias}
                    maxLength={190}
                    onChange={(event) => setAlias(event.target.value)}
                />
            </FormField>
            {scopeLabel && (
                <FormField
                    label={`النطاق (${scopeLabel})`}
                    htmlFor="alias-scope"
                    error={errors.scope_id}
                >
                    <OptionSelect
                        id="alias-scope"
                        label="النطاق"
                        value={toSelectValue(scopeId)}
                        onValueChange={(next) => setScopeId(Number(next))}
                        options={[
                            { value: '0', label: 'عام' },
                            ...toOptions(scopes),
                        ]}
                        emptyLabel={null}
                    />
                </FormField>
            )}
            <FormField
                label="القيمة الهدف"
                htmlFor="alias-target"
                error={errors.target_id}
            >
                <OptionSelect
                    id="alias-target"
                    label="القيمة الهدف"
                    value={toSelectValue(targetId)}
                    onValueChange={(next) => setTargetId(Number(next))}
                    options={toOptions(targets)}
                    emptyLabel={null}
                />
            </FormField>
        </FormDialog>
    );
}
