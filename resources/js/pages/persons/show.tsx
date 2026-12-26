import { Deferred, Head, Link, router, usePage } from '@inertiajs/react';
import {
    Files,
    IdCard,
    ListChecks,
    Network,
    Settings2,
    UserRound,
} from 'lucide-react';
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
import { PrevNextPager } from '@/components/list-pager';
import { PageTabs, tabPanelId } from '@/components/page-tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useBusy } from '@/hooks/use-busy';
import { usePartialPage } from '@/hooks/use-partial-page';
import { useQueryTab } from '@/hooks/use-query-tab';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import type { Martyr } from '@/lib/case-study';
import { index as reviewsIndex } from '@/routes/admin/data-reviews';
import { create as createCaseStudy } from '@/routes/case-studies';
import { destroy, edit, index, show } from '@/routes/persons';
import { show as savedListShow } from '@/routes/saved-lists';
import type { Auth, BreadcrumbItem } from '@/types';
import type { PageErrors } from '@/types/ui';
import { CaseStudiesTab } from './case-studies-tab';
import type { PersonCaseStudy } from './case-studies-tab';
import { RolesTab } from './roles-tab';
import type { CommitteeOption, PersonRole } from './roles-tab';

type Person = {
    id: number;
    full_name: string;
    other_names?: string[];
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
    martyr?: Martyr | null;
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
    roles: PersonRole[];
    committees: CommitteeOption[];
    history?: PagedHistory;
    sources?: Paged<SourceEntry>;
    case_studies?: PersonCaseStudy[];
    can_view_sources: boolean;
    can_view_case_studies: boolean;
    can_manage_reviews: boolean;
};

type TabKey = 'data' | 'roles' | 'cases' | 'history' | 'sources';

const yesNo = (value: boolean) => (value ? 'نعم' : 'لا');

const PERSON_TABS: readonly TabKey[] = [
    'data',
    'roles',
    'cases',
    'history',
    'sources',
];

function MartyrLists({
    lists,
    canOpen,
}: {
    lists: Martyr['lists'];
    canOpen: boolean;
}) {
    return (
        <ul className="space-y-1">
            {lists.map((list) => (
                <li key={list.id} className="break-words">
                    {canOpen ? (
                        <Link
                            href={savedListShow.url(list.id)}
                            className="inline-flex min-h-11 items-center [overflow-wrap:anywhere] text-primary underline-offset-4 hover:underline"
                        >
                            {list.name}
                        </Link>
                    ) : (
                        list.name
                    )}
                    {list.date && (
                        <>
                            {' '}
                            (<bdi dir="ltr">{list.date}</bdi>)
                        </>
                    )}
                </li>
            ))}
        </ul>
    );
}

function DataTab({
    person,
    canOpenLists,
}: {
    person: Person;
    canOpenLists: boolean;
}) {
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
                    {person.martyr && (
                        <>
                            <DetailField
                                label="تاريخ الاستشهاد"
                                value={person.martyr.date ?? 'غير مسجل'}
                            />
                            <DetailField
                                label="الكشف"
                                value={
                                    <MartyrLists
                                        lists={person.martyr.lists}
                                        canOpen={canOpenLists}
                                    />
                                }
                            />
                        </>
                    )}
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
            {(person.other_names ?? []).length > 0 && (
                <DetailSection
                    title="أسماء أخرى في الملفات"
                    icon={Files}
                    className="lg:col-span-2"
                >
                    <ul className="space-y-1 font-medium">
                        {(person.other_names ?? []).map((name) => (
                            <li key={name} className="break-words">
                                {name}
                            </li>
                        ))}
                    </ul>
                </DetailSection>
            )}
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

function Pager({
    paged,
    param,
    prop,
}: {
    paged: Paged<unknown>;
    param: string;
    prop: string;
}) {
    const go = usePartialPage(prop, param);

    return (
        <PrevNextPager page={paged.page} hasMore={paged.has_more} onPage={go} />
    );
}

function HistoryTab({ history }: { history?: PagedHistory }) {
    if (!history) {
        return null;
    }

    return (
        <AuditHistoryList
            history={history}
            prop="history"
            param="history_page"
        />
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
    committees,
    history,
    sources,
    case_studies,
    can_view_sources,
    can_view_case_studies,
    can_manage_reviews,
}: Props) {
    const [tab, setTab] = useQueryTab(PERSON_TABS, 'data');
    const [confirmDelete, setConfirmDelete] = useState(false);
    const removal = useBusy();
    const { auth, errors } = usePage<{
        auth: Auth;
        errors: PageErrors;
    }>().props;
    const can = (permission: string) => auth.permissions.includes(permission);
    const canCreateCaseStudy = can('case_studies.create');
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
                    <h1 className="text-xl font-bold">{person.full_name}</h1>
                    <Badge
                        variant={
                            person.id_status.value === 'valid'
                                ? 'neutral'
                                : 'danger'
                        }
                    >
                        هوية: {person.id_status.label}
                    </Badge>
                    {person.needs_review && (
                        <Badge variant="danger">بحاجة مراجعة</Badge>
                    )}
                    {person.martyr && <Badge variant="warning">شهيد</Badge>}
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
                    <p className="text-destructive text-sm">{errors.person}</p>
                )}

                <PageTabs
                    tabs={tabs}
                    active={tab}
                    label="أقسام بيانات الشخص"
                    onChange={setTab}
                    idPrefix="person"
                />

                <div role="tabpanel" id={tabPanelId('person', tab)}>
                    {tab === 'data' && (
                        <DataTab
                            person={person}
                            canOpenLists={can('saved_lists.view')}
                        />
                    )}
                    {tab === 'roles' && (
                        <RolesTab
                            personId={person.id}
                            roles={roles}
                            committees={committees}
                            canManage={can('persons.update')}
                        />
                    )}
                    {tab === 'cases' && can_view_case_studies && (
                        <Deferred data="case_studies" fallback={loading}>
                            <CaseStudiesTab
                                caseStudies={case_studies}
                                canRepeat={canCreateCaseStudy}
                            />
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
