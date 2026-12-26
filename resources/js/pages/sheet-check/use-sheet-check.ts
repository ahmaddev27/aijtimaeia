import { router } from '@inertiajs/react';
import { useState } from 'react';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { PreviewError } from '@/lib/case-study-import';
import { postDownload, saveBlob } from '@/lib/download';
import { focusFirstErrorSoon } from '@/lib/form-errors';
import { sameFile } from '@/lib/import-corrections';
import {
    buildSheetForm,
    checkSheet,
    fileProblem,
    pendingChoices,
    sheetErrorMessage,
    staleRows,
    withoutRows,
} from '@/lib/sheet-check';
import type {
    ColumnRole,
    SheetCheckResponse,
    SheetChoice,
    SheetChoices,
    SheetSetup,
} from '@/lib/sheet-check';
import { exportMethod } from '@/routes/sheet-check';

/** `version` grows with every answer, so that the parts that hold drafts start over. */
export type CheckResult = { response: SheetCheckResponse; version: number };

const NO_SETUP: SheetSetup = { columns: {} };

/**
 * The state of the page. The file and the answer live here only: nothing of them goes to the browser's storage
 * or to an Inertia prop.
 */
export function useSheetCheck(maxBytes: number) {
    const [file, setFile] = useState<File | null>(null);
    const [inputKey, setInputKey] = useState(0);
    const [result, setResult] = useState<CheckResult | null>(null);
    const [setup, setSetup] = useState<SheetSetup>(NO_SETUP);
    const [choices, setChoices] = useState<SheetChoices>({});
    const [applied, setApplied] = useState<SheetChoices>({});
    const [busy, setBusy] = useState<'check' | 'export' | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [fileError, setFileError] = useState<string | undefined>();

    useUnsavedChanges(Object.keys(choices).length > 0);

    const clearErrors = () => {
        setError(null);
        setFileError(undefined);
    };

    // An emptied input fires again when the same file is picked after it was edited.
    const emptyInput = () => setInputKey((key) => key + 1);

    const pick = (next: File | null) => {
        clearErrors();
        setFile(next);

        if (sameFile(file, next)) {
            return;
        }

        setResult(null);
        setSetup(NO_SETUP);
        setChoices({});
        setApplied({});
    };

    const accept = (
        response: SheetCheckResponse,
        next: SheetSetup,
        sent: SheetChoices,
    ) => {
        const kept = withoutRows(sent, staleRows(response.rows));

        setResult((before) => ({
            response,
            version: (before?.version ?? 0) + 1,
        }));
        setSetup(next);
        setChoices(kept);
        setApplied(kept);
    };

    const fail = (thrown: unknown) => {
        const fields = thrown instanceof PreviewError ? thrown.fields : {};

        if (fields.file || !(thrown instanceof PreviewError)) {
            emptyInput();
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

    const run = async (next: SheetSetup, sent: SheetChoices) => {
        const problem = fileProblem(file, maxBytes);

        clearErrors();

        if (file === null || problem !== null) {
            setFileError(problem ?? undefined);
            focusFirstErrorSoon();

            return;
        }

        setBusy('check');

        try {
            const form = buildSheetForm({
                file,
                setup: next,
                choices: sent,
                fileSha256: result?.response.file_sha256,
            });

            accept(await checkSheet(form), next, sent);
        } catch (thrown) {
            fail(thrown);
        } finally {
            setBusy(null);
        }
    };

    /** Another worksheet has other columns, so what was set for the old one is dropped. Choices never survive. */
    const applyColumns = (
        sheet: number,
        columns: Partial<Record<ColumnRole, number>>,
    ) => {
        const sameSheet = sheet === result?.response.sheet;

        void run(
            {
                sheet,
                columns: sameSheet ? { ...setup.columns, ...columns } : {},
            },
            {},
        );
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
                buildSheetForm({
                    file,
                    setup,
                    choices: applied,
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

    const choose = (row: number, choice: SheetChoice | null) =>
        setChoices((before) =>
            choice === null
                ? withoutRows(before, [row])
                : { ...before, [row]: choice },
        );

    return {
        inputKey,
        result,
        choices,
        busy,
        error,
        fileError,
        pending: pendingChoices(choices, applied),
        pick,
        check: () => void run(setup, choices),
        applyColumns,
        download: () => void download(),
        choose,
    };
}
