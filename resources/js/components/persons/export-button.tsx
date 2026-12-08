import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { actionIcons } from '@/lib/action-icons';
import { wasSentToConfirm } from '@/lib/download';
import type { FilterValue } from '@/lib/persons';
import { exportMethod } from '@/routes/persons';

export type Exporter = {
    busy: boolean;
    error: string | null;
    download: () => Promise<void>;
};

const FAILED = 'تعذّر التصدير. حاول مرة أخرى.';

/** The server answers a refusal (a running export, the hourly limit, the system limit) with an Arabic text. */
async function failureMessage(response: Response): Promise<string> {
    const text = (await response.text()).trim();

    return text !== '' && text.length < 200 && !text.startsWith('<')
        ? text
        : FAILED;
}

function saveBlob(blob: Blob, disposition: string | null) {
    const name = /filename="?([^";]+)"?/.exec(disposition ?? '')?.[1];
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = name ?? 'persons.xlsx';
    link.click();
    URL.revokeObjectURL(link.href);
}

/** Downloads every match of the current search as an Excel file (not only the visible page). */
export function useExcelExport(
    params: Record<string, FilterValue>,
): Exporter {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const download = async () => {
        setBusy(true);
        setError(null);

        try {
            const response = await fetch(exportMethod.url({ query: params }), {
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, text/plain',
                },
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
            );
        } catch {
            setError(FAILED);
        } finally {
            setBusy(false);
        }
    };

    return { busy, error, download };
}

export function ExportButton({
    exporter,
    disabled,
}: {
    exporter: Exporter;
    disabled: boolean;
}) {
    return (
        <Button
            type="button"
            variant="outline"
            className="min-h-11"
            icon={actionIcons.exportExcel}
            loading={exporter.busy}
            disabled={disabled}
            onClick={exporter.download}
        >
            تصدير Excel
        </Button>
    );
}
