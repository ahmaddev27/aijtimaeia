import { EmptyState } from '@/components/empty-state';
import { ListTable, Td, Th } from '@/components/list-table';
import { LtrText } from '@/components/ltr-text';
import { MobileList } from '@/components/mobile-list';
import { Button } from '@/components/ui/button';
import { actionIcons } from '@/lib/action-icons';
import type { OverviewRow } from './types';
import { UsageBar } from './usage-bar';

type Props = {
    rows: OverviewRow[];
    isViewing: (row: OverviewRow) => boolean;
    onGenerate: (row: OverviewRow) => void;
    onView: (row: OverviewRow) => void;
};

type ActionsProps = Omit<Props, 'rows'> & { row: OverviewRow };

function Actions({ row, isViewing, onGenerate, onView }: ActionsProps) {
    return (
        <span className="inline-flex flex-wrap gap-2">
            <Button
                type="button"
                size="sm"
                icon={actionIcons.ticket}
                disabled={row.allowance === 0}
                onClick={() => onGenerate(row)}
            >
                توليد تذاكر
            </Button>
            <Button
                type="button"
                size="sm"
                variant="outline"
                icon={actionIcons.view}
                loading={isViewing(row)}
                onClick={() => onView(row)}
            >
                التذاكر
            </Button>
        </span>
    );
}

function Count({ label, value }: { label: string; value: number }) {
    return (
        <span>
            {label} <LtrText>{String(value)}</LtrText>
        </span>
    );
}

function SummaryCard({ row, ...actions }: ActionsProps) {
    return (
        <li className="space-y-3 rounded-xl border bg-card p-4">
            <p className="font-bold">{row.name}</p>
            <UsageBar used={row.used} generated={row.generated} />
            <div className="flex flex-wrap gap-x-4 gap-y-1 text-sm text-muted-foreground">
                <Count label="فعّالة" value={row.active} />
                <Count label="منتهية" value={row.expired} />
                <Count label="ملغاة" value={row.revoked} />
            </div>
            <Actions row={row} {...actions} />
        </li>
    );
}

/** One line per governorate: what it was given this month and how much of it has been used. */
export function Summary({ rows, ...actions }: Props) {
    if (rows.length === 0) {
        return <EmptyState title="لا توجد محافظات" />;
    }

    return (
        <>
            <ListTable>
                <thead>
                    <tr>
                        <Th>المحافظة</Th>
                        <Th className="w-56">الاستعمال</Th>
                        <Th>فعّالة</Th>
                        <Th>منتهية</Th>
                        <Th>ملغاة</Th>
                        <Th>إجراء</Th>
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row) => (
                        <tr key={row.id} className="border-t">
                            <Td className="font-medium">{row.name}</Td>
                            <Td>
                                <UsageBar
                                    used={row.used}
                                    generated={row.generated}
                                />
                            </Td>
                            <Td>
                                <LtrText>{String(row.active)}</LtrText>
                            </Td>
                            <Td>
                                <LtrText>{String(row.expired)}</LtrText>
                            </Td>
                            <Td>
                                <LtrText>{String(row.revoked)}</LtrText>
                            </Td>
                            <Td>
                                <Actions row={row} {...actions} />
                            </Td>
                        </tr>
                    ))}
                </tbody>
            </ListTable>
            <MobileList
                items={rows}
                renderItem={(row) => (
                    <SummaryCard key={row.id} row={row} {...actions} />
                )}
                className="flex flex-col gap-3"
            />
        </>
    );
}
