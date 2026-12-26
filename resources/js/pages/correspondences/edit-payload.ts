import type { LetterHead, LetterLine } from './types';

/** What the fields of the page hold. */
export type LetterValues = {
    reason: string;
    /** By the id of the letter's line. */
    roles: Record<string, string>;
};

export type LetterChanges = {
    reason?: string;
    roles?: Record<string, string>;
};

/** The values a letter shows, which is what the fields start with. */
export function shownValues(
    letter: LetterHead,
    lines: LetterLine[],
): LetterValues {
    return {
        reason: letter.reason ?? '',
        roles: Object.fromEntries(lines.map((line) => [line.id, line.role])),
    };
}

/**
 * Only what the user changed against what was shown. The server completes the rest, so an untouched field never
 * overwrites a newer value. A cleared field is sent as ''.
 */
export function buildChanges(
    shown: LetterValues,
    values: LetterValues,
): LetterChanges {
    const roles = Object.entries(values.roles).filter(
        ([id, role]) => role !== shown.roles[id],
    );

    return {
        ...(values.reason !== shown.reason ? { reason: values.reason } : {}),
        ...(roles.length > 0 ? { roles: Object.fromEntries(roles) } : {}),
    };
}
