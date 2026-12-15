import type { ColumnDef } from '@tanstack/react-table';
import { tableFeatures } from '@tanstack/react-table';

/**
 * Sorting and paging are done on the server, so no optional table feature is
 * registered. Registering only what is used keeps the bundle small.
 */
export const appTableFeatures = tableFeatures({});

export type AppTableFeatures = typeof appTableFeatures;

/** Column definition for the project's tables (the features are fixed). */
export type AppColumnDef<TData extends Record<string, unknown>> = ColumnDef<
    AppTableFeatures,
    TData,
    unknown
>;
