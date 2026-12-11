
// Ruta base derivada de la ubicación del propio service worker (p. ej. "/POSSystemKalli/").
// Así la PWA funciona en cualquier carpeta o dominio configurado en APP_URL.
const BASE = self.location.pathname.replace(/sw\.js$/, '');

const CACHE_NAME = 'kalli-pos-v2.0.1';
const STATIC_CACHE = 'static-v2.0.1';
const DYNAMIC_CACHE = 'dynamic-v2.0.1';

// Archivos locales que se precargan (si uno da 404 la instalación falla).
// Todo es local: la app no depende de internet.
const STATIC_ASSETS = [
  BASE + 'offline.html',
  BASE + 'js/auth.js',
  BASE + 'js/pwa.js',
  BASE + 'assets/css/tokens.css',
  BASE + 'assets/css/layout.css',
  BASE + 'assets/css/navbar.css',
  BASE + 'assets/css/components.css',
  BASE + 'assets/css/frontend-views.css',
  BASE + 'assets/vendor/tailwind/tailwind.css',
  BASE + 'assets/vendor/fonts/fonts.css',
  BASE + 'assets/vendor/fonts/montserrat-latin-wght-normal.woff2',
  BASE + 'assets/vendor/fonts/inter-latin-wght-normal.woff2',
  BASE + 'assets/vendor/bootstrap-icons/bootstrap-icons.min.css',
  BASE + 'assets/vendor/bootstrap-icons/fonts/bootstrap-icons.woff2',
  BASE + 'assets/vendor/sweetalert2/sweetalert2.all.min.js'
];

// Archivos que se cachean dinámicamente
const DYNAMIC_ASSETS = [
  BASE + 'views/',
  BASE + 'api/',
  BASE + 'controllers/',
  BASE + 'assets/img/'
];

// Install event - Cachear archivos estáticos
self.addEventListener('install', event => {
  console.log('🚀 Service Worker: Installing...');
  
  event.waitUntil(
    caches.open(STATIC_CACHE)
      .then(cache => {
        console.log('📦 Service Worker: Caching static assets');
        return cache.addAll(STATIC_ASSETS);
      })
      .then(() => {
        console.log('✅ Service Worker: Static assets cached');
        return self.skipWaiting();
      })
      .catch(error => {
        console.error('❌ Service Worker: Error caching static assets:', error);
      })
  );
});

// Activate event - Limpiar cachés antiguos
self.addEventListener('activate', event => {
  console.log('🔄 Service Worker: Activating...');
  
  event.waitUntil(
    caches.keys()
      .then(keys => {
        return Promise.all(
          keys.map(key => {
            if (key !== STATIC_CACHE && key !== DYNAMIC_CACHE) {
              console.log('🗑️ Service Worker: Deleting old cache:', key);
              return caches.delete(key);
            }
          })
        );
      })
      .then(() => {
        console.log('✅ Service Worker: Activated');
        return self.clients.claim();
      })
  );
});

// Fetch event - Estrategia de caché
self.addEventListener('fetch', event => {
  const { request } = event;
  const url = new URL(request.url);
  
  // Skip non-GET requests
  if (request.method !== 'GET') {
    return;
  }
  
  // Skip Chrome extensions
  if (url.protocol === 'chrome-extension:') {
    return;
  }

  // No cachear páginas HTML ni endpoints dinámicos; deben ser frescos siempre
  if (shouldBypassCache(request)) {
    event.respondWith(networkFirst(request));
    return;
  }
  
  // Solo cachear assets estáticos y recursos externos
  event.respondWith(cacheFirst(request));
});

function shouldBypassCache(request) {
  const url = new URL(request.url);
  const accept = request.headers.get('accept') || '';

  return request.mode === 'navigate' ||
    accept.includes('text/html') ||
    url.pathname.includes('/api/') ||
    url.pathname.includes('/controllers/') ||
    url.pathname.includes('/auth/') ||
    url.pathname.endsWith('.php');
}

// Estrategia Network First para páginas y APIs dinámicas
async function networkFirst(request) {
  const url = new URL(request.url);

  try {
    // Pasar el request tal cual: las navegaciones usan redirect 'manual' y
    // devuelven 'opaqueredirect' (p. ej. el 302 a login.php). Cualquier
    // respuesta del servidor (redirect, 4xx, 5xx) se entrega sin tocar;
    // solo se recurre a la caché cuando no hay red.
    return await fetch(request);
  } catch (error) {
    console.error('❌ Network first failed:', url.pathname, error);
  }

  const cachedResponse = await caches.match(request);
  if (cachedResponse) {
    return cachedResponse;
  }

  if ((request.headers.get('accept') || '').includes('text/html')) {
    const offline = await caches.match(BASE + 'offline.html');
    return offline || new Response('App offline. Revisa tu conexión.', {
      status: 503,
      statusText: 'Service Unavailable',
      headers: { 'Content-Type': 'text/plain; charset=utf-8' }
    });
  }

  return new Response('No disponible', { status: 503, statusText: 'Service Unavailable' });
}

