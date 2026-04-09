// Service worker for HAM Radio Activation Cockpit PWA
// Scoped to /dashboard/cockpit — handles caching and offline fallback

const CACHE_NAME = 'activation-cockpit-v2';
const urlsToCache = [
  '/dashboard/cockpit',
  '/css/app.css',
  '/js/app.js',
  '/favicon.ico',
  '/racs_logo.png'
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME)
      .then((cache) => cache.addAll(urlsToCache))
  );
});

self.addEventListener('fetch', (event) => {
  // Only handle requests within our scope
  const url = new URL(event.request.url);
  if (!url.pathname.startsWith('/dashboard/cockpit')) {
    // Let non-cockpit requests pass through to the network untouched
    return;
  }

  event.respondWith(
    fetch(event.request)
      .then((response) => {
        // Cache successful responses
        if (response && response.status === 200 && response.type === 'basic') {
          const responseToCache = response.clone();
          caches.open(CACHE_NAME).then((cache) => {
            cache.put(event.request, responseToCache);
          });
        }
        return response;
      })
      .catch(() => {
        // Offline fallback: serve cached cockpit page
        return caches.match('/dashboard/cockpit');
      })
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((cacheNames) => {
      return Promise.all(
        cacheNames
          .filter((name) => name !== CACHE_NAME)
          .map((name) => caches.delete(name))
      );
    })
  );
});
