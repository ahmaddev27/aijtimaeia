import { Head, Link, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { useId, useMemo } from 'react';
import { DataTable } from '@/components/data-table';
import { FilterBar, FilterField, FilterSelect } from '@/components/filter-bar';
import { LinkPager } from '@/components/list-pager';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useListVisit } from '@/hooks/use-list-visit';
import { useSyncedState } from '@/hooks/use-synced-state';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { countActiveFilters } from '@/lib/filters';
import { dashboard } from '@/routes';
import { create, index, show } from '@/routes/admin/users';
import type { BreadcrumbItem } from '@/types';
import type {
    GovernorateOption,
    ManagedUser,
    PaginationLink,
    RoleOption,
    UserFilters,
} from './types';
import { UserCreateDialog } from './user-create-dialog';

type Props = {
    users: {
        data: ManagedUser[];
        meta: { links: PaginationLink[] };
    };
    filters: UserFilters;
    roles: RoleOption[];
    governorates: GovernorateOption[];
    /** True at the create address: the list opens with the new-user dialog. */
    open_create: boolean;
};

const STATUS_OPTIONS = [
    { value: 'active', label: 'مفعّل' },
    { value: 'inactive', label: 'معطّل' },
];

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'الرئيسية', href: dashboard() },
    { title: 'المستخدمون', href: index() },
];

const baseColumns: ColumnDef<ManagedUser>[] = [
    {
        header: 'الاسم',
        accessorKey: 'name',
        cell: ({ row }) => (
            <Link
                href={show(row.original.id)}
                className="font-medium underline-offset-4 hover:underline max-md:inline-flex max-md:min-h-11 max-md:items-center"
            >
                {row.original.name}
            </Link>
        ),
    },
    {
        header: 'اسم المستخدم',
        accessorKey: 'username',
        cell: ({ row }) => <span dir="ltr">{row.original.username}</span>,
    },
    {
        header: 'الأدوار',
        id: 'roles',
        cell: ({ row }) =>
            row.original.roles.map((role) => role.label).join('، ') || '—',
    },
    {
        header: 'الحالة',
        id: 'status',
        cell: ({ row }) => (
            <Badge variant={row.original.is_active ? 'success' : 'neutral'}>
                {row.original.is_active ? 'مفعّل' : 'معطّل'}
            </Badge>
        ),
    },
    {
        header: 'التحقق الثنائي',
        id: 'two_factor',
        cell: ({ row }) => {
            if (row.original.two_factor_exempt) {
                return 'معفى';
            }

            return row.original.two_factor_enabled ? 'مفعّل' : 'غير مُعدّ';
        },
    },
];

/** Names come with the page, so the table needs no lookup per row. */
function governorateColumn(
    governorates: GovernorateOption[],
): ColumnDef<ManagedUser> {
    const names = new Map(governorates.map((item) => [item.id, item.name]));

    return {
        header: 'المحافظة',
        id: 'governorate',
        cell: ({ row }) =>
            (row.original.governorate_id !== null &&
                names.get(row.original.governorate_id)) ||
            '—',
    };
}

/** The governorate column sits right after the roles column, found by its id so a reordered table keeps it there. */
function withGovernorateColumn(
    governorates: GovernorateOption[],
): ColumnDef<ManagedUser>[] {
    const after = baseColumns.findIndex((column) => column.id === 'roles');
    const at = after === -1 ? baseColumns.length : after + 1;

    return [
        ...baseColumns.slice(0, at),
        governorateColumn(governorates),
        ...baseColumns.slice(at),
    ];
}

export default function UsersIndex({
    users,
    filters,
    roles,
    governorates,
    open_create: openCreate,
}: Props) {
    const [search, setSearch] = useSyncedState(filters.search ?? '');
    const columns = useMemo(
        () => withGovernorateColumn(governorates),
        [governorates],
    );

    const searchId = useId();
    const { busy, typed, go } = useListVisit(index.url());
    const active = countActiveFilters({ ...filters });

    const query = (next: UserFilters) =>
        Object.fromEntries(
            Object.entries(next).filter(([, value]) => value),
        ) as Record<string, string>;

    // The address mirrors the dialog: /create while it is open, the list address otherwise.
    const visitDialog = (url: string) =>
        router.get(url, {}, { preserveState: true, preserveScroll: true });
    const openDialog = () => visitDialog(create.url({ query: query(filters) }));
    const closeDialog = () => visitDialog(index.url({ query: query(filters) }));

    const clear = () => {
        setSearch('');
        go({});
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="المستخدمون" />

            <PageContainer>
                <PageHeader
                    title="المستخدمون"
                    description="إنشاء الحسابات وتعطيلها وإدارة أدوارها."
                    actions={
                        <Button
                            icon={actionIcons.addPerson}
                            onClick={openDialog}
                        >
                            مستخدم جديد
                        </Button>
                    }
                />

                <FilterBar
                    compact
                    activeCount={active}
                    onClear={clear}
                    search={
                        <FilterField label="بحث" htmlFor={searchId}>
                            <Input
                                id={searchId}
                                value={search}
                                onChange={(event) => {
                                    setSearch(event.target.value);
                                    typed(
                                        query({
                                            ...filters,
                                            search: event.target.value,
                                        }),
                                    );
                                }}
                                placeholder="بحث بالاسم أو اسم المستخدم"
                                className="min-h-11"
                                maxLength={100}
                            />
                        </FilterField>
                    }
                >
                    <FilterSelect
                        label="الدور"
                        value={filters.role}
                        options={roles.map((role) => ({
                            value: role.name,
                            label: role.label,
                        }))}
                        onChange={(role) =>
                            go(
                                query({
                                    ...filters,
                                    search,
                                    role: role ?? undefined,
                                }),
                            )
                        }
                    />
                    <FilterSelect
                        label="المحافظة"
                        value={filters.governorate_id}
                        options={governorates.map((item) => ({
                            value: String(item.id),
                            label: item.name,
                        }))}
                        onChange={(governorate) =>
                            go(
                                query({
                                    ...filters,
                                    search,
                                    governorate_id: governorate ?? undefined,
                                }),
                            )
                        }
                    />
                    <FilterSelect
                        label="الحالة"
                        value={filters.status}
                        options={STATUS_OPTIONS}
                        onChange={(status) =>
                            go(
                                query({
                                    ...filters,
                                    search,
                                    status: status ?? undefined,
                                }),
                            )
                        }
                    />
                </FilterBar>

                <DataTable
                    columns={columns}
                    data={users.data}
                    isLoading={busy}
                    rowHref={(user) => show.url(user.id)}
                    emptyKind={active > 0 ? 'filtered' : 'none'}
                    emptyTitle={
                        active > 0
                            ? 'لا يوجد مستخدمون مطابقون'
                            : 'لا يوجد مستخدمون بعد'
                    }
                    emptyAction={
                        active > 0 && (
                            <Button
                                variant="outline"
                                className="min-h-11"
                                icon={actionIcons.clearFilters}
                                onClick={clear}
                            >
                                مسح الفلاتر
                            </Button>
                        )
                    }
                />

                <LinkPager links={users.meta.links} />
            </PageContainer>

            <UserCreateDialog
                open={openCreate}
                governorates={governorates}
                onOpenChange={(open) => (open ? openDialog() : closeDialog())}
            />
        </AppLayout>
    );
}
