import { AppAlert } from '@/components/app-alert';
import { ListTable, Td, Th } from '@/components/list-table';
import { MobileList } from '@/components/mobile-list';
import { Button } from '@/components/ui/button';
import { actionIcons } from '@/lib/action-icons';
import type { ImportIssue, ImportPreview } from '@/lib/case-study-import';
import {
    CONFIRMED_ID,
    correctedWithoutError,
    idConfirmed,
    shownText,
} from '@/lib/import-corrections';
import type {
    AllowedLists,
    CorrectedCell,
    Corrections,
} from '@/lib/import-corrections';
import { firstOfEachRow, withoutExcluded } from '@/lib/import-exclusions';
import { inspectNationalId, paddedId } from '@/lib/national-id';
import { ImportCorrectionField } from './import-correction-field';
import { ImportSenders } from './import-senders';

/** What the panel needs to let the user fix a cell: the allowed lists, what was typed so far, and where it goes. */
export type Correcting = {
    allowed: AllowedLists;
    corrections: Corrections;
    onCorrect: (row: number, key: string, text: string) => void;
    /** The page lets the user confirm an id whose check digit is off. */
    confirmsId?: boolean;
    /** Leaving a failing row out of the import; leave out where the page does not offer it. */
    exclusion?: Exclusion;
};

/** The rows left out so far and how to leave one out or bring it back. */
export type Exclusion = {
    rows: number[];
    onExclude: (row: number) => void;
    onRestore: (row: number) => void;
};

type IssuesProps = {
    title: string;
    tone: 'error' | 'warning';
    issues: ImportIssue[];
    total: number;
    /** Only the errors can be fixed on the page. */
    correcting?: Correcting;
};

function issueId(issue: ImportIssue): string {
    return `${issue.row}-${issue.key ?? issue.column}-${issue.message}`;
}

/** Confirms an id that is copied right from the card although its check digit is off; only for that very number. */
function ConfirmId({
    row,
    id,
    correcting,
}: {
    row: number;
    id: string;
    correcting: Correcting;
}) {
    const full = paddedId(id);

    // The server refuses a number short of more than one digit, so it is not offered.
    if (
        full.startsWith('00') ||
        inspectNationalId(full) !== 'invalid_checksum'
    ) {
        return null;
    }

    if (idConfirmed(correcting.corrections, row, id)) {
        return <p role="status">أكّدت الهوية. اضغط «إعادة الفحص».</p>;
    }

    return (
        <Button
            type="button"
            variant="outline"
            className="min-h-11"
            icon={actionIcons.confirm}
            aria-label={`الهوية صحيحة في الصف ${row}، أضفها`}
            onClick={() => correcting.onCorrect(row, CONFIRMED_ID, id)}
        >
            الهوية صحيحة، أضفها
        </Button>
    );
}

/** The field of an error tied to a cell of the file; nothing for a row as a whole. */
function IssueFix({
    issue,
    correcting,
}: {
    issue: ImportIssue;
    correcting: Correcting;
}) {
    const key = issue.key;

    if (key === undefined || key === null) {
        return <span className="text-muted-foreground">-</span>;
    }

    const shown = shownText(
        correcting.corrections,
        issue.row,
        key,
        issue.value,
    );

    return (
        <div className="flex flex-col gap-2">
            <ImportCorrectionField
                row={issue.row}
                fieldKey={key}
                column={issue.column}
                value={shown}
                allowed={correcting.allowed}
                onChange={(text) => correcting.onCorrect(issue.row, key, text)}
            />
            {correcting.confirmsId && key === 'national_id' && (
                <ConfirmId row={issue.row} id={shown} correcting={correcting} />
            )}
        </div>
    );
}

/** Leaves the whole row of the issue out of the import. */
function ExcludeButton({
    row,
    onExclude,
}: {
    row: number;
    onExclude: (row: number) => void;
}) {
    return (
        <Button
            type="button"
            variant="outline"
            className="min-h-11"
            icon={actionIcons.revoke}
            aria-label={`استثناء الصف ${row}`}
            onClick={() => onExclude(row)}
        >
            استثناء الصف
        </Button>
    );
}

