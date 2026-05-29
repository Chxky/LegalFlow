// service-worker.js
const CACHE_NAME = 'legalflow-cache-v1';
const OFFLINE_URL = '/offline.html';
const ASSETS_TO_CACHE = [
  '/',
  '/index.php',
  '/assets/css/styles.css',
  '/assets/js/app.js',
  '/manifest.json',
  // Add other core assets as needed
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => {
      return cache.addAll([...ASSETS_TO_CACHE, OFFLINE_URL]);
    })
  );
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((cacheNames) => {
      return Promise.all(
        cacheNames.map((cache) => {
          if (cache !== CACHE_NAME) {
            return caches.delete(cache);
          }
        })
      );
    })
  );
  self.clients.claim();
});

self.addEventListener('fetch', (event) => {
  if (event.request.method !== 'GET') return;
  // Network first for API calls
  if (event.request.url.includes('/api/')) {
    event.respondWith(fetch(event.request).catch(() => caches.match(event.request)));
    return;
  }
  // Cache falling back to network for other requests
  event.respondWith(
    caches.match(event.request).then((response) => {
      return response || fetch(event.request).then((networkResponse) => {
        return caches.open(CACHE_NAME).then((cache) => {
          cache.put(event.request, networkResponse.clone());
          return networkResponse;
        });
      });
    })
  );
});

// Background Sync for pending POST requests (e.g., appointments, audit logs)
self.addEventListener('sync', (event) => {
  if (event.tag === 'legalflow-sync') {
    event.waitUntil(syncPendingRequests());
  }
});

async function syncPendingRequests() {
  // Retrieve pending requests from IndexedDB (using idb library in app.js)
  // This is a placeholder – actual logic resides in app.js which stores pending payloads.
  // Here we just log for debugging.
  console.log('Running background sync for pending LegalFlow requests');
}
