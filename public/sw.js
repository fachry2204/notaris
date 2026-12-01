const CACHE_NAME = "notaris-offline-v2";
const offlineUrl = new URL("pwa/offline.html", self.registration.scope).href;
self.addEventListener("install", (event) => {
    event.waitUntil(caches.open(CACHE_NAME).then((cache) => cache.add(offlineUrl)));
    self.skipWaiting();
});
self.addEventListener("activate", (event) => {
    event.waitUntil(Promise.all([
        caches.keys().then((keys) => Promise.all(keys.filter((key) => key.startsWith("notaris-offline-") && key !== CACHE_NAME).map((key) => caches.delete(key)))),
        self.clients.claim(),
    ]));
});
self.addEventListener("fetch", (event) => {
    if (event.request.mode !== "navigate" || event.request.method !== "GET") return;
    event.respondWith(fetch(event.request).catch(() => caches.match(offlineUrl)));
});

// Notifikasi Web Push untuk admin dan pimpinan.
self.addEventListener("push", (event) => {
    let data = { title: "Notaris Digital", body: "Ada pembaruan baru.", url: "/dashboard/notifications" };
    try { if (event.data) data = { ...data, ...event.data.json() }; } catch (_) { /* payload tidak valid: pakai teks default */ }
    event.waitUntil(self.registration.showNotification(data.title, {
        body: data.body,
        icon: "/favicon.ico",
        badge: "/favicon.ico",
        tag: data.url || "notaris-notification",
        data: { url: data.url || "/dashboard/notifications" },
    }));
});
self.addEventListener("notificationclick", (event) => {
    event.notification.close();
    const target = new URL(event.notification.data?.url || "/dashboard/notifications", self.registration.scope).href;
    event.waitUntil(self.clients.matchAll({ type: "window", includeUncontrolled: true }).then((clients) => {
        const open = clients.find((client) => client.url === target) || clients[0];
        if (open) { open.focus(); return open.navigate ? open.navigate(target) : undefined; }
        return self.clients.openWindow(target);
    }));
});
