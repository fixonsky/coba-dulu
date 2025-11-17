const CACHE_NAME = 'sewa-kostum-v1.0.0';
const STATIC_CACHE = 'static-v1';
const DYNAMIC_CACHE = 'dynamic-v1';

// Files yang akan di-cache segera saat install
const STATIC_FILES = [
    './',
    './index.php',
    './cart.php',
    './checkout.php',
    './detail.php',
    './shop.php',
    './contact.php',
    './manifest.json',
    
    // CSS Files
    './vendor/bootstrap/css/bootstrap.min.css',
    './fonts/font-awesome-4.7.0/css/font-awesome.min.css',
    './fonts/iconic/css/material-design-iconic-font.min.css',
    './css/util.css',
    './css/main.css',
    
    // JS Files
    './vendor/jquery/jquery-3.2.1.min.js',
    './vendor/bootstrap/js/bootstrap.min.js',
    './vendor/animsition/js/animsition.min.js',
    './vendor/slick/slick.min.js',
    './js/main.js',
    
    // Images
    './images/icons/favicon.png'
];

// URL yang membutuhkan data fresh dari network
const NETWORK_FIRST_URLS = [
    '/index.php',
    '/cart.php',
    '/checkout.php',
    '/detail.php',
    '/shop.php',
    '/get_',
    '/proses_',
    '/api/',
    '.php'
];

// Install Service Worker
self.addEventListener('install', event => {
    console.log('Service Worker installing...');
    event.waitUntil(
        caches.open(STATIC_CACHE)
            .then(cache => {
                console.log('Precaching static files...');
                return cache.addAll(STATIC_FILES.map(url => new Request(url, {
                    cache: 'reload'
                })));
            })
            .catch(err => {
                console.error('Cache install failed:', err);
            })
    );
    self.skipWaiting();
});

// Activate Service Worker
self.addEventListener('activate', event => {
    console.log('Service Worker activating...');
    event.waitUntil(
        caches.keys().then(cacheNames => {
            return Promise.all(
                cacheNames.map(cacheName => {
                    if (cacheName !== STATIC_CACHE && cacheName !== DYNAMIC_CACHE) {
                        console.log('Deleting old cache:', cacheName);
                        return caches.delete(cacheName);
                    }
                })
            );
        })
    );
    self.clients.claim();
});

// Fetch event dengan strategi yang berbeda
self.addEventListener('fetch', event => {
    const requestUrl = new URL(event.request.url);
    
    // Skip non-GET requests
    if (event.request.method !== 'GET') {
        return;
    }
    
    // Skip external requests
    if (!requestUrl.origin.includes(location.origin)) {
        return;
    }
    
    // Network first untuk PHP files dan API calls
    if (NETWORK_FIRST_URLS.some(url => requestUrl.pathname.includes(url))) {
        event.respondWith(networkFirst(event.request));
    }
    // Cache first untuk static assets (CSS, JS, images)
    else if (requestUrl.pathname.match(/\.(css|js|png|jpg|jpeg|gif|svg|ico|woff|woff2|ttf|eot)$/)) {
        event.respondWith(cacheFirst(event.request));
    }
    // Stale while revalidate untuk HTML pages
    else {
        event.respondWith(staleWhileRevalidate(event.request));
    }
});

// Network first strategy - untuk data yang harus fresh
async function networkFirst(request) {
    try {
        const networkResponse = await fetch(request);
        if (networkResponse.ok) {
            const cache = await caches.open(DYNAMIC_CACHE);
            cache.put(request, networkResponse.clone());
        }
        return networkResponse;
    } catch (error) {
        console.log('Network failed, trying cache:', error);
        const cachedResponse = await caches.match(request);
        if (cachedResponse) {
            return cachedResponse;
        }
        
        // Return offline page untuk navigation requests
        if (request.mode === 'navigate') {
            return caches.match('./offline.html') || 
                   new Response('Offline - Tidak ada koneksi internet', {
                       status: 200,
                       headers: { 'Content-Type': 'text/html' }
                   });
        }
        throw error;
    }
}

// Cache first strategy - untuk static files
async function cacheFirst(request) {
    const cachedResponse = await caches.match(request);
    if (cachedResponse) {
        return cachedResponse;
    }
    
    try {
        const networkResponse = await fetch(request);
        if (networkResponse.ok) {
            const cache = await caches.open(STATIC_CACHE);
            cache.put(request, networkResponse.clone());
        }
        return networkResponse;
    } catch (error) {
        console.log('Cache and network failed for:', request.url);
        throw error;
    }
}

// Stale while revalidate strategy - untuk HTML pages
async function staleWhileRevalidate(request) {
    const cache = await caches.open(DYNAMIC_CACHE);
    const cachedResponse = await cache.match(request);
    
    const fetchPromise = fetch(request).then(networkResponse => {
        if (networkResponse.ok) {
            cache.put(request, networkResponse.clone());
        }
        return networkResponse;
    }).catch(err => {
        console.log('Network request failed:', err);
        return cachedResponse;
    });
    
    return cachedResponse || fetchPromise;
}

// Background sync untuk form submissions (opsional)
self.addEventListener('sync', event => {
    if (event.tag === 'background-sync') {
        event.waitUntil(doBackgroundSync());
    }
});

async function doBackgroundSync() {
    console.log('Background sync triggered');
    // Implementasi sync data ketika online kembali
}

// Push notifications (opsional)
self.addEventListener('push', event => {
    const options = {
        body: event.data ? event.data.text() : 'Notifikasi baru dari Sewa Kostum',
        icon: './images/icons/icon-192x192.png',
        badge: './images/icons/icon-72x72.png',
        vibrate: [200, 100, 200],
        data: {
            dateOfArrival: Date.now(),
            primaryKey: 1
        },
        actions: [
            {
                action: 'explore',
                title: 'Lihat Sekarang',
                icon: './images/icons/icon-96x96.png'
            },
            {
                action: 'close',
                title: 'Tutup',
                icon: './images/icons/icon-96x96.png'
            }
        ]
    };
    
    event.waitUntil(
        self.registration.showNotification('Sewa Kostum', options)
    );
});

// Handle notification clicks
self.addEventListener('notificationclick', event => {
    event.notification.close();
    
    if (event.action === 'explore') {
        event.waitUntil(
            clients.openWindow('./')
        );
    }
});

// Handle notification close
self.addEventListener('notificationclose', event => {
    console.log('Notification closed:', event.notification.tag);
});

// Message handler untuk komunikasi dengan main thread
self.addEventListener('message', event => {
    if (event.data && event.data.action === 'skipWaiting') {
        self.skipWaiting();
    }
});