/** A ticket number is exactly this many digits. */
export const TICKET_DIGITS = 6;

/** How long a revealed number stays on screen before it is hidden again. */
export const REVEAL_MS = 30_000;

/** The search box only asks the server for a complete number, so typing never fires a request per digit. */
export function isCompleteCode(value: string): boolean {
    return value.length === TICKET_DIGITS && /^\d+$/.test(value);
}

/** What a search box may send: a complete number, or nothing. */
export function searchableCode(value: string): string | null {
    return isCompleteCode(value) ? value : null;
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

/** The most one request may generate: what is left of the quota, capped by the server limit. */
export function maxGeneratable(remaining: number, serverLimit: number): number {
    return Math.max(0, Math.min(remaining, serverLimit));
}
