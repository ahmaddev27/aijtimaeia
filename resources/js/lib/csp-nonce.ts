/** The CSP nonce the server put in `<meta name="csp-nonce">`; Radix elements that inject a `<style>` need it. */
export function cspNonce(): string | undefined {
    // Server rendering and tests in a node environment have no document.
    if (typeof document === 'undefined') {
        return undefined;
    }

    return (
        document
            .querySelector<HTMLMetaElement>('meta[name="csp-nonce"]')
            ?.getAttribute('content') || undefined
    );
}
