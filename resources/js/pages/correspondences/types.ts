export type Paging = {
    page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
};

export type CorrespondenceRow = {
    id: number;
    number: string;
    date: string | null;
    kind: 'individual' | 'group';
    kind_label: string;
    governorate: string | null;
    currency_label: string;
    total_text: string;
    studies_count: number;
    /** False for a humanitarian letter when the viewer may not view its case. */
    can_edit: boolean;
};

export type Candidate = {
    id: number;
    number: string;
    date: string | null;
    name: string | null;
    national_id: string | null;
    phone: string | null;
    /** The study's governorate: a letter may mix several, so each row says its own. */
    governorate: string | null;
    amount_text: string;
};

export type Option = { value: string; label: string };

export type LetterHead = {
    id: number;
    number: string;
    date: string | null;
    kind: 'individual' | 'group';
    kind_label: string;
    total_text: string;
    /** The individual letter only. */
    amount_words: string | null;
    /** Null for a group letter; '' prints dotted lines. */
    reason: string | null;
    /** False for a humanitarian letter. */
    has_roles: boolean;
};

export type LetterLine = {
    /** The id of the letter's line, not of the study. */
    id: number;
    name: string;
    /** '' when nothing is known. */
    national_id: string;
    phone: string;
    governorate: string | null;
    amount_text: string;
    /** What is shown now; '' when nothing is known. */
    role: string;
};

/** The printed words around what is typed; a group letter has none. */
export type LetterSentence = { before: string; after: string };

export type LetterEditProps = {
    letter: LetterHead;
    sentence: LetterSentence | null;
    lines: LetterLine[];
    source: { url: string; label: string } | null;
    person: { url: string } | null;
    back: string;
    can: { print: boolean };
};
