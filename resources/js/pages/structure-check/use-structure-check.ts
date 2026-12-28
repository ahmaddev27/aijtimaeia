import { router } from '@inertiajs/react';
import { useState } from 'react';
import { PreviewError } from '@/lib/case-study-import';
import { postDownload, saveBlob } from '@/lib/download';
import { focusFirstErrorSoon } from '@/lib/form-errors';
import { sameFile } from '@/lib/import-corrections';
import { fileProblem, sheetErrorMessage } from '@/lib/sheet-check';
import type { SheetSetup } from '@/lib/sheet-check';
import { buildStructureForm, checkStructure } from '@/lib/structure-check';
import type {
    StructureCheckResponse,
    StructureRole,
} from '@/lib/structure-check';
import { exportMethod } from '@/routes/structure-check';

/** `version` grows with every answer, so that the parts that hold drafts start over. */
export type StructureResult = {
    response: StructureCheckResponse;
    version: number;
};

const NO_SETUP: SheetSetup<StructureRole> = { columns: {} };

/** The file and the answer live here only: nothing of them goes to the browser's storage or to an Inertia prop. */
export function useStructureCheck(maxBytes: number) {
    const [file, setFile] = useState<File | null>(null);
    const [inputKey, setInputKey] = useState(0);
    const [result, setResult] = useState<StructureResult | null>(null);
    const [setup, setSetup] = useState(NO_SETUP);
    const [busy, setBusy] = useState<'check' | 'export' | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [fileError, setFileError] = useState<string | undefined>();

    const clearErrors = () => {
        setError(null);
        setFileError(undefined);
    };

    const pick = (next: File | null) => {
        clearErrors();
        setFile(next);

        if (!sameFile(file, next)) {
            setResult(null);
            setSetup(NO_SETUP);
        }
    };

    const fail = (thrown: unknown) => {
        const fields = thrown instanceof PreviewError ? thrown.fields : {};

        // An emptied input fires again when the same file is picked after it was edited.
        if (fields.file || !(thrown instanceof PreviewError)) {
            setInputKey((key) => key + 1);
        }

        if (fields.file) {
            setFileError(fields.file);
            focusFirstErrorSoon();

            return;
        }

        setError(
            Object.values(fields)[0] ?? sheetErrorMessage(thrown, maxBytes),
        );
    };

    const run = async (next: SheetSetup<StructureRole>) => {
        const problem = fileProblem(file, maxBytes);

        clearErrors();

        if (file === null || problem !== null) {
            setFileError(problem ?? undefined);
            focusFirstErrorSoon();

            return;
        }

        setBusy('check');

        try {
            const response = await checkStructure(
                buildStructureForm({
                    file,
                    setup: next,
                    fileSha256: result?.response.file_sha256,
                }),
            );
            setResult((before) => ({
                response,
                version: (before?.version ?? 0) + 1,
            }));
            setSetup(next);
        } catch (thrown) {
            fail(thrown);
        } finally {
            setBusy(null);
        }
    };

    /** Another worksheet has other columns, so what was set for the old one is dropped. */
    const applyColumns = (
        sheet: number,
        columns: Partial<Record<StructureRole, number>>,
    ) => {
        const sameSheet = sheet === result?.response.sheet;

        void run({
            sheet,
            columns: sameSheet ? { ...setup.columns, ...columns } : {},
        });
    };

    const download = async () => {
        if (file === null || result === null) {
            return;
        }

        clearErrors();
        setBusy('export');

        try {
            const answer = await postDownload(
                exportMethod.url(),
                buildStructureForm({
                    file,
                    setup,
                    fileSha256: result.response.file_sha256,
                }),
            );

            if (answer.ok) {
                saveBlob(answer.blob, answer.filename);

                return;
            }

            setError(answer.message);

            if (answer.confirmUrl) {
                router.visit(answer.confirmUrl);
            }
        } catch (thrown) {
            fail(thrown);
        } finally {
            setBusy(null);
        }
    };

    return {
        inputKey,
        result,
        busy,
        error,
        fileError,
        pick,
        check: () => void run(setup),
        applyColumns,
        download: () => void download(),
    };
}
