import type { ReactNode } from 'react';
import type { BreadcrumbItem } from '@/types/navigation';

export type AppLayoutProps = {
    children: ReactNode;
    breadcrumbs?: BreadcrumbItem[];
};

export type AppVariant = 'header' | 'sidebar';

export type AuthLayoutProps = {
    children?: ReactNode;
    name?: string;
    title?: string;
    description?: string;
};

/** Validation errors Inertia shares with every page: the first message per field. */
export type PageErrors = Record<string, string>;

/** One-time server messages shared with every page; never carries secrets. */
export type Flash = {
    /** New on every response that carries a status or an error, null otherwise. */
    id: string | null;
    status: string | null;
    error: string | null;
    resumeWipe?: boolean;
};
