import { Badge } from '@/components/ui/badge';

export type PersonCaseStudy = {
    id: number;
    number: string;
    letter_date: string | null;
    governorate: string | null;
    amount: string;
    currency: string;
    status: { value: string; label: string };
};

const statusVariant = (value: string) =>
    value === 'disbursed'
        ? 'default'
        : value === 'rejected'
          ? 'destructive'
          : 'secondary';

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
                    <span className="font-medium" dir="ltr">
                        {study.number}
                    </span>
                    <span dir="ltr">{study.letter_date}</span>
                    <span>{study.governorate ?? '—'}</span>
                    <span dir="ltr" className="font-medium">
                        {study.amount} {study.currency}
                    </span>
                    <Badge variant={statusVariant(study.status.value)}>
                        {study.status.label}
                    </Badge>
                </li>
            ))}
        </ul>
    );
}
