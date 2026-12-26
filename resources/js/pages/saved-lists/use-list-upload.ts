import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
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
import { fileProblem, tooLargeMessage } from '@/lib/sheet-check';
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

    useUnsavedChanges(result !== null);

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

    const failPreview = (thrown: unknown) => {
        const fields = thrown instanceof PreviewError ? thrown.fields : {};

        // An emptied input fires again when the same file is picked after it was edited.
        if (fields.file || !(thrown instanceof PreviewError)) {
            setInputKey((key) => key + 1);
        }

        if (fields.file) {
            showErrors({ file: fields.file });
        } else if (thrown instanceof PreviewError && thrown.status === 413) {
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
            // The answer may be lost after the server saved, so a blind retry is not offered.
            showErrors({
                general:
                    'تعذّر الاتصال بالخادم. افتح قائمة الكشوفات المحفوظة وتأكد أن الكشف لم يُحفظ قبل إعادة المحاولة.',
            });

            return;
        }

        const { name: nameError, token } = thrown.fields;

        if (token) {
            forget();
        }

        showErrors(
            nameError
                ? { name: nameError }
                : { general: listErrorMessage(thrown) },
        );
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

        try {
            const { redirect } = await saveList(form);
            // The button stays busy until the next page replaces this one.
            leaveWithoutWarning(() => router.visit(redirect));
        } catch (thrown) {
            saving.current = false;
            setBusy(null);
            failSave(thrown);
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
