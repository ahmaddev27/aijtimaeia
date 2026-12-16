import { AppAlert } from '@/components/app-alert';
import { ListTable, Td, Th } from '@/components/list-table';
import { MobileList } from '@/components/mobile-list';
import type { ImportIssue, ImportPreview } from '@/lib/case-study-import';
import { ImportSenders } from './import-senders';

type IssuesProps = {
    title: string;
    tone: 'error' | 'warning';
    issues: ImportIssue[];
    total: number;
};

function IssueCard({ issue }: { issue: ImportIssue }) {
    return (
        <li className="flex flex-col gap-1 rounded-xl border p-4 text-sm">
            <span className="font-bold">
                الصف {issue.row}
                {issue.column ? ` - ${issue.column}` : ''}
            </span>
            <span>{issue.message}</span>
        </li>
    );
}

/** The errors or the warnings of the check: a table from md up, cards on a phone. */
function IssueList({ title, tone, issues, total }: IssuesProps) {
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
                        <Th>الملاحظة</Th>
                    </tr>
                </thead>
                <tbody>
                    {issues.map((issue) => (
                        <tr
                            key={`${issue.row}-${issue.column}-${issue.message}`}
                            className="border-t"
                        >
                            <Td>{issue.row}</Td>
                            <Td>{issue.column ?? '-'}</Td>
                            <Td>{issue.message}</Td>
                        </tr>
                    ))}
                </tbody>
            </ListTable>
            <MobileList
                items={issues}
                renderItem={(issue) => (
                    <IssueCard
                        key={`${issue.row}-${issue.column}-${issue.message}`}
                        issue={issue}
                    />
                )}
            />
        </section>
    );
}

/** What the check found, from the server's answer only: the file itself is not shown or kept. */
export function ImportPreviewPanel({
    preview,
    okMessage,
}: {
    preview: ImportPreview;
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
            />
            <IssueList
                title="تنبيهات"
                tone="warning"
                issues={preview.warnings}
                total={preview.warnings_total}
            />
        </div>
    );
}
