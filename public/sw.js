'use strict';

const CACHE_VERSION = 'v9';
const CACHE_NAME = `dienstplan-${CACHE_VERSION}`;

// CSS and JavaScript are not listed: their links contain a version (app/Assets.php), they are stored when a page uses them
const PRECACHE_ASSETS = [
    '/icons/icon-192.png',
    '/icons/icon-512.png',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME).then((cache) => cache.addAll(
            //past the HTTP cache of the browser, otherwise an old file could get into the new cache
            PRECACHE_ASSETS.map((url) => new Request(url, { cache: 'reload' }))
        ))
    );
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((cacheNames) =>
            Promise.all(
                cacheNames
                    .filter((name) => name.startsWith('dienstplan-') && name !== CACHE_NAME)
                    .map((name) => caches.delete(name))
            )
        )
    );
    self.clients.claim();
});

// Push notifications, sent by app/Notifications/PushMessage.php
self.addEventListener('push', (event) => {
    let message = {};
    try {
        message = event.data.json() || {};
    } catch (e) {
        // no readable data: browsers still expect a notification for every push
    }

    event.waitUntil(self.registration.showNotification(message.title || 'Dienstplan', {
        body: message.body || (message.title ? '' : 'Es gibt etwas Neues.'),
        tag: message.tag,
        renotify: !!message.tag, // also audible if it replaces an older one
        data: message.data,
        icon: '/icons/icon-192.png',
        lang: 'de',
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    // only pages of our own origin
    let url = new URL('/', self.location.origin);
    try {
        const target = new URL(event.notification.data.url, self.location.origin);
        if (target.origin === self.location.origin) url = target;
    } catch (e) {
        // no target
    }
    event.waitUntil(self.clients.openWindow(url.href));
});

self.addEventListener('fetch', (event) => {
    if (event.request.method !== 'GET') return;

    const url = new URL(event.request.url);

    // Only handle requests to our own origin
    if (url.origin !== self.location.origin) return;

    // Profile pictures are private and must not stay in this cache after the logout
    if (/^\/user\/\d+\/picture\//.test(url.pathname)) return;

    const isHtmlRequest = event.request.headers.get('accept')?.includes('text/html');

    if (isHtmlRequest) {
        // Network-first for HTML: always try to load fresh content
        event.respondWith(
            fetch(event.request).catch(() => caches.match(event.request))
        );
        return;
    }

    // Cache-first for static assets (CSS, JS, images, fonts)
    event.respondWith(
        caches.match(event.request).then((cached) => {
            if (cached) return cached;

            return fetch(event.request).then((response) => {
                if (!response.ok) return response;

                const clone = response.clone();
                caches.open(CACHE_NAME).then(async (cache) => {
                    // only keep the newest version of a file
                    if (url.searchParams.has('v')) await cache.delete(event.request, { ignoreSearch: true });
                    return cache.put(event.request, clone);
                });
                return response;
            });
        })
    );
});
