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

globalThis.ResizeObserver ??= ResizeObserverStub;

Element.prototype.scrollIntoView ??= () => {};
Element.prototype.hasPointerCapture ??= () => false;
Element.prototype.setPointerCapture ??= () => {};
Element.prototype.releasePointerCapture ??= () => {};
