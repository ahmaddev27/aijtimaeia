import { Deferred, Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useBusy } from '@/hooks/use-busy';
import AppLayout from '@/layouts/app-layout';
import { create as createCaseStudy } from '@/routes/case-studies';
import { destroy, edit, index, show } from '@/routes/persons';
import type { Auth, BreadcrumbItem } from '@/types';
import { CaseStudiesTab } from './case-studies-tab';
import type { PersonCaseStudy } from './case-studies-tab';

type Person = {
    id: number;
    full_name: string;
    national_id: string | null;
    national_id_raw: string | null;
    id_status: { value: string; label: string };
    needs_review: boolean;
    gender: string | null;
    birth_date: string | null;
    marital_status: string | null;
    address: string | null;
    phone_primary: string | null;
    phone_secondary: string | null;
    governorate: string | null;
    sector: string | null;
    region: string | null;
    org_task: string | null;
    is_verified: boolean;
    is_leadership: boolean;
    in_allowance_list: boolean;
    source: string;
    created_at: string | null;
    updated_at: string | null;
};

type Role = {
    id: number;
    title: string | null;
    source: string;
    org_task: string | null;
    committee: string | null;
};

type HistoryEntry = {
    id: number;
    at: string | null;
    user: string;
    event: string;
    changes: { field: string; old: string; new: string }[];
};

type SourceEntry = {
    id: number;
    source: string;
    file: string;
    sheet: string | null;
    row: number | null;
    outcome: string;
    fields: Record<string, unknown>;
    at: string | null;
};

type Paged<T> = { data: T[]; page: number; has_more: boolean };

type Props = {
    person: Person;
    roles: Role[];
    history?: Paged<HistoryEntry>;
    sources?: Paged<SourceEntry>;
    case_studies?: PersonCaseStudy[];
    can_view_sources: boolean;
    can_view_case_studies: boolean;
};

type TabKey = 'data' | 'roles' | 'cases' | 'history' | 'sources';

const yesNo = (value: boolean) => (value ? 'نعم' : 'لا');

function Field({ label, value }: { label: string; value: string | null }) {
    return (
        <div className="flex flex-col gap-1">
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="font-medium">{value || '—'}</dd>
        </div>
    );
}

function DataTab({ person }: { person: Person }) {
    return (
        <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <Field
                label="الهوية"
                value={person.national_id ?? person.national_id_raw}
            />
            <Field label="حالة الهوية" value={person.id_status.label} />
            <Field label="الجنس" value={person.gender} />
            <Field label="تاريخ الميلاد" value={person.birth_date} />
            <Field label="الحالة الاجتماعية" value={person.marital_status} />
            <Field label="الجوال" value={person.phone_primary} />
            <Field label="جوال آخر" value={person.phone_secondary} />
            <Field label="المحافظة" value={person.governorate} />
            <Field label="القاطع" value={person.sector} />
            <Field label="المنطقة" value={person.region} />
            <Field label="المهمة" value={person.org_task} />
            <Field label="العنوان" value={person.address} />
            <Field label="التحقق" value={yesNo(person.is_verified)} />
            <Field label="هيئة القيادة" value={yesNo(person.is_leadership)} />
            <Field
                label="كشف النثرية"
                value={yesNo(person.in_allowance_list)}
            />
            <Field label="المصدر" value={person.source} />
            <Field label="آخر تعديل" value={person.updated_at} />
        </dl>
    );
}

function RolesTab({ roles }: { roles: Role[] }) {
    if (roles.length === 0) {
        return <p className="text-muted-foreground">لا توجد أدوار تنظيمية.</p>;
    }

    return (
        <ul className="divide-y rounded-md border">
            {roles.map((role) => (
                <li
                    key={role.id}
                    className="flex flex-wrap gap-x-4 gap-y-1 p-3"
                >
                    <span className="font-medium">{role.title ?? '—'}</span>
                    {role.org_task && <span>{role.org_task}</span>}
                    {role.committee && <span>{role.committee}</span>}
                    <Badge variant="secondary">{role.source}</Badge>
                </li>
            ))}
        </ul>
    );
}

