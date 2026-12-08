/** How long a revealed number stays on screen before it is hidden again. */
export const REVEAL_MS = 30_000;

/** A ticket number is exactly `digits` long: the server sends the length, nothing here assumes it. */
/** The search box only asks the server for a complete number, so typing never fires a request per digit. */
export function isCompleteCode(value: string, digits: number): boolean {
    return value.length === digits && /^\d+$/.test(value);
}

/** What a search box may send: a complete number, or nothing. */
export function searchableCode(value: string, digits: number): string | null {
    return isCompleteCode(value, digits) ? value : null;
}

/** The numbers as one text, a line each, for the clipboard or a message. */
export function joinCodes(codes: string[]): string {
    return codes.join('\n');
}

/** A positive whole number from a field, or null when the field is empty or not a number. */
export function parseCount(value: string): number | null {
    const count = Number.parseInt(value, 10);

    return Number.isInteger(count) && count > 0 ? count : null;
}

/** The most one request may generate: what a limited user still has, capped by the server limit (null: no limit of their own). */
export function maxGeneratable(
    allowance: number | null,
    serverLimit: number,
): number {
    return Math.max(0, Math.min(allowance ?? serverLimit, serverLimit));
}

/** The share of generated tickets that were used, as a whole percent for a progress bar. */
export function usagePercent(used: number, generated: number): number {
    return generated > 0
        ? Math.min(100, Math.round((used / generated) * 100))
        : 0;
}
