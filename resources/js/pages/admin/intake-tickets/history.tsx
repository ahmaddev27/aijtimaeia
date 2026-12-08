import { EmptyState } from '@/components/empty-state';
import { ListTable, Td, Th } from '@/components/list-table';
import { LtrText } from '@/components/ltr-text';
import { MobileList } from '@/components/mobile-list';
import { Button } from '@/components/ui/button';
import { actionIcons } from '@/lib/action-icons';
import type { BatchRow } from './types';

type Props = {
    batches: BatchRow[];
    isViewing: (batch: BatchRow) => boolean;
    onView: (batch: BatchRow) => void;
};

type ViewProps = Pick<Props, 'isViewing' | 'onView'> & { batch: BatchRow };

function ViewButton({ batch, isViewing, onView }: ViewProps) {
    return (
        <Button
            type="button"
            size="sm"
            variant="outline"
            icon={actionIcons.view}
            loading={isViewing(batch)}
            onClick={() => onView(batch)}
        >
            عرض التذاكر
        </Button>
    );
}

function BatchCard({ batch, ...view }: ViewProps) {
    return (
        <li className="space-y-2 rounded-xl border bg-card p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="font-bold">{batch.governorate}</p>
                <LtrText>{batch.created_at}</LtrText>
            </div>
            <p className="text-sm">
                <LtrText>{String(batch.count)}</LtrText> تذكرة، المستعمل{' '}
                <LtrText>{String(batch.used)}</LtrText>، المتبقي{' '}
                <LtrText>{String(batch.remaining)}</LtrText>
            </p>
            <p className="text-sm text-muted-foreground">
                ولّدها: {batch.created_by ?? '—'}
            </p>
            <ViewButton batch={batch} {...view} />
        </li>
    );
}

/** The generations of the month, newest first: when, for whom, how many, and how much of each was used. */
export function History({ batches, ...view }: Props) {
    if (batches.length === 0) {
        return (
            <EmptyState
                title="لا يوجد توليد في هذا الشهر"
                description="اختر «توليد تذاكر» لمحافظة لتظهر الدفعة هنا."
            />
        );
    }

    return (
        <>
            <ListTable>
                <thead>
                    <tr>
                        <Th>التاريخ والوقت</Th>
                        <Th>المحافظة</Th>
                        <Th>العدد</Th>
                        <Th>المستعمل</Th>
                        <Th>المتبقي</Th>
                        <Th>ولّدها</Th>
                        <Th>إجراء</Th>
                    </tr>
                </thead>
                <tbody>
                    {batches.map((batch) => (
                        <tr key={batch.id} className="border-t">
                            <Td>
                                <LtrText>{batch.created_at}</LtrText>
                            </Td>
                            <Td className="font-medium">
                                {batch.governorate}
                            </Td>
                            <Td>
                                <LtrText>{String(batch.count)}</LtrText>
                            </Td>
                            <Td>
                                <LtrText>{String(batch.used)}</LtrText>
                            </Td>
                            <Td>
                                <LtrText>{String(batch.remaining)}</LtrText>
                            </Td>
                            <Td>{batch.created_by ?? '—'}</Td>
                            <Td>
                                <ViewButton batch={batch} {...view} />
                            </Td>
                        </tr>
                    ))}
                </tbody>
            </ListTable>
            <MobileList
                items={batches}
                renderItem={(batch) => (
                    <BatchCard key={batch.id} batch={batch} {...view} />
                )}
                className="flex flex-col gap-3"
            />
        </>
    );
}
