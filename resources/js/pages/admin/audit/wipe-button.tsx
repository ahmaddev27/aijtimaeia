import { Button } from '@/components/ui/button';
import { useConfirm } from '@/hooks/use-confirm';
import { actionIcons } from '@/lib/action-icons';

/** The word the user types to confirm; the server checks the same word (lang/ar/audit.php, wipe.word). */
export const WIPE_WORD = 'تفريغ';

type Props = {
    /** Null for everyone but the super admin: the server only sends the total to the one who may wipe. */
    wipe: { total: number } | null;
    onWipe: () => void;
};

export function WipeAuditButton({ wipe, onWipe }: Props) {
    const confirm = useConfirm();

    if (wipe === null) {
        return null;
    }

    const ask = async () => {
        const confirmed = await confirm({
            title: 'تفريغ سجل التدقيق',
            description: `سيُحذف كل ما في سجل التدقيق (${wipe.total.toLocaleString('en-US')} قيد) نهائياً بغض النظر عن الفلاتر المعروضة، ولا يمكن التراجع عن هذا الإجراء. سيبقى قيد واحد يوثّق من نفّذ التفريغ ومتى. قد تُطلب منك كلمة المرور؛ بعد تأكيدها أعد الضغط على «تفريغ سجل التدقيق» لإكمال العملية.`,
            confirmLabel: 'تفريغ سجل التدقيق',
            tone: 'destructive',
            requireText: WIPE_WORD,
        });

        if (confirmed) {
            onWipe();
        }
    };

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
