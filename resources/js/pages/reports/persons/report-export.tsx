import { router } from '@inertiajs/react';
import { useState } from 'react';
import { ExportGroup } from '@/components/export-group';
import { Button } from '@/components/ui/button';
import { actionIcons } from '@/lib/action-icons';
import { wasSentToConfirm } from '@/lib/download';
import { download } from '@/routes/exports';
import type { ReportFilters } from './shared';

type Format = 'xlsx' | 'pdf';

type Props = { type: string; params: ReportFilters };

const FAILED = 'تعذّر التصدير. حاول مرة أخرى.';

const ACCEPT: Record<Format, string> = {
    xlsx: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    pdf: 'application/pdf',
};

/** The server answers a refusal (a running export, the hourly limit, a PDF over the row cap) with an Arabic text. */
async function failureMessage(response: Response): Promise<string> {
    const text = (await response.text()).trim();

    try {
        const message = (JSON.parse(text) as { message?: string }).message;

        return message && message.length < 300 ? message : FAILED;
    } catch {
        return text !== '' && text.length < 300 && !text.startsWith('<')
            ? text
            : FAILED;
    }
}

function saveBlob(blob: Blob, disposition: string | null, format: Format) {
    const name = /filename="?([^";]+)"?/.exec(disposition ?? '')?.[1];
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = name ?? `report.${format}`;
    link.click();
    URL.revokeObjectURL(link.href);
}

/** Excel and PDF of the report on screen, with the same filters, through the unified export route. */
export function ReportExport({ type, params }: Props) {
    const [busy, setBusy] = useState<Format | null>(null);
    const [error, setError] = useState<string | null>(null);

    const run = async (format: Format) => {
        setBusy(format);
        setError(null);

        try {
            const query = Object.fromEntries(
                Object.entries({ ...params, format }).filter(
                    ([, value]) => value !== undefined,
                ),
            ) as Record<string, string | number>;
            const response = await fetch(download.url({ type }, { query }), {
                credentials: 'same-origin',
                headers: { Accept: `${ACCEPT[format]}, text/plain` },
            });

            if (wasSentToConfirm(response)) {
                router.visit(response.url);

                return;
            }

            if (!response.ok) {
                setError(await failureMessage(response));

                return;
            }

            saveBlob(
                await response.blob(),
                response.headers.get('Content-Disposition'),
                format,
            );
        } catch {
            setError(FAILED);
        } finally {
            setBusy(null);
        }
    };

    return (
        <ExportGroup error={error}>
            <Button
                type="button"
                variant="outline"
                className="min-h-11"
                icon={actionIcons.exportExcel}
                loading={busy === 'xlsx'}
                disabled={busy !== null}
                onClick={() => run('xlsx')}
            >
                تصدير Excel
            </Button>
            <Button
                type="button"
                variant="outline"
                className="min-h-11"
                icon={actionIcons.downloadPdf}
                loading={busy === 'pdf'}
                disabled={busy !== null}
                onClick={() => run('pdf')}
            >
                تصدير PDF
            </Button>
        </ExportGroup>
    );
}
