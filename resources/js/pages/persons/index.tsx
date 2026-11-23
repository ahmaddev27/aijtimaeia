import { Head, Link, router, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { index } from '@/routes/persons';
import type { BreadcrumbItem } from '@/types';

type PersonRow = {
    id: number;
    full_name: string;
    national_id: string | null;
    phone_primary: string | null;
    governorate: string | null;
    sector: string | null;
    region: string | null;
};

type Results = {
    data: PersonRow[];
    total: number;
    current_page: number;
    last_page: number;
    hint: string | null;
};

type Props = {
    results: Results;
    query: string;
    filters: Record<string, string | number | boolean>;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'الاستعلام', href: index() }];

export default function PersonsIndex({ results, query, filters }: Props) {
    const [text, setText] = useState(query);
    const errors = usePage().props.errors as Record<string, string>;

    const go = (params: Record<string, string | number | boolean>) =>
        router.get(index.url(), params, {
            preserveState: true,
            replace: true,
        });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        go({ ...filters, q: text });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="الاستعلام" />
            <div className="flex flex-col gap-4 p-4">
                <form onSubmit={submit} className="flex gap-2">
                    <Input
                        value={text}
                        onChange={(event) => setText(event.target.value)}
                        placeholder="ابحث بالاسم أو الهوية أو الجوال"
                        inputMode="search"
                        maxLength={100}
                    />
                    <Button type="submit">بحث</Button>
                </form>

                {Object.values(errors).map((message) => (
                    <p key={message} className="text-sm text-destructive">
                        {message}
                    </p>
                ))}
                {results.hint && (
                    <p className="text-sm text-muted-foreground">
                        {results.hint}
                    </p>
                )}

                <p className="text-sm text-muted-foreground">
                    عدد النتائج: {results.total}
                </p>
                <ul className="divide-y rounded-md border">
                    {results.data.map((person) => (
                        <li key={person.id} className="p-3">
                            <span className="font-medium">
                                {person.full_name}
                            </span>
                            <span className="ms-3 text-sm text-muted-foreground">
                                {[
                                    person.national_id,
                                    person.phone_primary,
                                    person.governorate,
                                    person.sector,
                                    person.region,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </span>
                        </li>
                    ))}
                </ul>

                <nav className="flex items-center gap-2">
                    {results.current_page > 1 && (
                        <Link
                            href={index.url({
                                query: {
                                    ...filters,
                                    q: query,
                                    page: results.current_page - 1,
                                },
                            })}
                        >
                            السابق
                        </Link>
                    )}
                    <span className="text-sm">
                        {results.current_page} / {results.last_page}
                    </span>
                    {results.current_page < results.last_page && (
                        <Link
                            href={index.url({
                                query: {
                                    ...filters,
                                    q: query,
                                    page: results.current_page + 1,
                                },
                            })}
                        >
                            التالي
                        </Link>
                    )}
                </nav>
            </div>
        </AppLayout>
    );
}
