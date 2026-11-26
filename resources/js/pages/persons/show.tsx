import { Deferred, Head, Link, router, usePage } from '@inertiajs/react';
import { IdCard, ListChecks, Network, Settings2, UserRound } from 'lucide-react';
import { useState } from 'react';
import { ActionIcon } from '@/components/action-icon';
import { AppAlert } from '@/components/app-alert';
import { AuditHistoryList } from '@/components/audit-history-list';
import type { PagedHistory } from '@/components/audit-history-list';
import { ConfirmDialog } from '@/components/confirm-dialog';
import {
    DetailField,
    DetailGrid,
    DetailSection,
} from '@/components/detail-section';
import { LtrText } from '@/components/ltr-text';
import { PageTabs, tabPanelId } from '@/components/page-tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useBusy } from '@/hooks/use-busy';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { index as reviewsIndex } from '@/routes/admin/data-reviews';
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
    review_reasons: { type: string; label: string; count: number }[];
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
    history?: PagedHistory;
    sources?: Paged<SourceEntry>;
    case_studies?: PersonCaseStudy[];
    can_view_sources: boolean;
    can_view_case_studies: boolean;
    can_manage_reviews: boolean;
};

type TabKey = 'data' | 'roles' | 'cases' | 'history' | 'sources';

function initialTab(): TabKey {
    if (typeof window === 'undefined') {
        return 'data';
    }

    const wanted = new URLSearchParams(window.location.search).get('tab');

    return PERSON_TABS.find((key) => key === wanted) ?? 'data';
}

const yesNo = (value: boolean) => (value ? 'نعم' : 'لا');

const PERSON_TABS: TabKey[] = [
    'data',
    'roles',
    'cases',
    'history',
    'sources',
];

function DataTab({ person }: { person: Person }) {
    return (
        <div className="grid gap-4 lg:grid-cols-2">
            <DetailSection title="الهوية والتواصل" icon={IdCard}>
                <DetailGrid>
                    <DetailField
                        label="الهوية"
                        value={person.national_id ?? person.national_id_raw}
                        numeric
                    />
                    <DetailField
                        label="حالة الهوية"
                        value={person.id_status.label}
                    />
                    <DetailField
                        label="الجوال"
                        value={person.phone_primary}
                        numeric
                    />
                    <DetailField
                        label="جوال آخر"
                        value={person.phone_secondary}
                        numeric
                    />
                    <DetailField label="العنوان" value={person.address} wide />
                </DetailGrid>
            </DetailSection>
            <DetailSection title="الهيكل التنظيمي" icon={Network}>
                <DetailGrid>
                    <DetailField label="المحافظة" value={person.governorate} />
                    <DetailField label="القاطع" value={person.sector} />
                    <DetailField label="المنطقة" value={person.region} />
                    <DetailField label="المهمة" value={person.org_task} />
                </DetailGrid>
            </DetailSection>
            <DetailSection title="الحالة الاجتماعية والميلاد" icon={UserRound}>
                <DetailGrid>
                    <DetailField label="الجنس" value={person.gender} />
                    <DetailField
                        label="الحالة الاجتماعية"
                        value={person.marital_status}
                    />
                    <DetailField
                        label="تاريخ الميلاد"
                        value={person.birth_date}
                        numeric
                    />
                </DetailGrid>
            </DetailSection>
            <DetailSection title="القوائم والتحقق" icon={ListChecks}>
                <DetailGrid>
                    <DetailField
                        label="التحقق"
                        value={yesNo(person.is_verified)}
                    />
                    <DetailField
                        label="هيئة القيادة"
                        value={yesNo(person.is_leadership)}
                    />
                    <DetailField
                        label="كشف النثرية"
                        value={yesNo(person.in_allowance_list)}
                    />
                </DetailGrid>
            </DetailSection>
            <DetailSection
                title="النظام"
                icon={Settings2}
                className="lg:col-span-2"
            >
                <DetailGrid>
                    <DetailField label="المصدر" value={person.source} />
                    <DetailField
                        label="آخر تعديل"
                        value={person.updated_at}
                        numeric
                    />
                </DetailGrid>
            </DetailSection>
        </div>
    );
}