function IssueCard({
    issue,
    correcting,
    onExclude,
}: {
    issue: ImportIssue;
    correcting?: Correcting;
    /** Given only on the first issue of a row, which is where the row can be left out. */
    onExclude?: (row: number) => void;
}) {
    return (
        <li className="flex flex-col gap-2 rounded-xl border p-4 text-sm">
            <span className="font-bold">
                الصف {issue.row}
                {issue.column ? ` - ${issue.column}` : ''}
            </span>
            <span>{issue.message}</span>
            {correcting && (
                <>
                    {issue.value && (
                        <span className="text-muted-foreground">
                            القيمة الحالية: {issue.value}
                        </span>
                    )}
                    <IssueFix issue={issue} correcting={correcting} />
                </>
            )}
            {onExclude && (
                <ExcludeButton row={issue.row} onExclude={onExclude} />
            )}
        </li>
    );
}

/** The errors or the warnings of the check: a table from md up, cards on a phone. */
function IssueList({
    title,
    tone,
    issues: listed,
    total: listedTotal,
    correcting,
}: IssuesProps) {
    const exclusion = correcting?.exclusion;
    // A row left out no longer counts: it waits in its own list until the next check drops its issues for good.
    const issues = exclusion ? withoutExcluded(listed, exclusion.rows) : listed;
    const total = listedTotal - (listed.length - issues.length);
    const firsts = exclusion ? firstOfEachRow(issues) : new Set<ImportIssue>();

    if (issues.length === 0) {
        return null;
    }

    return (
        <section className="space-y-3">
            <AppAlert tone={tone} title={`${title} (${total})`}>
                {total > issues.length &&
                    `يظهر أول ${issues.length} فقط، أصلح ما ظهر ثم أعد الفحص.`}
            </AppAlert>
            {exclusion && firsts.size > 1 && (
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11"
                    icon={actionIcons.revoke}
                    onClick={() =>
                        firsts.forEach((issue) =>
                            exclusion.onExclude(issue.row),
                        )
                    }
                >
                    استثناء كل الصفوف الخاطئة ({firsts.size})
                </Button>
            )}
            <ListTable>
                <thead>
                    <tr>
                        <Th>الصف</Th>
                        <Th>العمود</Th>
                        {correcting && <Th>القيمة الحالية</Th>}
                        <Th>الملاحظة</Th>
                        {correcting && <Th>التصحيح</Th>}
                        {exclusion && <Th>استثناء</Th>}
                    </tr>
                </thead>
                <tbody>
                    {issues.map((issue) => (
                        <tr key={issueId(issue)} className="border-t">
                            <Td>{issue.row}</Td>
                            <Td>{issue.column ?? '-'}</Td>
                            {correcting && <Td>{issue.value ?? '-'}</Td>}
                            <Td>{issue.message}</Td>
                            {correcting && (
                                <Td className="min-w-56">
                                    <IssueFix
                                        issue={issue}
                                        correcting={correcting}
                                    />
                                </Td>
                            )}
                            {exclusion && (
                                <Td>
                                    {firsts.has(issue) ? (
                                        <ExcludeButton
                                            row={issue.row}
                                            onExclude={exclusion.onExclude}
                                        />
                                    ) : (
                                        '-'
                                    )}
                                </Td>
                            )}
                        </tr>
                    ))}
                </tbody>
            </ListTable>
            <MobileList
                items={issues}
                renderItem={(issue) => (
                    <IssueCard
                        key={issueId(issue)}
                        issue={issue}
                        correcting={correcting}
                        onExclude={
                            firsts.has(issue) ? exclusion?.onExclude : undefined
                        }
                    />
                )}
            />
        </section>
    );
}

const PASSED_NOTE = 'مرّت هذه الخلايا من الفحص. يمكنك تعديلها ثم إعادة الفحص.';
const EDITED_NOTE =
    'هذه الخلايا التي عدّلتها. لا يعني ذلك أنها صحيحة، فأعد الفحص قبل الحفظ.';

