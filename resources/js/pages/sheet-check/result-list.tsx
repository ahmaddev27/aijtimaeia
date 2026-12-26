import { UserSearch } from 'lucide-react';
import { Fragment, useState } from 'react';
import { ListTable, Td, Th } from '@/components/list-table';
import { LtrText } from '@/components/ltr-text';
import { MobileList } from '@/components/mobile-list';
import { Button } from '@/components/ui/button';
import type {
    SheetCheckRow,
    SheetChoice,
    SheetChoices,
} from '@/lib/sheet-check';
import { CandidateChooser } from './candidate-chooser';
import {
    IdCell,
    NameCell,
    Notes,
    Receipts,
    StatusCell,
    timesOf,
} from './row-parts';

export type ChoiceProps = {
    choices: SheetChoices;
    disabled: boolean;
    onChoose: (row: number, choice: SheetChoice | null) => void;
};

type ItemProps = ChoiceProps & {
    row: SheetCheckRow;
    open: boolean;
    onToggle: (row: number) => void;
};

const HEADERS = [
    'السطر',
    'الاسم',
    'الهوية',
    'النتيجة',
    'المرات',
    'الاستلام',
    'ملاحظات',
];

const canChoose = (row: SheetCheckRow): boolean =>
    row.choice_token !== null && row.candidates.length > 0;

function chooseLabel(row: SheetCheckRow): string {
    if (row.choice !== null) {
        return 'غيّر الاختيار';
    }

    return row.status === 'review' ? 'اختر الشخص' : 'الأسماء القريبة';
}

function ChooseButton({ row, open, onToggle }: ItemProps) {
    if (!canChoose(row)) {
        return null;
    }

    return (
        <Button
            type="button"
            variant="outline"
            className="mt-1 min-h-11"
            icon={UserSearch}
            aria-expanded={open}
            aria-label={`${chooseLabel(row)}، السطر ${row.row}`}
            onClick={() => onToggle(row.row)}
        >
            {chooseLabel(row)}
        </Button>
    );
}

function Chooser({ row, choices, disabled, onChoose }: ItemProps) {
    return (
        <CandidateChooser
            row={row}
            choice={choices[row.row]}
            disabled={disabled}
            onChoose={onChoose}
        />
    );
}

function ResultRow(props: ItemProps) {
    const { row, open } = props;

    return (
        <Fragment>
            <tr className="border-t align-top">
                <Td>
                    <LtrText>{row.row}</LtrText>
                </Td>
                <Td>
                    <NameCell row={row} />
                </Td>
                <Td>
                    <IdCell row={row} />
                </Td>
                <Td>
                    <StatusCell row={row} />
                    <div>
                        <ChooseButton {...props} />
                    </div>
                </Td>
                <Td>
                    <LtrText>{timesOf(row)}</LtrText>
                </Td>
                <Td>
                    <Receipts row={row} />
                </Td>
                <Td>
                    <Notes row={row} />
                </Td>
            </tr>
            {open && canChoose(row) && (
                <tr>
                    <td colSpan={HEADERS.length} className="bg-muted/30 p-3">
                        <Chooser {...props} />
                    </td>
                </tr>
            )}
        </Fragment>
    );
}

function ResultCard(props: ItemProps) {
    const { row, open } = props;

    return (
        <li className="space-y-3 rounded-lg border bg-card p-4 text-card-foreground shadow">
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <NameCell row={row} />
                </div>
                <StatusCell row={row} />
            </div>
            <dl className="grid grid-cols-3 gap-2 text-sm">
                <div>
                    <dt className="text-xs text-muted-foreground">السطر</dt>
                    <dd>
                        <LtrText>{row.row}</LtrText>
                    </dd>
                </div>
                <div>
                    <dt className="text-xs text-muted-foreground">الهوية</dt>
                    <dd>
                        <IdCell row={row} />
                    </dd>
                </div>
                <div>
                    <dt className="text-xs text-muted-foreground">المرات</dt>
                    <dd>
                        <LtrText>{timesOf(row)}</LtrText>
                    </dd>
                </div>
            </dl>
            {row.receipts.length > 0 && <Receipts row={row} />}
            <Notes row={row} />
            <ChooseButton {...props} />
            {open && canChoose(row) && <Chooser {...props} />}
        </li>
    );
}

/** The rows of one page: a table from md up, cards below it. */
export function ResultList({
    rows,
    ...choiceProps
}: ChoiceProps & { rows: SheetCheckRow[] }) {
    const [open, setOpen] = useState<ReadonlySet<number>>(new Set<number>());

    const toggle = (row: number) =>
        setOpen((before) => {
            const next = new Set(before);

            if (!next.delete(row)) {
                next.add(row);
            }

            return next;
        });

    const itemProps = (row: SheetCheckRow): ItemProps => ({
        ...choiceProps,
        row,
        open: open.has(row.row),
        onToggle: toggle,
    });

    return (
        <>
            <ListTable>
                <thead>
                    <tr>
                        {HEADERS.map((header) => (
                            <Th key={header}>{header}</Th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row) => (
                        <ResultRow key={row.row} {...itemProps(row)} />
                    ))}
                </tbody>
            </ListTable>
            <MobileList
                items={rows}
                renderItem={(row) => (
                    <ResultCard key={row.row} {...itemProps(row)} />
                )}
            />
        </>
    );
}
