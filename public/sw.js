self.addEventListener('push', (event) => {
    let payload = {};
    try {
        payload = event.data ? event.data.json() : {};
    } catch {
        payload = { body: event.data ? event.data.text() : '' };
    }

    const title = payload.title || '5Santim update';
    const options = {
        body: payload.body || '',
        icon: '/images/brand/favicon-64x64.png',
        badge: '/images/brand/favicon-64x64.png',
        tag: payload.tag || `5santim-notification-${payload.id || 'update'}`,
        data: { url: payload.url || '/notifications' },
        renotify: false,
    };

    event.waitUntil((async () => {
        await self.registration.showNotification(title, options);
        const clients = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        for (const client of clients) {
            client.postMessage({ type: '5santim-push', payload });
        }
    })());
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const requested = event.notification.data?.url || '/notifications';
    event.waitUntil((async () => {
        let target = new URL('/notifications', self.location.origin);
        try {
            const candidate = new URL(requested, self.location.origin);
            if (candidate.origin === self.location.origin) target = candidate;
        } catch {
            // Use the safe in-site notification page.
        }

        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        for (const client of windows) {
            if (new URL(client.url).origin === self.location.origin) {
                await client.navigate(target.href);
                return client.focus();
            }
        }

        return self.clients.openWindow(target.href);
    })());
});
