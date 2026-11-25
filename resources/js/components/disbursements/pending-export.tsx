import { FileSpreadsheet, FileText } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { download } from '@/routes/exports';

const FAILED = 'تعذّر التصدير. حاول مرة أخرى.';
const TYPE = 'pending_case_studies';

async function failureMessage(response: Response): Promise<string> {
    const text = (await response.text()).trim();

    return text !== '' && text.length < 200 && !text.startsWith('<')
        ? text
        : FAILED;
}

function saveBlob(blob: Blob, disposition: string | null, fallback: string) {
    const name = /filename="?([^";]+)"?/.exec(disposition ?? '')?.[1];
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = name ?? fallback;
    link.click();
    URL.revokeObjectURL(link.href);
}

/** Downloads the whole filtered queue (not only the visible page) as Excel or PDF. */
export function PendingExport({
    filters,
    disabled,
}: {
    filters: Record<string, string | number>;
    disabled: boolean;
}) {
    const [busy, setBusy] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);

    const run = async (format: 'xlsx' | 'pdf') => {
        setBusy(format);
        setError(null);

        try {
            const response = await fetch(
                download.url({ type: TYPE }, { query: { ...filters, format } }),
                { credentials: 'same-origin' },
            );

            if (!response.ok) {
                setError(await failureMessage(response));

                return;
            }

            saveBlob(
                await response.blob(),
                response.headers.get('Content-Disposition'),
                `pending.${format}`,
            );
        } catch {
            setError(FAILED);
        } finally {
            setBusy(null);
        }
    };

    return (
        <>
            <Button
                type="button"
                variant="outline"
                className="min-h-11"
                loading={busy === 'xlsx'}
                disabled={disabled || busy !== null}
                onClick={() => run('xlsx')}
            >
                <FileSpreadsheet aria-hidden />
                تصدير Excel
            </Button>
            <Button
                type="button"
                variant="outline"
                className="min-h-11"
                loading={busy === 'pdf'}
                disabled={disabled || busy !== null}
                onClick={() => run('pdf')}
            >
                <FileText aria-hidden />
                تصدير PDF
            </Button>
            {error && (
                <p role="alert" className="w-full text-sm text-destructive">
                    {error}
                </p>
            )}
        </>
    );
}
