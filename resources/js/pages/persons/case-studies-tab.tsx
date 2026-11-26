import { Link } from '@inertiajs/react';
import { StatusBadge } from '@/components/status-badge';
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
}: {
    caseStudies?: PersonCaseStudy[];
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
                </li>
            ))}
        </ul>
    );
}
