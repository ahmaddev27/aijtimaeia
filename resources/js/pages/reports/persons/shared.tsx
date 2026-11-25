import { Head, Link, router, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageHeader } from '@/components/page-header';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { formatNumber } from '@/lib/format';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { lists, quality, structure, tasks } from '@/routes/reports';
import type { BreadcrumbItem } from '@/types';
import { ReportExport } from './report-export';

export type Option = {
    value: string;
    label: string;
    governorate_id?: number;
};

export type ReportOptions = {
    governorates: Option[];
    sectors: Option[];
    committees: Option[];
    lists: Option[];
    types: Option[];
    statuses: Option[];
};

export type ReportNode = {
    id: number | null;
    name: string;
    total: number;
    href: string | null;
    children: ReportNode[];
};

export type ReportFilters = Record<string, string | number | undefined>;

export type ReportPageProps<Report> = {
    report: Report;
    filters: ReportFilters;
    options: ReportOptions;
    canExport: boolean;
};

const ALL = 'all';

const TABS = [
    { key: 'structure', label: 'الهيكل', route: structure },
    { key: 'tasks', label: 'المهام', route: tasks },
    { key: 'lists', label: 'القوائم', route: lists },
    { key: 'quality', label: 'جودة البيانات', route: quality },
] as const;

export type ReportKey = (typeof TABS)[number]['key'];

/** A number that opens the matching list when there is one. */
export function Count({
    total,
    href,
}: {
    total: number;
    href: string | null;
}) {
    const text = formatNumber(total);

    return href ? (
        <Link
            href={href}
            className="inline-flex font-semibold text-primary underline-offset-4 hover:underline max-md:min-h-11 max-md:min-w-11 max-md:items-center max-md:justify-center"
        >
            {text}
        </Link>
    ) : (
        <span className="font-semibold">{text}</span>
    );
}

export function FilterSelect({
    label,
    value,
    allLabel,
    options,
    onChange,
}: {
    label: string;
    value: string | number | undefined;
    allLabel: string;
    options: Option[];
    onChange: (value: string | null) => void;
}) {
    return (
        <div className="space-y-1">
            <span className="text-sm text-muted-foreground">{label}</span>
            <Select
                value={value === undefined ? ALL : String(value)}
                onValueChange={(next) => onChange(next === ALL ? null : next)}
            >
                <SelectTrigger aria-label={label}>
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value={ALL}>{allLabel}</SelectItem>
                    {options.map((option) => (
                        <SelectItem key={option.value} value={option.value}>
                            {option.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}

/** Reloads the page with the filters in the address, dropping the empty ones. */
export function applyFilters(
    url: (options: { query: Record<string, string | number> }) => string,
    next: ReportFilters,
): void {
    const query = Object.fromEntries(
        Object.entries(next).filter(([, value]) => value !== undefined),
    ) as Record<string, string | number>;

    router.get(url({ query }), {}, { preserveState: true });
}

type ShellProps = {
    active: ReportKey;
    title: string;
    description: string;
    filters?: ReactNode;
    /** The export type and the filters on screen; hidden without reports.export. */
    exports?: { type: string; params: ReportFilters; allowed: boolean };
    children: ReactNode;
};

export function ReportShell({
    active,
    title,
    description,
    filters,
    exports,
    children,
}: ShellProps) {
    const { auth } = usePage().props;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'الرئيسية', href: dashboard() },
        { title, href: TABS.find((tab) => tab.key === active)!.route() },
    ];
    const tabs = TABS.filter(
        (tab) =>
            tab.key !== 'quality' ||
            (auth.permissions.includes('reports.view') &&
                auth.permissions.includes('data_review.manage')),
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />
            <div className="space-y-6 p-4">
                <PageHeader
                    title={title}
                    description={description}
                    actions={
                        exports?.allowed && (
                            <ReportExport
                                type={exports.type}
                                params={exports.params}
                            />
                        )
                    }
                />
                <nav
                    aria-label="التقارير"
                    className="flex flex-wrap gap-2 border-b pb-2"
                >
                    {tabs.map((tab) => (
                        <Link
                            key={tab.key}
                            href={tab.route()}
                            aria-current={tab.key === active ? 'page' : undefined}
                            className={cn(
                                'inline-flex min-h-11 items-center rounded-md px-3 py-2 text-sm font-medium',
                                tab.key === active
                                    ? 'bg-primary text-primary-foreground'
                                    : 'text-muted-foreground hover:bg-muted',
                            )}
                        >
                            {tab.label}
                        </Link>
                    ))}
                </nav>
                {filters && (
                    <div className="grid gap-3 sm:grid-cols-3">{filters}</div>
                )}
                {children}
            </div>
        </AppLayout>
    );
}

/** One line of a report: the name and its number, as a card row that wraps on a phone. */
export function ReportRow({
    name,
    total,
    href,
    strong = false,
}: {
    name: string;
    total: number;
    href: string | null;
    strong?: boolean;
}) {
    return (
        <div
            className={cn(
                'flex min-h-11 items-center justify-between gap-3 rounded-md border px-3 py-2',
                strong && 'bg-muted font-semibold',
            )}
        >
            <span>{name}</span>
            <Count total={total} href={href} />
        </div>
    );
}

export function TotalRow({
    total,
    href,
}: {
    total: number;
    href: string | null;
}) {
    return <ReportRow name="المجموع" total={total} href={href} strong />;
}

/** The rows of a flat report, with the unspecified row last (the server sorts it). */
export function FlatRows({ nodes }: { nodes: ReportNode[] }) {
    if (nodes.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                لا توجد بيانات مطابقة
            </p>
        );
    }

    return (
        <div className="space-y-2">
            {nodes.map((node) => (
                <ReportRow
                    key={node.id ?? 'none'}
                    name={node.name}
                    total={node.total}
                    href={node.href}
                />
            ))}
        </div>
    );
}
