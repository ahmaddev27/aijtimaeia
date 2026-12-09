/**
 * The server's business time zone (config app.business_timezone), which decides what "today" and "this month" are.
 * It comes from `<meta name="business-timezone">`; without a document (server rendering, node tests) it is UTC.
 */
export function businessTimeZone(): string {
    if (typeof document === 'undefined') {
        return 'UTC';
    }

    return (
        document
            .querySelector<HTMLMetaElement>('meta[name="business-timezone"]')
            ?.getAttribute('content') || 'UTC'
    );
}
