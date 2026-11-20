import type { LucideIcon } from 'lucide-react';
import { AlertTriangle, CheckCircle2, Info, XCircle } from 'lucide-react';
import type { ReactNode } from 'react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';

export type AlertTone = 'success' | 'info' | 'warning' | 'error';

const TONES: Record<AlertTone, { icon: LucideIcon; className: string }> = {
    success: {
        icon: CheckCircle2,
        className:
            'border-green-600/40 bg-green-50 text-green-900 dark:bg-green-950 dark:text-green-100',
    },
    info: {
        icon: Info,
        className:
            'border-blue-600/40 bg-blue-50 text-blue-900 dark:bg-blue-950 dark:text-blue-100',
    },
    warning: {
        icon: AlertTriangle,
        className:
            'border-amber-600/40 bg-amber-50 text-amber-900 dark:bg-amber-950 dark:text-amber-100',
    },
    error: {
        icon: XCircle,
        className:
            'border-red-600/40 bg-red-50 text-red-900 dark:bg-red-950 dark:text-red-100',
    },
};

type Props = {
    tone?: AlertTone;
    title?: string;
    children?: ReactNode;
};

export function AppAlert({ tone = 'info', title, children }: Props) {
    const { icon: Icon, className } = TONES[tone];

    return (
        <Alert className={className}>
            <Icon />
            {title && <AlertTitle>{title}</AlertTitle>}
            {children && <AlertDescription>{children}</AlertDescription>}
        </Alert>
    );
}