function ReviewReasons({
    person,
    canManage,
}: {
    person: Person;
    canManage: boolean;
}) {
    if (!person.needs_review) {
        return null;
    }

    const reasons = person.review_reasons.map((reason) =>
        reason.count > 1 ? `${reason.label} (${reason.count})` : reason.label,
    );

    return (
        <AppAlert tone="warning" title="هذا الشخص بحاجة مراجعة">
            <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                <span>{reasons.join('، ')}</span>
                {canManage && (
                    <Link
                        href={reviewsIndex.url({
                            query: { person: person.id },
                        })}
                        className="font-medium underline underline-offset-4"
                    >
                        فتح المراجعة
                    </Link>
                )}
            </div>
        </AppAlert>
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
                icon={actionIcons.back}
                disabled={paged.page <= 1}
                onClick={() => go(paged.page - 1)}
            >
                السابق
            </Button>
            <span className="text-sm text-muted-foreground">
                صفحة <LtrText>{paged.page}</LtrText>
            </span>
            <Button
                variant="outline"
                size="sm"
                icon={actionIcons.next}
                disabled={!paged.has_more}
                onClick={() => go(paged.page + 1)}
            >
                التالي
            </Button>
        </div>
    );
}

function HistoryTab({ history }: { history?: PagedHistory }) {
    if (!history) {
        return null;
    }

    return (
        <AuditHistoryList history={history} prop="history" param="history_page" />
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
    can_manage_reviews,
}: Props) {
    const [tab, setTabState] = useState<TabKey>(initialTab);
    const [confirmDelete, setConfirmDelete] = useState(false);
    const removal = useBusy();
    const { auth, errors } = usePage<{
        auth: Auth;
        errors: Record<string, string>;
    }>().props;
    const can = (permission: string) => auth.permissions.includes(permission);
    const canCreateCaseStudy = can('case_studies.create');
    // The tab lives in the URL (?tab=) so a reload or a shared link opens the same tab; no new request is made.
    const setTab = (key: string) => {
        setTabState(key as TabKey);
        const url = new URL(window.location.href);
        url.searchParams.set('tab', key);
        window.history.replaceState(window.history.state, '', url);
    };
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'الاستعلام', href: index() },
        { title: person.full_name, href: show(person.id) },
    ];
    const tabs = [
        { key: 'data', label: 'البيانات' },
        { key: 'roles', label: 'الأدوار التنظيمية', count: roles.length },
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
                <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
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
                    <div className="flex flex-wrap gap-2 sm:ms-auto">
                        {canCreateCaseStudy && (
                            <Button asChild className="min-h-11">
                                <Link
                                    href={createCaseStudy({
                                        query: { person: person.id },
                                    })}
                                >
                                    <ActionIcon name="createCaseStudy" />
                                    إنشاء دراسة حالة
                                </Link>
                            </Button>
                        )}
                        {can('persons.update') && (
                            <Button
                                asChild
                                variant="outline"
                                className="min-h-11"
                            >
                                <Link href={edit(person.id)}>
                                    <ActionIcon name="edit" />
                                    تعديل
                                </Link>
                            </Button>
                        )}
                        {can('persons.delete') && (
                            <Button
                                variant="soft-destructive"
                                className="min-h-11"
                                icon={actionIcons.delete}
                                onClick={() => setConfirmDelete(true)}
                            >
                                حذف
                            </Button>
                        )}
                    </div>
                </div>

                <ReviewReasons person={person} canManage={can_manage_reviews} />

                {errors.person && (
                    <p className="text-sm text-destructive">{errors.person}</p>
                )}

                <PageTabs
                    tabs={tabs}
                    active={tab}
                    label="أقسام بيانات الشخص"
                    onChange={setTab}
                    idPrefix="person"
                />

                <div role="tabpanel" id={tabPanelId('person', tab)}>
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
