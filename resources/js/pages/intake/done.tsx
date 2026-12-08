import { Head } from '@inertiajs/react';
import { CheckCircle2 } from 'lucide-react';
import IntakeLayout from '@/layouts/intake-layout';

type Props = { letterhead_url: string | null };

/** The thank-you page: it shows nothing about the request or the member. */
export default function IntakeDone({ letterhead_url }: Props) {
    return (
        <IntakeLayout letterheadUrl={letterhead_url}>
            <Head title="تم استلام الطلب" />
            <section
                className="grid justify-items-center gap-3 text-center"
                role="status"
            >
                <CheckCircle2
                    aria-hidden
                    className="size-12 text-green-600"
                />
                <h2 className="text-lg font-semibold">تم استلام طلبك</h2>
                <p className="text-sm text-muted-foreground">
                    سيُراجَع الطلب من لجنة محافظتك. يمكنك إغلاق هذه الصفحة.
                </p>
            </section>
        </IntakeLayout>
    );
}
