/**
 * Gaps jsdom leaves for Radix popovers and dialogs. Import it for its side
 * effect at the top of an interaction test; the test file itself starts with
 * `// @vitest-environment jsdom`.
 */
class ResizeObserverStub {
    observe(): void {}
    unobserve(): void {}
    disconnect(): void {}
}

/**
 * A desktop screen: only a fine pointer matches, so the mobile hook picks the desktop layout and downloads open a tab.
 * Always replaced, never `??=`: jsdom 31.1 has its own matchMedia on a 1024px screen, which matches the width queries
 * the tests expect to fail; a test that wants a wide screen installs its own stub.
 */
window.matchMedia = (query: string) =>
    ({
        matches: query === '(any-pointer: fine)',
        media: query,
        addEventListener: () => {},
        removeEventListener: () => {},
        addListener: () => {},
        removeListener: () => {},
        dispatchEvent: () => false,
        onchange: null,
    }) as MediaQueryList;

globalThis.ResizeObserver ??= ResizeObserverStub;

Element.prototype.scrollIntoView ??= () => {};
Element.prototype.hasPointerCapture ??= () => false;
Element.prototype.setPointerCapture ??= () => {};
Element.prototype.releasePointerCapture ??= () => {};
