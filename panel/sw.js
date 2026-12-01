const CACHE_NAME = 'typper-pwa-v2';

self.addEventListener('install', event => {
  self.skipWaiting();
});

self.addEventListener('activate', event => {
  event.waitUntil(
    caches.keys().then(cacheNames => {
      return Promise.all(
        cacheNames.filter(name => name !== CACHE_NAME).map(name => caches.delete(name))
      );
    })
  );
  self.clients.claim();
});

self.addEventListener('fetch', event => {
  // manifest.json always comes from the network: the installed app needs its latest name and icons
  if (new URL(event.request.url).pathname.endsWith('/manifest.json')) {
    return;
  }
  // Simple network-first approach, or just let network pass through for a simple installation
  event.respondWith(
    fetch(event.request).catch(() => {
      return caches.match(event.request);
    })
  );
});
