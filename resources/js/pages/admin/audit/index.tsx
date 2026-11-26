import { Head, Link, router } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { ActionIcon } from '@/components/action-icon';
import { DateField } from '@/components/date-field';
import { DownloadButton } from '@/components/download-button';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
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
import { exportMethod as exportRoute, index } from '@/routes/audit';
import type { BreadcrumbItem } from '@/types';

type Change = { field: string; old: string; new: string };

type Entry = {
    id: number;
    at: string | null;
    log: string;
    event: string;
    user: string;
    subject: string | null;
    changes: Change[];
    details: string[];
};

type Option = { value: string | number; label: string };

type Filters = {
    from: string;
    to: string;
    log_name: string | null;
    event: string | null;
    causer_id: number | null;
    subject_type: string | null;
};

type Props = {
    entries: {
        data: Entry[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filters: Filters;
    options: {
        log_names: Option[];
        events: Option[];
        subject_types: Option[];
        users: Option[];
    };
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'سجل التدقيق', href: index() }];

const selectClass =
    'border-input bg-background h-9 w-full rounded-md border px-3 text-sm';

function SelectFilter(props: {
    name: string;
    label: string;
    value: string | number | null;
    options: Option[];
}) {
    return (
        <label className="space-y-1 text-sm">
            <span className="text-muted-foreground">{props.label}</span>
            <select
                name={props.name}
                defaultValue={props.value ?? ''}
                className={selectClass}
            >
                <option value="">الكل</option>
                {props.options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </label>
    );
}

function Diff({ entry }: { entry: Entry }) {
    return (
        <ul className="space-y-1 text-xs">
            {entry.changes.map((change) => (
                <li key={change.field}>
                    <span className="font-medium">{change.field}</span>:{' '}
                    <span className="text-destructive line-through">
                        {change.old}
                    </span>{' '}
                    ← <span className="text-green-700">{change.new}</span>
                </li>
            ))}
            {entry.details.map((line) => (
                <li key={line} className="text-muted-foreground">
                    {line}
                </li>
            ))}
        </ul>
    );
}

const toQuery = (form: HTMLFormElement): Record<string, string> =>
    Object.fromEntries(
        [...new FormData(form).entries()].filter(
            (pair): pair is [string, string] =>
                typeof pair[1] === 'string' && pair[1] !== '',
        ),
    );

export default function AuditIndex({ entries, filters, options }: Props) {
    const [query, setQuery] = useState<Record<string, string>>({});
    const { busy, handlers } = useBusy();
    const exportUrl = exportRoute.url({ query });

    const apply = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(index.url(), toQuery(event.currentTarget), {
            preserveState: true,
            ...handlers,
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="سجل التدقيق" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <PageHeader
                    title="سجل التدقيق"
                    description="عرض فقط: لا يمكن تعديل أي قيد أو حذفه."
                    actions={
                        <DownloadButton
                            variant="secondary"
                            icon={actionIcons.exportExcel}
                            href={exportUrl}
                        >
                            تصدير Excel
                        </DownloadButton>
                    }
                />

                <form
                    onSubmit={apply}
                    onChange={(e) => setQuery(toQuery(e.currentTarget))}
                    className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
                >
                    <label className="space-y-1 text-sm">
                        <span className="text-muted-foreground">من</span>
                        <DateField name="from" defaultValue={filters.from} />
                    </label>
                    <label className="space-y-1 text-sm">
                        <span className="text-muted-foreground">إلى</span>
                        <DateField name="to" defaultValue={filters.to} />
                    </label>
                    <SelectFilter
                        name="log_name"
                        label="السجل"
                        value={filters.log_name}
                        options={options.log_names}
                    />
                    <SelectFilter
                        name="event"
                        label="العملية"
                        value={filters.event}
                        options={options.events}
                    />
                    <SelectFilter
                        name="subject_type"
                        label="نوع الكائن"
                        value={filters.subject_type}
                        options={options.subject_types}
                    />
                    <SelectFilter
                        name="causer_id"
                        label="المستخدم"
                        value={filters.causer_id}
                        options={options.users}
                    />
                    <div className="flex items-end">
                        <Button
                            type="submit"
                            icon={actionIcons.apply}
                            loading={busy}
                        >
                            تطبيق
                        </Button>
                    </div>
                </form>

                <div className="overflow-x-auto rounded-xl border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>الوقت</TableHead>
                                <TableHead>المستخدم</TableHead>
                                <TableHead>السجل</TableHead>
                                <TableHead>العملية</TableHead>
                                <TableHead>الكائن</TableHead>
                                <TableHead>التفاصيل</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {entries.data.map((entry) => (
                                <TableRow key={entry.id}>
                                    <TableCell
                                        dir="ltr"
                                        className="text-end tabular-nums"
                                    >
                                        {entry.at}
                                    </TableCell>
                                    <TableCell>{entry.user}</TableCell>
                                    <TableCell>{entry.log}</TableCell>
                                    <TableCell>{entry.event}</TableCell>
                                    <TableCell>
                                        {entry.subject ?? '—'}
                                    </TableCell>
                                    <TableCell>
                                        <Diff entry={entry} />
                                    </TableCell>
                                </TableRow>
                            ))}
                            {entries.data.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={6}
                                        className="text-center text-muted-foreground"
                                    >
                                        لا توجد قيود في هذه الفترة.
                                    </TableCell>
                                </TableRow>
                            )}
                        </TableBody>
                    </Table>
                </div>

                <div className="flex gap-2">
                    {entries.prev_page_url && (
                        <Button variant="outline" asChild>
                            <Link href={entries.prev_page_url}>
                                <ActionIcon name="back" />
                                السابق
                            </Link>
                        </Button>
                    )}
                    {entries.next_page_url && (
                        <Button variant="outline" asChild>
                            <Link href={entries.next_page_url}>
                                <ActionIcon name="next" />
                                التالي
                            </Link>
                        </Button>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
