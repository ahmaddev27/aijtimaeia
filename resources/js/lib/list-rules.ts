/** True when both dates (Y-m-d) are set and the start is after the end. */
export function isInvertedRange(from: string, to: string): boolean {
    return from !== '' && to !== '' && from > to;
}

export type RowClick = {
    button: number;
    shiftKey: boolean;
    /** The click landed on or inside a link or a button. */
    onInteractive: boolean;
    /** Some text is selected (a double click to copy a number). */
    hasSelection: boolean;
};

/** A selection, a click on a link or button, or a non-primary click is not an "open". */
export function shouldIgnoreRowClick(click: RowClick): boolean {
    return (
        click.button !== 0 ||
        click.shiftKey ||
        click.onInteractive ||
        click.hasSelection
    );
}

/** The middle button opens a new tab, unless it hit a link or button, which handle it themselves. */
export function opensInNewTab(click: RowClick): boolean {
    return click.button === 1 && !click.onInteractive;
}

/** The number of cards a phone shows after one more tap on «عرض المزيد». */
export function nextVisibleCount(shown: number, step: number, total: number) {
    return Math.min(shown + step, total);
}