function Pager({
    paged,
    param,
    prop,
}: {
    paged: Paged<unknown>;
    param: string;
    prop: string;
}) {
    const go = (page: number) =>
        router.get(
            window.location.pathname,
            { [param]: page },
            {
                only: [prop],
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );

    return (
        <div className="flex items-center gap-2">
            <Button
                variant="outline"
                size="sm"
                disabled={paged.page <= 1}
                onClick={() => go(paged.page - 1)}
            >
                السابق
            </Button>
            <span className="text-sm text-muted-foreground">
                صفحة {paged.page}
            </span>
            <Button
                variant="outline"
                size="sm"
                disabled={!paged.has_more}
                onClick={() => go(paged.page + 1)}
            >
                التالي
            </Button>
        </div>
    );
}

function HistoryTab({ history }: { history?: Paged<HistoryEntry> }) {
    if (!history) {
        return null;
    }

    return (
        <div className="flex flex-col gap-3">
            {history.data.length === 0 && (
                <p className="text-muted-foreground">لا توجد تعديلات مسجلة.</p>
            )}
            <ul className="divide-y rounded-md border">
                {history.data.map((entry) => (
                    <li key={entry.id} className="flex flex-col gap-1 p-3">
                        <div className="flex flex-wrap gap-x-3 text-sm">
                            <span className="font-medium">{entry.event}</span>
                            <span>{entry.user}</span>
                            <span className="text-muted-foreground" dir="ltr">
                                {entry.at}
                            </span>
                        </div>
                        {entry.changes.map((change) => (
                            <div key={change.field} className="text-sm">
                                {change.field}: {change.old} ← {change.new}
                            </div>
                        ))}
                    </li>
                ))}
            </ul>
            <Pager paged={history} param="history_page" prop="history" />
        </div>
    );
}

function SourcesTab({ sources }: { sources?: Paged<SourceEntry> }) {
    if (!sources) {
        return null;
    }

    return (
        <div className="flex flex-col gap-3">
            {sources.data.length === 0 && (
                <p className="text-muted-foreground">لا توجد مصادر.</p>
            )}
            <ul className="divide-y rounded-md border">
                {sources.data.map((entry) => (
                    <li
                        key={entry.id}
                        className="flex flex-col gap-1 p-3 text-sm"
                    >
                        <div className="flex flex-wrap gap-x-3">
                            <Badge variant="secondary">{entry.source}</Badge>
                            <span>{entry.file}</span>
                            {entry.sheet && <span>{entry.sheet}</span>}
                            {entry.row !== null && (
                                <span>السطر {entry.row}</span>
                            )}
                            <span className="text-muted-foreground">
                                {entry.outcome}
                            </span>
                        </div>
                        <dl className="grid grid-cols-1 gap-x-4 sm:grid-cols-2">
                            {Object.entries(entry.fields).map(
                                ([key, value]) => (
                                    <div key={key} className="flex gap-2">
                                        <dt className="text-muted-foreground">
                                            {key}:
                                        </dt>
                                        <dd>{String(value ?? '—')}</dd>
                                    </div>
                                ),
                            )}
                        </dl>
                    </li>
                ))}
            </ul>
            <Pager paged={sources} param="sources_page" prop="sources" />
        </div>
    );
}

const loading = <Skeleton className="h-24 w-full" />;

export default function PersonShow({
    person,
    roles,
    history,
    sources,
    case_studies,
    can_view_sources,
    can_view_case_studies,
}: Props) {
    const [tab, setTab] = useState<TabKey>('data');
    const [confirmDelete, setConfirmDelete] = useState(false);
    const removal = useBusy();
    const { auth, errors } = usePage<{
        auth: Auth;
        errors: Record<string, string>;
    }>().props;
    const can = (permission: string) => auth.permissions.includes(permission);
    const canCreateCaseStudy = can('case_studies.create');
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'الاستعلام', href: index() },
        { title: person.full_name, href: show(person.id) },
    ];
    const tabs: { key: TabKey; label: string }[] = [
        { key: 'data', label: 'البيانات' },
        { key: 'roles', label: 'الأدوار التنظيمية' },
        ...(can_view_case_studies
            ? [{ key: 'cases' as const, label: 'دراسات الحالة' }]
            : []),
        { key: 'history', label: 'سجل التعديلات' },
        ...(can_view_sources
            ? [{ key: 'sources' as const, label: 'المصادر' }]
            : []),
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={person.full_name} />
            <div className="flex flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center gap-2">
                    <h1 className="text-xl font-semibold">
                        {person.full_name}
                    </h1>
                    <Badge
                        variant={
                            person.id_status.value === 'valid'
                                ? 'secondary'
                                : 'destructive'
                        }
                    >
                        هوية: {person.id_status.label}
                    </Badge>
                    {person.needs_review && (
                        <Badge variant="destructive">بحاجة مراجعة</Badge>
                    )}
                    <div className="ms-auto flex gap-2">
                        {canCreateCaseStudy && (
                            <Button asChild className="min-h-11">
                                <Link href={createCaseStudy({ query: { person: person.id } })}>
                                    إنشاء دراسة حالة
                                </Link>
                            </Button>
                        )}
                        {can('persons.update') && (
                            <Button asChild variant="outline" className="min-h-11">
                                <Link href={edit(person.id)}>تعديل</Link>
                            </Button>
                        )}
                        {can('persons.delete') && (
                            <Button
                                variant="destructive"
                                className="min-h-11"
                                onClick={() => setConfirmDelete(true)}
                            >
                                حذف
                            </Button>
                        )}
                    </div>
                </div>

                {errors.person && (
                    <p className="text-sm text-destructive">{errors.person}</p>
                )}

                <div
                    role="tablist"
                    className="flex flex-wrap gap-2 border-b pb-2"
                >
                    {tabs.map((item) => (
                        <Button
                            key={item.key}
                            role="tab"
                            aria-selected={tab === item.key}
                            variant={tab === item.key ? 'default' : 'ghost'}
                            size="sm"
                            onClick={() => setTab(item.key)}
                        >
                            {item.label}
                        </Button>
                    ))}
                </div>

                <div role="tabpanel">
                    {tab === 'data' && <DataTab person={person} />}
                    {tab === 'roles' && <RolesTab roles={roles} />}
                    {tab === 'cases' && can_view_case_studies && (
                        <Deferred data="case_studies" fallback={loading}>
                            <CaseStudiesTab caseStudies={case_studies} />
                        </Deferred>
                    )}
                    {tab === 'history' && (
                        <Deferred data="history" fallback={loading}>
                            <HistoryTab history={history} />
                        </Deferred>
                    )}
                    {tab === 'sources' && can_view_sources && (
                        <Deferred data="sources" fallback={loading}>
                            <SourcesTab sources={sources} />
                        </Deferred>
                    )}
                </div>
            </div>
            <ConfirmDialog
                open={confirmDelete}
                onOpenChange={setConfirmDelete}
                onConfirm={() =>
                    router.delete(destroy.url(person.id), removal.handlers)
                }
                processing={removal.busy}
                title="حذف الشخص"
                description="سيُحذف الشخص من الاستعلام، ويمكن استعادته لاحقاً بإضافة هويته من جديد."
                confirmLabel="حذف"
                destructive
            />
        </AppLayout>
    );
}
