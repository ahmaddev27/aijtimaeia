export type LetterTabKey = 'signatory' | 'correspondence' | 'paper' | 'number';

/** The tabs in display order; the first one is the default. */
export const LETTER_TABS: { key: LetterTabKey; label: string }[] = [
    { key: 'signatory', label: 'الموقّع' },
    { key: 'correspondence', label: 'المراسلة' },
    { key: 'paper', label: 'الترويسة والورق' },
    { key: 'number', label: 'رقم الصادر' },
];

/** Which tab shows each field, so a validation error can point at its tab. */
const FIELD_TAB: Record<string, LetterTabKey> = {
    signatory_name: 'signatory',
    recipient_name: 'correspondence',
    recipient_title: 'correspondence',
    second_signatory_name: 'correspondence',
    second_signatory_title: 'correspondence',
    header_mode: 'paper',
    paper_size: 'paper',
    max_pdf_rows: 'paper',
    image: 'paper',
    next_number: 'number',
};

const isTabKey = (value: string | null): value is LetterTabKey =>
    LETTER_TABS.some((tab) => tab.key === value);

/** The tabs that hold at least one field with an error. */
export function tabsWithErrors(
    errors: Record<string, string | undefined>,
): Set<LetterTabKey> {
    const found = new Set<LetterTabKey>();

    for (const [field, message] of Object.entries(errors)) {
        const tab = FIELD_TAB[field];

        if (message && tab) {
            found.add(tab);
        }
    }

    return found;
}

/** The first tab, in display order, that holds a field with an error. */
export function firstInvalidTab(
    errors: Record<string, string | undefined>,
): LetterTabKey | undefined {
    const invalid = tabsWithErrors(errors);

    return LETTER_TABS.find((tab) => invalid.has(tab.key))?.key;
}

/**
 * The tab to open: the first one with an error, else the tab named in the URL (`?tab=`), else the first tab.
 */
export function initialLetterTab(
    search: string,
    errors: Record<string, string | undefined>,
): LetterTabKey {
    const firstInvalid = firstInvalidTab(errors);

    if (firstInvalid) {
        return firstInvalid;
    }

    const wanted = new URLSearchParams(search).get('tab');

    return isTabKey(wanted) ? wanted : LETTER_TABS[0].key;
}