// Estrategia Cache First con Network Fallback para archivos estáticos
async function cacheFirst(request) {
  const url = new URL(request.url);
  
  try {
    const cachedResponse = await caches.match(request);
    if (cachedResponse) {
      console.log('📦 Cache hit:', url.pathname);
      if (isStaticAsset(request)) {
        updateCache(request);
      }
      return cachedResponse;
    }
    
    console.log('🌐 Network request:', url.pathname);
    const networkResponse = await fetch(request, { cache: 'no-store' });
    
    if (networkResponse.ok) {
      await updateCache(request, networkResponse.clone());
    }
    
    return networkResponse;
  } catch (error) {
    console.error('❌ Fetch error:', error);
    
    if ((request.headers.get('accept') || '').includes('text/html')) {
      const offline = await caches.match(BASE + 'offline.html');
      return offline || new Response('App offline. Revisa tu conexión.', {
        status: 503,
        statusText: 'Service Unavailable',
        headers: { 'Content-Type': 'text/plain; charset=utf-8' }
      });
    }
    
    if ((request.headers.get('accept') || '').includes('image')) {
      return new Response(
        '<svg xmlns="http://www.w3.org/2000/svg" width="200" height="200" viewBox="0 0 200 200"><rect width="200" height="200" fill="#f3f4f6"/><text x="100" y="100" text-anchor="middle" fill="#6b7280" font-family="Arial" font-size="14">Imagen no disponible</text></svg>',
        { headers: { 'Content-Type': 'image/svg+xml' } }
      );
    }
    
    throw error;
  }
}

// Verificar si es un archivo estático
function isStaticAsset(request) {
  const url = new URL(request.url);
  if (url.pathname.includes('/api/') || url.pathname.includes('/controllers/') || url.pathname.includes('/auth/')) {
    return false;
  }
  return STATIC_ASSETS.some(asset => url.pathname.includes(asset)) ||
         url.hostname !== location.hostname; // CDN assets
}

// Actualizar caché
async function updateCache(request, response = null) {
  const url = new URL(request.url);
  const cacheName = isStaticAsset(request) ? STATIC_CACHE : DYNAMIC_CACHE;
  
  try {
    const cache = await caches.open(cacheName);
    
    if (response) {
      await cache.put(request, response);
      console.log('💾 Cached:', url.pathname);
    } else {
      const networkResponse = await fetch(request, { cache: 'no-store' });
      if (networkResponse.ok) {
        await cache.put(request, networkResponse.clone());
        console.log('💾 Updated cache:', url.pathname);
      }
      return networkResponse;
    }
  } catch (error) {
    console.error('❌ Cache update error:', error);
  }
}

// Manejar mensajes del cliente
self.addEventListener('message', event => {
  if (event.data && event.data.type === 'SKIP_WAITING') {
    self.skipWaiting();
  }
  
  if (event.data && event.data.type === 'GET_VERSION') {
    event.ports[0].postMessage({ version: CACHE_NAME });
  }
  
  if (event.data && event.data.type === 'CLEAR_CACHE') {
    caches.keys().then(keys => {
      return Promise.all(keys.map(key => caches.delete(key)));
    }).then(() => {
      event.ports[0].postMessage({ success: true });
    });
  }
});

// Sincronización en segundo plano
self.addEventListener('sync', event => {
  if (event.tag === 'background-sync') {
    event.waitUntil(doBackgroundSync());
  }
});

async function doBackgroundSync() {
  console.log('🔄 Background sync triggered');
  // Aquí puedes implementar sincronización de datos pendientes
}

// Push notifications (opcional)
self.addEventListener('push', event => {
  const options = {
    body: event.data ? event.data.text() : 'Nueva notificación de POS',
    icon: BASE + 'assets/icons/icon-192x192.png',
    badge: BASE + 'assets/icons/badge-72x72.png',
    vibrate: [100, 50, 100],
    data: {
      dateOfArrival: Date.now(),
      primaryKey: 1
    },
    actions: [
      {
        action: 'explore',
        title: 'Ver',
        icon: BASE + 'assets/icons/checkmark.png'
      },
      {
        action: 'close',
        title: 'Cerrar',
        icon: BASE + 'assets/icons/xmark.png'
      }
    ]
  };
  
  event.waitUntil(
    self.registration.showNotification('Kalli Jaguar POS', options)
  );
});

// Manejar clics en notificaciones
self.addEventListener('notificationclick', event => {
  event.notification.close();
  
  if (event.action === 'explore') {
    event.waitUntil(
      clients.openWindow(BASE)
    );
  }
});

console.log('🎯 Service Worker: Loaded successfully');
