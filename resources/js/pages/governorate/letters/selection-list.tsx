import { ActionIcon } from '@/components/action-icon';
import { ListTable, Td, Th } from '@/components/list-table';
import { LtrText } from '@/components/ltr-text';
import { MobileList } from '@/components/mobile-list';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { formatDate } from '@/lib/format';
import type { SendableRequest } from './types';

type ListProps = {
    rows: SendableRequest[];
    chosenIds: Set<number>;
    onToggle: (row: SendableRequest, checked: boolean) => void;
    onTogglePage: (checked: boolean) => void;
};

/** One page of the requests that may still be sent: a table on a wide screen, cards on a narrow one. */
export function SelectionList({
    rows,
    chosenIds,
    onToggle,
    onTogglePage,
}: ListProps) {
    const allChosen =
        rows.length > 0 && rows.every((row) => chosenIds.has(row.id));

    return (
        <>
            <ListTable>
                <thead>
                    <tr>
                        <Th className="w-12">
                            <Checkbox
                                aria-label="تحديد كل طلبات الصفحة"
                                checked={allChosen}
                                onCheckedChange={(value) =>
                                    onTogglePage(value === true)
                                }
                            />
                        </Th>
                        <Th className="min-w-56">الاسم</Th>
                        <Th>الهاتف</Th>
                        <Th>عدد أفراد الأسرة</Th>
                        <Th>تاريخ الطلب</Th>
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row) => (
                        <tr key={row.id} className="border-t">
                            <Td>
                                <Checkbox
                                    aria-label={`تحديد ${row.full_name}`}
                                    checked={chosenIds.has(row.id)}
                                    onCheckedChange={(value) =>
                                        onToggle(row, value === true)
                                    }
                                />
                            </Td>
                            <Td>{row.full_name}</Td>
                            <Td>
                                {row.phone ? (
                                    <LtrText>{row.phone}</LtrText>
                                ) : (
                                    '—'
                                )}
                            </Td>
                            <Td>
                                <LtrText>{String(row.family_size)}</LtrText>
                            </Td>
                            <Td>
                                <LtrText>{formatDate(row.created_at)}</LtrText>
                            </Td>
                        </tr>
                    ))}
                </tbody>
            </ListTable>
            <MobileList
                items={rows}
                renderItem={(row) => (
                    <li
                        key={row.id}
                        className="flex items-start gap-3 rounded-xl border p-4"
                    >
                        <Checkbox
                            className="mt-1 size-6"
                            aria-label={`تحديد ${row.full_name}`}
                            checked={chosenIds.has(row.id)}
                            onCheckedChange={(value) =>
                                onToggle(row, value === true)
                            }
                        />
                        <div className="flex flex-col gap-1">
                            <span className="font-bold">{row.full_name}</span>
                            <span className="text-sm text-muted-foreground">
                                عدد أفراد الأسرة:{' '}
                                <LtrText>{String(row.family_size)}</LtrText>
                            </span>
                        </div>
                    </li>
                )}
                className="flex flex-col gap-3"
            />
        </>
    );
}

type ChosenProps = {
    chosen: SendableRequest[];
    onRemove: (id: number) => void;
};

/** What is chosen so far, across pages and searches, each with a way to take it back. */
export function ChosenList({ chosen, onRemove }: ChosenProps) {
    if (chosen.length === 0) {
        return null;
    }

    return (
        <section aria-label="الطلبات المختارة" className="flex flex-col gap-2">
            <h2 className="text-sm font-bold">
                الطلبات المختارة ({chosen.length})
            </h2>
            <ul className="flex flex-wrap gap-2">
                {chosen.map((row) => (
                    <li
                        key={row.id}
                        className="flex items-center gap-1 rounded-full border ps-3 text-sm"
                    >
                        {row.full_name}
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label={`إلغاء اختيار ${row.full_name}`}
                            onClick={() => onRemove(row.id)}
                        >
                            <ActionIcon name="cancel" />
                        </Button>
                    </li>
                ))}
            </ul>
        </section>
    );
}
