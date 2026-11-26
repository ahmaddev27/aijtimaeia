/**
 * A port of App\Support\ArabicNormalizer::forSearch, so that a search typed in the browser
 * matches exactly what the server matches. Keep both in step: the tests share their cases.
 */

const HIDDEN =
    /[\u200B-\u200F\u202A-\u202E\u2060-\u2064\u2066-\u2069\uFEFF\u00AD\u061C\u180E]/g;

/** Harakat, Quranic marks and tatweel. */
const MARKS =
    /[\u064B-\u065F\u0670\u06D6-\u06DC\u06DF-\u06E4\u06E7\u06E8\u06EA-\u06ED\u0640]/g;

const LETTERS: Record<string, string> = {
    أ: 'ا',
    إ: 'ا',
    آ: 'ا',
    ٱ: 'ا',
    ة: 'ه',
    ى: 'ي',
    ؤ: 'و',
    ئ: 'ي',
    ء: '',
    ی: 'ي',
    ک: 'ك',
};

const ARABIC_INDIC_ZERO = 0x0660;
const PERSIAN_ZERO = 0x06f0;

const mapChar = (char: string): string => {
    if (char in LETTERS) {
        return LETTERS[char];
    }

    const code = char.charCodeAt(0);

    if (code >= ARABIC_INDIC_ZERO && code <= ARABIC_INDIC_ZERO + 9) {
        return String(code - ARABIC_INDIC_ZERO);
    }

    if (code >= PERSIAN_ZERO && code <= PERSIAN_ZERO + 9) {
        return String(code - PERSIAN_ZERO);
    }

    return char;
};

const strip = (text: string): string =>
    text
        .normalize('NFKC')
        .replace(HIDDEN, '')
        .replace(/[\p{Zs}\u2028\u2029]/gu, ' ')
        .replace(MARKS, '');

const collapse = (text: string): string => text.replace(/\s+/gu, ' ').trim();

/** Joins `head` to the word after it when `accepts` says so. */
function mergeWhen(
    words: string[],
    head: string,
    accepts: (next: string) => boolean,
): string[] {
    const out: string[] = [];

    for (let i = 0; i < words.length; i++) {
        const next = words[i + 1];
        const merge = words[i] === head && next !== undefined && accepts(next);

        out.push(merge ? words[i] + words[++i] : words[i]);
    }

    return out;
}

/** «عبد ال…» first, then «ابو»: the order matters, as on the server. */
function mergePrefixes(text: string): string {
    const words = text === '' ? [] : text.split(' ');
    const abd = mergeWhen(
        words,
        'عبد',
        (next) => next.startsWith('ال') && [...next].length > 2,
    );

    return mergeWhen(abd, 'ابو', () => true).join(' ');
}

/** The text as the server searches it: letters unified, marks and punctuation gone. */
export function normalizeArabic(text: unknown): string {
    const raw =
        typeof text === 'string' || typeof text === 'number'
            ? String(text)
            : '';

    if (raw === '') {
        return '';
    }

    const letters = [...strip(raw)].map(mapChar).join('').toLowerCase();
    const words = letters.replace(/[^\p{L}\p{N}\s]/gu, ' ');

    return mergePrefixes(collapse(words));
}
