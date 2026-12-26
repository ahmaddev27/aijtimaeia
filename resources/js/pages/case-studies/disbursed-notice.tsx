import { AppAlert } from '@/components/app-alert';
import { LtrText } from '@/components/ltr-text';
import type { EditDisbursement } from './disbursement-money';

/** What an edit of a paid study does: it is logged, and the current letter follows under the same number. */
export function DisbursedNotice({
    letter,
}: {
    letter: EditDisbursement['letter'];
}) {
    return (
        <AppAlert tone="info">
            <p>
                هذه الدراسة تم صرفها. كل تعديل عليها يُسجَّل باسمك في سجل
                التدقيق.
            </p>
            {letter && (
                <p>
                    وبعد الحفظ تتحدّث المراسلة رقم{' '}
                    <LtrText>{letter.number}</LtrText> بنفس رقمها وتاريخها، فأعد
                    طباعتها.
                </p>
            )}
            {letter?.shared && (
                <p>
                    المراسلة تشمل دراسات أخرى، فيتغيّر فيها سطر هذه الدراسة
                    والإجمالي فقط.
                </p>
            )}
        </AppAlert>
    );
}
