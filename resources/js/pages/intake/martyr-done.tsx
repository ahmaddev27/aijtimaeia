import { Head } from '@inertiajs/react';
import { CheckCircle2 } from 'lucide-react';
import IntakeLayout from '@/layouts/intake-layout';

type Props = { letterhead_url: string | null };

/** The thank-you page: it shows nothing about the record. */
export default function MartyrDone({ letterhead_url }: Props) {
    return (
        <IntakeLayout letterheadUrl={letterhead_url}>
            <Head title="وصلنا تحديثكم" />
            <section
                className="grid justify-items-center gap-3 text-center"
                role="status"
            >
                <CheckCircle2
                    aria-hidden
                    className="size-12 text-green-600"
                />
                <h2 className="text-lg font-semibold">وصلنا تحديثكم</h2>
                <p className="text-sm text-muted-foreground">
                    سيُراجَع التحديث قبل اعتماده. يمكنكم إغلاق هذه الصفحة.
                </p>
            </section>
        </IntakeLayout>
    );
}
