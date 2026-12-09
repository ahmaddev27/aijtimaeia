import type { GridLine } from './types';

export type MonthlyPayload = {
    year: number;
    month: number;
    currency: string;
    amounts: Record<string, string>;
    note: string;
};

/** The amounts to send: every line keyed by its line key, blank meaning zero. */
export function buildAmounts(
    grid: GridLine[],
    values: Record<string, string>,
): Record<string, string> {
    return Object.fromEntries(
        grid.map((line) => [
            line.key,
            blankAsZero(values[line.key] ?? line.monthly),
        ]),
    );
}

/** The value a line starts with in the form. */
export function initialValues(grid: GridLine[]): Record<string, string> {
    return Object.fromEntries(grid.map((line) => [line.key, line.monthly]));
}

/** True when a line that already held an amount is being changed: the note is then required. */
export function changesExisting(
    grid: GridLine[],
    values: Record<string, string>,
): boolean {
    return grid.some(
        (line) =>
            Number(line.monthly) !== 0 &&
            Number(values[line.key] ?? line.monthly) !== Number(line.monthly),
    );
}

function blankAsZero(value: string): string {
    return value.trim() === '' ? '0' : value;
}
