import { useCallback, useEffect, useRef } from 'react';
import { Button } from '@/components/ui/button';
import { useConfirm } from '@/hooks/use-confirm';
import { actionIcons } from '@/lib/action-icons';

/** The word the user types to confirm; the server checks the same word (lang/ar/audit.php, wipe.word). */
export const WIPE_WORD = 'تفريغ';

type Props = {
    /** Null for everyone but the super admin: the server only sends the total to the one who may wipe. */
    wipe: { total: number } | null;
    onWipe: () => void;
    /** True right after the password was confirmed for a wipe: the dialog opens by itself, the wipe still needs its click. */
    resume?: boolean;
};

export function WipeAuditButton({ wipe, onWipe, resume = false }: Props) {
    const confirm = useConfirm();
    const resumed = useRef(false);
    const total = wipe?.total ?? null;

    const ask = useCallback(async () => {
        if (total === null) {
            return;
        }

        const confirmed = await confirm({
            title: 'تفريغ سجل التدقيق',
            description: `سيُحذف كل ما في سجل التدقيق (${total.toLocaleString('en-US')} قيد) نهائياً بغض النظر عن الفلاتر المعروضة، ولا يمكن التراجع عن هذا الإجراء. سيبقى قيد واحد يوثّق من نفّذ التفريغ ومتى. قد تُطلب منك كلمة المرور قبل التنفيذ؛ بعد تأكيدها تعود إلى هذه الشاشة وتُفتح هذه النافذة من جديد لتضغط التأكيد مرة واحدة.`,
            confirmLabel: 'تفريغ سجل التدقيق',
            tone: 'destructive',
            requireText: WIPE_WORD,
        });

        if (confirmed) {
            onWipe();
        }
    }, [confirm, total, onWipe]);

    useEffect(() => {
        if (resume && !resumed.current) {
            resumed.current = true;
            void ask();
        }
    }, [resume, ask]);

    if (wipe === null) {
        return null;
    }

    return (
        <Button
            type="button"
            variant="destructive"
            icon={actionIcons.delete}
            onClick={() => void ask()}
        >
            تفريغ سجل التدقيق
        </Button>
    );
}
