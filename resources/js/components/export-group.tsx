import type { ReactNode } from 'react';

type Props = { children: ReactNode; error?: string | null };

/** The export buttons of a page as one outline group, with the refusal text under it. */
export function ExportGroup({ children, error }: Props) {
    return (
        <>
            <div
                role="group"
                aria-label="تصدير"
                className="inline-flex items-center divide-x overflow-hidden rounded-md border shadow-xs [&>button]:rounded-none [&>button]:border-0 [&>button]:shadow-none"
            >
                {children}
            </div>
            {error && (
                <p role="alert" className="w-full text-sm text-destructive">
                    {error}
                </p>
            )}
        </>
    );
}
