const CACHE_NAME = "sign-up-cache-v1";
const urlsToCache = [
    "/Tugas_AKHIR_KESYA/",
    "/Tugas_AKHIR_KESYA/index.html",
    "/Tugas_AKHIR_KESYA/css/style.css",
    "/Tugas_AKHIR_KESYA/fonts/material-icon/css/material-design-iconic-font.min.css",
    "/Tugas_AKHIR_KESYA/vendor/jquery/jquery.min.js",
    "/Tugas_AKHIR_KESYA/js/main.js",
    "/Tugas_AKHIR_KESYA/images/signup-image.jpg"
];

// Install Service Worker
self.addEventListener('install', event => {
    event.waitUntil(
      caches.open(CACHE_NAME)
        .then(cache => {
          return cache.addAll(urlsToCache)
            .catch(error => {
              console.error('Failed to cache resources:', error);
            });
        })
    );
  });

// Cache and fetch
self.addEventListener("fetch", event => {
    event.respondWith(
        caches.match(event.request).then(response => {
            return response || fetch(event.request);
        })
    );
});

// Update Service Worker
self.addEventListener("activate", event => {
    const cacheWhitelist = [CACHE_NAME];
    event.waitUntil(
        caches.keys().then(cacheNames =>
            Promise.all(
                cacheNames.map(cacheName => {
                    if (!cacheWhitelist.includes(cacheName)) {
                        return caches.delete(cacheName);
                    }
                })
            )
        )
    );
});
