import { router } from '@inertiajs/react';
import { useState } from 'react';
import { isTouchDevice, saveDownload } from '@/components/download-button';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { pdf, update } from '@/routes/correspondences';
import { buildChanges, shownValues } from './edit-payload';
import type { LetterValues } from './edit-payload';
import type { LetterEditProps } from './types';

const PAGE = 'correspondences/edit';

/**
 * The PDF after a save. A touch device (iOS Safari in particular) may block a download that no tap started, so there
 * `ready` asks the page for a button instead.
 */
function useLetterPrint(letterId: number, allowed: boolean) {
    const [ready, setReady] = useState(false);
    const [downloading, setDownloading] = useState(false);

    const start = () => {
        if (!allowed) {
            return;
        }

        if (isTouchDevice()) {
            setReady(true);

            return;
        }

        setDownloading(true);
        void saveDownload(pdf(letterId).url).finally(() =>
            setDownloading(false),
        );
    };

    return { ready, downloading, start, reset: () => setReady(false) };
}

/** The fields of the letter's page and their save, which keeps the user on the page and then prints. */
export function useLetterForm({ letter, lines, can }: LetterEditProps) {
    const [shown, setShown] = useState(() => shownValues(letter, lines));
    const [values, setValues] = useState(shown);
    const [saving, setSaving] = useState(false);
    const print = useLetterPrint(letter.id, can.print);
    const changes = buildChanges(shown, values);
    const busy = saving || print.downloading;
    const changed = Object.keys(changes).length > 0;

    useUnsavedChanges(changed && !busy);

    const change = (next: (all: LetterValues) => LetterValues) => {
        print.reset();
        setValues(next);
    };

    // The server tidies what was typed and completes the rest: the fields take what it stored.
    const takeStored = (props: LetterEditProps) => {
        const stored = shownValues(props.letter, props.lines);
        setShown(stored);
        setValues(stored);
    };

    const save = () => {
        if (busy) {
            return;
        }

        router.put(update.url(letter.id), changes, {
            preserveScroll: true,
            onStart: () => {
                print.reset();
                setSaving(true);
            },
            onFinish: () => setSaving(false),
            onSuccess: (page) => {
                // A stopped account is answered with the login page, which is a success too.
                if (page.component !== PAGE) {
                    return;
                }

                takeStored(page.props as unknown as LetterEditProps);
                print.start();
            },
        });
    };

    return {
        values,
        busy,
        changed,
        ready: print.ready,
        save,
        setReason: (reason: string) => change((all) => ({ ...all, reason })),
        setRole: (lineId: number, role: string) =>
            change((all) => ({
                ...all,
                roles: { ...all.roles, [lineId]: role },
            })),
    };
}
