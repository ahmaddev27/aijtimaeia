import { Head, Link, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { useId, useState } from 'react';
import { ActionIcon } from '@/components/action-icon';
import { DataTable } from '@/components/data-table';
import { FilterBar, FilterField, FilterSelect } from '@/components/filter-bar';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useBusy } from '@/hooks/use-busy';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { countActiveFilters } from '@/lib/filters';
import { dashboard } from '@/routes';
import { create, index, show } from '@/routes/admin/users';
import type { BreadcrumbItem } from '@/types';
import type {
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

const columns: ColumnDef<ManagedUser>[] = [
    {
        header: 'الاسم',
        accessorKey: 'name',
        cell: ({ row }) => (
            <Link
                href={show(row.original.id)}
                className="font-medium underline-offset-4 hover:underline"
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

/** Laravel's first link is "previous" and its last is "next"; the numbered ones in between are skipped. */
function Pager({ links }: { links: PaginationLink[] }) {
    const previous = links[0];
    const next = links[links.length - 1];

    if (!previous?.url && !next?.url) {
        return null;
    }

    return (
        <nav className="flex gap-2" aria-label="الصفحات">
            {previous?.url && (
                <Button asChild size="sm" variant="outline">
                    <Link href={previous.url}>
                        <ActionIcon name="back" />
                        السابق
                    </Link>
                </Button>
            )}
            {next?.url && (
                <Button asChild size="sm" variant="outline">
                    <Link href={next.url}>
                        <ActionIcon name="next" />
                        التالي
                    </Link>
                </Button>
            )}
        </nav>
    );
}

export default function UsersIndex({
    users,
    filters,
    roles,
    open_create: openCreate,
}: Props) {
    const [search, setSearch] = useState(filters.search ?? '');

    const searchId = useId();
    const { busy, handlers } = useBusy();
    const active = countActiveFilters({ ...filters });

    const apply = (next: UserFilters) => {
        const query = Object.fromEntries(
            Object.entries(next).filter(([, value]) => value),
        );

        router.get(
            index.url({ query }),
            {},
            { preserveState: true, ...handlers },
        );
    };

    // The address mirrors the dialog: /create while it is open, the list address otherwise.
    const visitDialog = (url: string) =>
        router.get(url, {}, { preserveState: true, preserveScroll: true });
    const query = Object.fromEntries(
        Object.entries(filters).filter(([, value]) => value),
    );
    const openDialog = () => visitDialog(create.url({ query }));
    const closeDialog = () => visitDialog(index.url({ query }));

    const clear = () => {
        setSearch('');
        apply({});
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
                    activeCount={active}
                    onClear={clear}
                    onApply={() => apply({ ...filters, search })}
                    applying={busy}
                    search={
                        <FilterField label="بحث" htmlFor={searchId}>
                            <Input
                                id={searchId}
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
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
                            apply({ ...filters, role: role ?? undefined })
                        }
                    />
                    <FilterSelect
                        label="الحالة"
                        value={filters.status}
                        options={STATUS_OPTIONS}
                        onChange={(status) =>
                            apply({ ...filters, status: status ?? undefined })
                        }
                    />
                </FilterBar>

                <DataTable
                    columns={columns}
                    data={users.data}
                    isLoading={busy}
                    rowHref={(user) => show.url(user.id)}
                    emptyTitle="لا يوجد مستخدمون مطابقون"
                    emptyAction={
                        active > 0 ? (
                            <Button
                                variant="outline"
                                className="min-h-11"
                                icon={actionIcons.clearFilters}
                                onClick={clear}
                            >
                                مسح الفلاتر
                            </Button>
                        ) : (
                            <Button
                                variant="secondary"
                                icon={actionIcons.addPerson}
                                onClick={openDialog}
                            >
                                مستخدم جديد
                            </Button>
                        )
                    }
                />

                <Pager links={users.meta.links} />
            </PageContainer>

            <UserCreateDialog
                open={openCreate}
                onOpenChange={(open) => (open ? openDialog() : closeDialog())}
            />
        </AppLayout>
    );
}
