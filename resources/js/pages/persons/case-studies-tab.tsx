import { Link } from '@inertiajs/react';
import { ActionIcon } from '@/components/action-icon';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { formatMoney } from '@/lib/format';
import { show } from '@/routes/case-studies';

export type PersonCaseStudy = {
    id: number;
    number: string;
    letter_date: string | null;
    governorate: string | null;
    amount: string | null;
    currency: string | null;
    status: { value: string; label: string };
};

export function CaseStudiesTab({
    caseStudies,
    canRepeat = false,
}: {
    caseStudies?: PersonCaseStudy[];
    /** «صرف جديد» (#337) needs case_studies.create; the study page checks the rest. */
    canRepeat?: boolean;
}) {
    if (!caseStudies) {
        return null;
    }

    if (caseStudies.length === 0) {
        return (
            <p className="text-muted-foreground">
                لا توجد دراسات حالة لهذا الشخص بعد.
            </p>
        );
    }

    return (
        <ul className="divide-y rounded-md border">
            {caseStudies.map((study) => (
                <li
                    key={study.id}
                    className="flex flex-wrap items-center gap-x-4 gap-y-1 p-3 text-sm"
                >
                    <Link
                        href={show(study.id)}
                        className="font-medium text-primary underline-offset-4 hover:underline"
                        dir="ltr"
                    >
                        {study.number}
                    </Link>
                    <span dir="ltr">{study.letter_date}</span>
                    <span>{study.governorate ?? '—'}</span>
                    <span dir="ltr" className="font-medium">
                        {formatMoney(study.amount, study.currency)}
                    </span>
                    <StatusBadge
                        status={study.status.value}
                        label={study.status.label}
                    />
                    {canRepeat && study.status.value === 'disbursed' && (
                        <Button
                            asChild
                            variant="outline"
                            size="sm"
                            className="min-h-11 sm:ms-auto"
                        >
                            <Link
                                href={show(study.id, { query: { repeat: 1 } })}
                            >
                                <ActionIcon name="disburse" />
                                صرف جديد
                            </Link>
                        </Button>
                    )}
                </li>
            ))}
        </ul>
    );
}
