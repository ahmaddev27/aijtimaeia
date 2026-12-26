import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import {
    leaveWithoutWarning,
    useUnsavedChanges,
} from '@/hooks/use-unsaved-changes';
import { PreviewError } from '@/lib/case-study-import';
import { focusFirstErrorSoon } from '@/lib/form-errors';
import { sameFile } from '@/lib/import-corrections';
import {
    buildListForm,
    listErrorMessage,
    previewList,
    saveList,
} from '@/lib/saved-lists';
import type { ListKind, ListRole, Preview } from '@/lib/saved-lists';
import {
    fileProblem,
    tooLargeMessage,
    UNSENT_FILE_MESSAGE,
} from '@/lib/sheet-check';
import type { SheetSetup } from '@/lib/sheet-check';

type Errors = {
    name?: string;
    kind?: string;
    file?: string;
    general?: string;
};

/** `version` grows with every answer, so that the parts that hold drafts start over. */
type Result = { preview: Preview; version: number };

const NO_SETUP: SheetSetup<ListRole> = { columns: {} };

/** The file and the preview live here only: nothing of them goes to the browser's storage. */
export function useListUpload(maxBytes: number) {
    const [name, setName] = useState('');
    const [kind, setKind] = useState<ListKind | ''>('');
    const [file, setFile] = useState<File | null>(null);
    const [inputKey, setInputKey] = useState(0);
    const [result, setResult] = useState<Result | null>(null);
    const [setup, setSetup] = useState(NO_SETUP);
    const [busy, setBusy] = useState<'preview' | 'save' | null>(null);
    const [errors, setErrors] = useState<Errors>({});
    const saving = useRef(false);
    const version = useRef(0);
    const mounted = useRef(false);

    useEffect(() => {
        mounted.current = true;

        return () => {
            mounted.current = false;
        };
    }, []);

    // A sheet that is saved already cannot be saved again, so leaving it loses nothing.
    useUnsavedChanges(result !== null && result.preview.saved_in === null);

    const showErrors = (next: Errors) => {
        setErrors(next);
        focusFirstErrorSoon();
    };

    const forget = () => {
        setResult(null);
        setSetup(NO_SETUP);
    };

    const pick = (next: File | null) => {
        setErrors({});
        setFile(next);

        if (!sameFile(file, next)) {
            forget();
        }
    };

    /** The kind decides which column is the date, so an earlier preview no longer holds. */
    const chooseKind = (next: ListKind | '') => {
        setErrors({});
        setKind(next);
        forget();
    };

    const rename = (next: string) => {
        setName(next);
        setErrors((before) => ({ ...before, name: undefined }));
    };

    /** An emptied input fires again when the same file is picked after it was edited. */
    const emptyFileInput = () => setInputKey((key) => key + 1);

    const failPreview = (thrown: unknown) => {
        const fields = thrown instanceof PreviewError ? thrown.fields : {};

        if (fields.file || !(thrown instanceof PreviewError)) {
            emptyFileInput();
        }

        if (fields.file) {
            showErrors({ file: fields.file });
        } else if (!(thrown instanceof PreviewError)) {
            showErrors({ general: UNSENT_FILE_MESSAGE });
        } else if (thrown.status === 413) {
            showErrors({ file: tooLargeMessage(maxBytes) });
        } else {
            showErrors({ general: listErrorMessage(thrown) });
        }
    };

    const run = async (next: SheetSetup<ListRole>) => {
        const problem = fileProblem(file, maxBytes);

        setErrors({});

        if (kind === '' || file === null || problem !== null) {
            showErrors({
                kind: kind === '' ? 'اختر نوع الكشف.' : undefined,
                file: problem ?? undefined,
            });

            return;
        }

        setBusy('preview');

        try {
            const form = buildListForm({
                file,
                kind,
                setup: next,
                fileSha256: result?.preview.file_sha256,
            });
            const preview = await previewList(form);
            version.current += 1;
            setResult({ preview, version: version.current });
            setSetup(next);
        } catch (thrown) {
            failPreview(thrown);
        } finally {
            setBusy(null);
        }
    };

    /** Another worksheet has other columns, so what was set for the old one is dropped. */
    const applyColumns = (
        sheet: number,
        columns: Partial<Record<ListRole, number>>,
    ) => {
        const sameSheet = sheet === result?.preview.sheet;

        void run({
            sheet,
            columns: sameSheet ? { ...setup.columns, ...columns } : {},
        });
    };

    const nameMissing = (): boolean => {
        if (name.trim() !== '') {
            return false;
        }

        showErrors({ name: 'اكتب اسماً للكشف' });

        return true;
    };

    const failSave = (thrown: unknown) => {
        if (!(thrown instanceof PreviewError)) {
            emptyFileInput();
            // The answer may be lost after the server saved, so a blind retry is not offered.
            showErrors({
                general:
                    'تعذّر الاتصال بالخادم. افتح قائمة الكشوفات المحفوظة وتأكد أن الكشف لم يُحفظ، وبعدها اختر الملف من جديد ثم حاول مرة أخرى.',
            });

            return;
        }

        const { name: nameError, file: fileError, token } = thrown.fields;

        // Only the answer is out of date: what was set by hand still belongs to this file.
        if (token) {
            setResult(null);
        }

        if (nameError) {
            showErrors({ name: nameError });
        } else if (fileError) {
            emptyFileInput();
            showErrors({ file: fileError });
        } else {
            showErrors({ general: listErrorMessage(thrown) });
        }
    };

    const save = async () => {
        if (file === null || kind === '' || !result || saving.current) {
            return;
        }

        saving.current = true;
        setBusy('save');
        setErrors({});

        const form = buildListForm({
            file,
            kind,
            setup,
            fileSha256: result.preview.file_sha256,
        });
        form.append('name', name.trim());
        form.append('token', result.preview.token);

        // A user who left the page is filling another one: a late answer must not pull him away.
        try {
            const { redirect } = await saveList(form);

            // The button stays busy until the next page replaces this one.
            if (mounted.current) {
                leaveWithoutWarning(() => router.visit(redirect));
            }
        } catch (thrown) {
            if (mounted.current) {
                saving.current = false;
                setBusy(null);
                failSave(thrown);
            }
        }
    };

    return {
        name,
        kind,
        inputKey,
        result,
        busy,
        errors,
        rename,
        chooseKind,
        pick,
        check: () => void run(setup),
        applyColumns,
        nameMissing,
        save,
    };
}
