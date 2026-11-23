// Imported by the generated service worker. A failed page navigation shows the
// static offline page; nothing else is ever stored or intercepted.
// ignoreSearch: Workbox stores precache entries as /offline.html?__WB_REVISION__=<rev>.
self.addEventListener('fetch', (event) => {
    if (event.request.mode !== 'navigate') {
        return;
    }

    event.respondWith(
        fetch(event.request).catch(async () => {
            const page = await caches.match('/offline.html', {
                ignoreSearch: true,
            });

            return (
                page ??
                new Response('offline', {
                    status: 503,
                    headers: { 'Content-Type': 'text/plain; charset=utf-8' },
                })
            );
        }),
    );
});
