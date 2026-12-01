'use strict';

const CACHE_NAME = 'evermeals-static-v1';
const STATIC_ASSETS = [
  'favicon.ico',
  'assets/app.css',
  'assets/app.js',
  'assets/evermeals-app-icon.svg',
  'assets/evermeals-mark.svg',
  'assets/icons/evermeals-192.png',
  'assets/icons/evermeals-512.png',
  'manifest.json',
  'offline.html',
];
const scopeUrl = new URL(self.registration.scope);
const staticUrls = STATIC_ASSETS.map((asset) => new URL(asset, scopeUrl).href);
const staticPaths = new Set(
  staticUrls.map((asset) => new URL(asset).pathname)
);
const offlineUrl = new URL('offline.html', scopeUrl).href;

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME)
      .then((cache) => cache.addAll(staticUrls))
      .then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys
        .filter((key) => key.startsWith('evermeals-static-') && key !== CACHE_NAME)
        .map((key) => caches.delete(key))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const request = event.request;
  const requestUrl = new URL(request.url);
  if (request.method !== 'GET' || requestUrl.origin !== scopeUrl.origin) {
    return;
  }

  if (request.mode === 'navigate') {
    event.respondWith(
      fetch(request).catch(async () => (await caches.match(offlineUrl)) || Response.error())
    );
    return;
  }
  if (!staticPaths.has(requestUrl.pathname)) return;

  event.respondWith(
    caches.open(CACHE_NAME).then(async (cache) => {
      const cachedResponse = await cache.match(request);
      if (cachedResponse) return cachedResponse;

      const response = await fetch(request);
      if (response.ok) await cache.put(request, response.clone());
      return response;
    })
  );
});
