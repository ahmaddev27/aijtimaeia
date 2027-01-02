import { Button } from '@/components/ui/button';
import { useClipboard } from '@/hooks/use-clipboard';
import { toast } from '@/hooks/use-toast';
import { actionIcons } from '@/lib/action-icons';

/** The address staff send to the families. */
export function PublicLink({ url }: { url: string }) {
    const [, copy] = useClipboard();

    const onCopy = async () => {
        if (await copy(url)) {
            toast.success('نُسخ الرابط');
        } else {
            toast.error('تعذّر النسخ. انسخ الرابط يدوياً.');
        }
    };

    return (
        <div className="flex flex-wrap items-center gap-3 rounded-lg border p-3">
            <span className="text-sm text-muted-foreground">رابط الأسر:</span>
            <bdi dir="ltr" className="min-w-0 flex-1 text-sm break-all">
                {url}
            </bdi>
            <Button
                type="button"
                variant="outline"
                className="min-h-11"
                icon={actionIcons.copy}
                onClick={onCopy}
            >
                نسخ الرابط
            </Button>
        </div>
    );
}
