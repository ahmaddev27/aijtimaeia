import { Head, Link, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { useState } from 'react';
import { ActionIcon } from '@/components/action-icon';
import { DataTable } from '@/components/data-table';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { dashboard } from '@/routes';
import { index, show } from '@/routes/admin/users';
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
};

const ALL = 'all';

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
            <Badge variant={row.original.is_active ? 'default' : 'secondary'}>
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

export default function UsersIndex({ users, filters, roles }: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [creating, setCreating] = useState(false);

    const apply = (next: UserFilters) => {
        const query = Object.fromEntries(
            Object.entries(next).filter(([, value]) => value),
        );

        router.get(index.url({ query }), {}, { preserveState: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="المستخدمون" />

            <PageContainer className="gap-6">
                <PageHeader
                    title="المستخدمون"
                    description="إنشاء الحسابات وتعطيلها وإدارة أدوارها."
                    actions={
                        <Button
                            icon={actionIcons.addPerson}
                            onClick={() => setCreating(true)}
                        >
                            مستخدم جديد
                        </Button>
                    }
                />

                <form
                    className="grid gap-3 sm:grid-cols-[1fr_12rem_12rem]"
                    onSubmit={(event) => {
                        event.preventDefault();
                        apply({ ...filters, search });
                    }}
                >
                    <Input
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        placeholder="بحث بالاسم أو اسم المستخدم"
                        aria-label="بحث"
                        maxLength={100}
                    />
                    <Select
                        value={filters.role ?? ALL}
                        onValueChange={(role) =>
                            apply({
                                ...filters,
                                role: role === ALL ? undefined : role,
                            })
                        }
                    >
                        <SelectTrigger aria-label="الدور">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>كل الأدوار</SelectItem>
                            {roles.map((role) => (
                                <SelectItem key={role.name} value={role.name}>
                                    {role.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Select
                        value={filters.status ?? ALL}
                        onValueChange={(status) =>
                            apply({
                                ...filters,
                                status: status === ALL ? undefined : status,
                            })
                        }
                    >
                        <SelectTrigger aria-label="الحالة">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>كل الحالات</SelectItem>
                            <SelectItem value="active">مفعّل</SelectItem>
                            <SelectItem value="inactive">معطّل</SelectItem>
                        </SelectContent>
                    </Select>
                </form>

                <DataTable
                    columns={columns}
                    data={users.data}
                    emptyTitle="لا يوجد مستخدمون مطابقون"
                    emptyAction={
                        <Button
                            variant="secondary"
                            icon={actionIcons.addPerson}
                            onClick={() => setCreating(true)}
                        >
                            مستخدم جديد
                        </Button>
                    }
                />

                <Pager links={users.meta.links} />
            </PageContainer>

            <UserCreateDialog open={creating} onOpenChange={setCreating} />
        </AppLayout>
    );
}
