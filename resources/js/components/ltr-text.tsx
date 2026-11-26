import type { ReactNode } from 'react';

/** IDs, numbers, dates and amounts keep their order inside RTL text. */
export function LtrText({ children }: { children: ReactNode }) {
    return (
        <bdi dir="ltr" className="tabular-nums">
            {children}
        </bdi>
    );
}
