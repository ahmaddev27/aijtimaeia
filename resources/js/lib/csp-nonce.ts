/** The CSP nonce the server put in `<meta name="csp-nonce">`; Radix elements that inject a `<style>` need it. */
export function cspNonce(): string | undefined {
    return (
        document
            .querySelector<HTMLMetaElement>('meta[name="csp-nonce"]')
            ?.getAttribute('content') || undefined
    );
}
