import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { DateTimeText } from '@/components/date-time-text';
import { FormSection } from '@/components/form-field';
import { ListTable, Td, Th } from '@/components/list-table';
import { MobileList } from '@/components/mobile-list';
import { Button } from '@/components/ui/button';
import { useConfirm } from '@/hooks/use-confirm';
import { actionIcons } from '@/lib/action-icons';
import { approve } from '@/routes/martyrs/updates';
import { FamilyList } from './family-list';
import { RejectDialog } from './reject-dialog';
import type { Family, PendingUpdate } from './types';

type Change = PendingUpdate['changes'][number];

const shown = (value: string | null) => value || '—';

function Changes({ changes }: { changes: Change[] }) {
    if (changes.length === 0) {
        return <p className="text-sm">لم يتغير أي حقل من بيانات السجل.</p>;
    }

    return (
        <>
            <ListTable>
                <thead>
                    <tr>
                        <Th>الحقل</Th>
                        <Th>المحفوظ</Th>
                        <Th>المرسل</Th>
                    </tr>
                </thead>
                <tbody>
                    {changes.map((change) => (
                        <tr key={change.label}>
                            <Td>{change.label}</Td>
                            <Td className="text-muted-foreground">
                                {shown(change.before)}
                            </Td>
                            <Td className="font-medium">
                                {shown(change.after)}
                            </Td>
                        </tr>
                    ))}
                </tbody>
            </ListTable>
            <MobileList
                items={changes}
                className="flex flex-col gap-2"
                renderItem={(change) => (
                    <li key={change.label} className="rounded-md border p-3">
                        <p className="text-sm text-muted-foreground">
                            {change.label}
                        </p>
                        <p className="break-words line-through opacity-60">
                            {shown(change.before)}
                        </p>
                        <p className="font-medium break-words">
                            {shown(change.after)}
                        </p>
                    </li>
                )}
            />
        </>
    );
}

function Actions({ updateId }: { updateId: number }) {
    const confirm = useConfirm();
    const [rejecting, setRejecting] = useState(false);
    const form = useForm({});

    const onApprove = async () => {
        const confirmed = await confirm({
            title: 'اعتماد التحديث؟',
            description: 'تحل البيانات المرسلة محل المحفوظة في السجل.',
            confirmLabel: 'تأكيد الاعتماد',
            confirmIcon: actionIcons.confirm,
        });

        if (confirmed) {
            form.post(approve.url(updateId), { preserveScroll: true });
        }
    };

    return (
        <div className="flex flex-wrap gap-2">
            <Button
                type="button"
                className="min-h-11"
                icon={actionIcons.confirm}
                loading={form.processing}
                onClick={onApprove}
            >
                اعتماد
            </Button>
            <Button
                type="button"
                variant="soft-destructive"
                className="min-h-11"
                icon={actionIcons.reject}
                disabled={form.processing}
                onClick={() => setRejecting(true)}
            >
                رفض التحديث
            </Button>
            <RejectDialog
                updateId={updateId}
                open={rejecting}
                onOpenChange={setRejecting}
            />
        </div>
    );
}

function FamilyComparison({
    pending,
    stored,
}: {
    pending: PendingUpdate;
    stored: Family;
}) {
    if (!pending.family_changed) {
        return (
            <p className="text-sm text-muted-foreground">
                لم تتغير بيانات الأسرة.
            </p>
        );
    }

    return (
        <div className="grid gap-4 md:grid-cols-2">
            <div className="grid content-start gap-2">
                <h3 className="text-sm font-bold">الأسرة المحفوظة</h3>
                <FamilyList family={stored} />
            </div>
            <div className="grid content-start gap-2">
                <h3 className="text-sm font-bold">الأسرة المرسلة</h3>
                <FamilyList family={pending} />
            </div>
        </div>
    );
}

/** The sent update beside the stored record, with the decision under it. */
export function PendingReview({
    pending,
    stored,
    canDecide,
}: {
    pending: PendingUpdate;
    stored: Family;
    canDecide: boolean;
}) {
    return (
        <FormSection title="تحديث بانتظار المراجعة">
            <p className="text-sm text-muted-foreground">
                أُرسل في <DateTimeText value={pending.submitted_at} />
            </p>
            <Changes changes={pending.changes} />
            <FamilyComparison pending={pending} stored={stored} />
            {canDecide && <Actions updateId={pending.id} />}
        </FormSection>
    );
}
