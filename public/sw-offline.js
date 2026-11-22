// Imported by the generated service worker. A failed page navigation shows the
// static offline page; nothing else is ever stored or intercepted.
self.addEventListener('fetch', (event) => {
    if (event.request.mode !== 'navigate') {
        return;
    }

    event.respondWith(
        fetch(event.request).catch(() => caches.match('/offline.html')),
    );
});