/** The cells the user fixed that now pass the check: they stay here so they can still be revised before the save. */
function CorrectedList({
    cells,
    correcting,
    passed,
}: {
    cells: CorrectedCell[];
    correcting: Correcting;
    /** The check read the whole file and listed every error, so a cell without an error did pass. */
    passed: boolean;
}) {
    if (cells.length === 0) {
        return null;
    }

    const label = passed ? 'خلايا صُحّحت' : 'خلايا عدّلتها';

    return (
        <section className="space-y-3" aria-label={label}>
            <AppAlert
                tone={passed ? 'success' : 'info'}
                title={`${label} (${cells.length})`}
            >
                {passed ? PASSED_NOTE : EDITED_NOTE}
            </AppAlert>
            <ul className="space-y-3">
                {cells.map((cell) => (
                    <li
                        key={`${cell.row}-${cell.key}`}
                        className="flex flex-col gap-2 rounded-xl border p-4 text-sm"
                    >
                        <span className="font-bold">
                            الصف {cell.row}
                            {cell.column ? ` - ${cell.column}` : ''}
                        </span>
                        <ImportCorrectionField
                            row={cell.row}
                            fieldKey={cell.key}
                            column={cell.column}
                            value={shownText(
                                correcting.corrections,
                                cell.row,
                                cell.key,
                                cell.value,
                            )}
                            allowed={correcting.allowed}
                            onChange={(text) =>
                                correcting.onCorrect(cell.row, cell.key, text)
                            }
                        />
                    </li>
                ))}
            </ul>
        </section>
    );
}

const EXCLUDED_NOTE =
    'لا تُستورد هذه الصفوف ولا تُفحص. أعد الفحص بعد أي تغيير قبل الحفظ.';

/** The rows left out of the import, each with a button that brings it back. */
function ExcludedList({ exclusion }: { exclusion: Exclusion }) {
    if (exclusion.rows.length === 0) {
        return null;
    }

    return (
        <section className="space-y-3" aria-label="صفوف مستثناة">
            <AppAlert
                tone="info"
                title={`صفوف مستثناة (${exclusion.rows.length})`}
            >
                {EXCLUDED_NOTE}
            </AppAlert>
            <ul className="space-y-3">
                {exclusion.rows.map((row) => (
                    <li
                        key={row}
                        className="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-4 text-sm"
                    >
                        <span className="font-bold">الصف {row}</span>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11"
                            icon={actionIcons.revert}
                            aria-label={`إرجاع الصف ${row}`}
                            onClick={() => exclusion.onRestore(row)}
                        >
                            إرجاع
                        </Button>
                    </li>
                ))}
            </ul>
        </section>
    );
}

/** What the check found, from the server's answer only: the file itself is not shown or kept. */
export function ImportPreviewPanel({
    preview,
    okMessage,
    correcting,
}: {
    preview: ImportPreview;
    /** Leave out to show the errors without fields to fix them. */
    correcting?: Correcting;
    /** The sentence of a sound file; the case-study import's own when left out. */
    okMessage?: (rows: number, newPeople: number) => string;
}) {
    return (
        <div className="space-y-4">
            {preview.file_errors.length > 0 && (
                <AppAlert tone="error" title="الملف غير صالح">
                    <ul className="list-disc ps-5">
                        {preview.file_errors.map((message) => (
                            <li key={message}>{message}</li>
                        ))}
                    </ul>
                </AppAlert>
            )}
            {preview.file_errors.length === 0 && (
                <AppAlert tone={preview.ok ? 'success' : 'error'}>
                    {preview.ok
                        ? (okMessage?.(
                              preview.summary.rows,
                              preview.summary.new_people,
                          ) ??
                          `الملف سليم: ${preview.summary.rows} دراسة، منها ${preview.summary.new_people} لأفراد جدد.`)
                        : 'الملف فيه أخطاء، ولا يُستورد شيء حتى تُصلح أو تُستثنى صفوفها.'}
                </AppAlert>
            )}
            <ImportSenders senders={preview.senders ?? []} />
            <IssueList
                title="أخطاء تمنع الاستيراد"
                tone="error"
                issues={preview.errors}
                total={preview.errors_total}
                correcting={correcting}
            />
            {correcting && (
                <CorrectedList
                    cells={correctedWithoutError(
                        (preview.corrected ?? []).filter(
                            (cell) =>
                                !correcting.exclusion?.rows.includes(cell.row),
                        ),
                        preview.errors,
                    )}
                    correcting={correcting}
                    passed={
                        preview.file_errors.length === 0 &&
                        preview.errors_total === preview.errors.length
                    }
                />
            )}
            {correcting?.exclusion && (
                <ExcludedList exclusion={correcting.exclusion} />
            )}
            <IssueList
                title="تنبيهات"
                tone="warning"
                issues={preview.warnings}
                total={preview.warnings_total}
            />
        </div>
    );
}
