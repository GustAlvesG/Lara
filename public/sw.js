/*
 * Service worker do Lara (28/12/2026): só mostra a notificação push no
 * computador e abre a tela ao clicar. Não guarda cache nem intercepta
 * requisições. Fica na raiz para valer para o Lara inteiro.
 * Ver docs/funcionalidades/notificacoes-push.md.
 */
self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (event) { event.waitUntil(self.clients.claim()); });

self.addEventListener('push', function (event) {
    var d = {};
    try { d = event.data ? event.data.json() : {}; } catch (_) { d = { body: event.data ? event.data.text() : '' }; }

    event.waitUntil(self.registration.showNotification(d.title || 'O Lara', {
        body: d.body || '',
        icon: d.icon,
        tag: d.tag,
        renotify: !!d.tag,
        requireInteraction: !!d.requireInteraction,
        data: d.data || {},
    }));
});

self.addEventListener('notificationclick', function (event) {
    event.notification.close();
    var url = new URL((event.notification.data && event.notification.data.url) || '/', self.location.origin).href;

    event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
        // Já tem o Lara aberto: usa a mesma janela.
        for (var i = 0; i < list.length; i++) {
            var client = list[i];
            if (new URL(client.url).origin === self.location.origin && 'focus' in client) {
                return client.focus().then(function (c) {
                    return c && 'navigate' in c ? c.navigate(url).catch(function () { return self.clients.openWindow(url); }) : self.clients.openWindow(url);
                });
            }
        }
        return self.clients.openWindow(url);
    }));
});
