import { AppAlert } from '@/components/app-alert';
import { ListTable, Td, Th } from '@/components/list-table';
import { MobileList } from '@/components/mobile-list';
import type { ImportIssue, ImportPreview } from '@/lib/case-study-import';
import { correctedWithoutError, shownText } from '@/lib/import-corrections';
import type {
    AllowedLists,
    CorrectedCell,
    Corrections,
} from '@/lib/import-corrections';
import { ImportCorrectionField } from './import-correction-field';
import { ImportSenders } from './import-senders';

/** What the panel needs to let the user fix a cell: the allowed lists, what was typed so far, and where it goes. */
export type Correcting = {
    allowed: AllowedLists;
    corrections: Corrections;
    onCorrect: (row: number, key: string, text: string) => void;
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

    return (
        <ImportCorrectionField
            row={issue.row}
            fieldKey={key}
            column={issue.column}
            value={shownText(
                correcting.corrections,
                issue.row,
                key,
                issue.value,
            )}
            allowed={correcting.allowed}
            onChange={(text) => correcting.onCorrect(issue.row, key, text)}
        />
    );
}

function IssueCard({
    issue,
    correcting,
}: {
    issue: ImportIssue;
    correcting?: Correcting;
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
        </li>
    );
}

/** The errors or the warnings of the check: a table from md up, cards on a phone. */
function IssueList({ title, tone, issues, total, correcting }: IssuesProps) {
    if (issues.length === 0) {
        return null;
    }

    return (
        <section className="space-y-3">
            <AppAlert tone={tone} title={`${title} (${total})`}>
                {total > issues.length &&
                    `يظهر أول ${issues.length} فقط، أصلح ما ظهر ثم أعد الفحص.`}
            </AppAlert>
            <ListTable>
                <thead>
                    <tr>
                        <Th>الصف</Th>
                        <Th>العمود</Th>
                        {correcting && <Th>القيمة الحالية</Th>}
                        <Th>الملاحظة</Th>
                        {correcting && <Th>التصحيح</Th>}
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
                        : 'الملف فيه أخطاء، ولا يُستورد شيء حتى تُصلح كلها.'}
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
                        preview.corrected ?? [],
                        preview.errors,
                    )}
                    correcting={correcting}
                    passed={
                        preview.file_errors.length === 0 &&
                        preview.errors_total === preview.errors.length
                    }
                />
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
