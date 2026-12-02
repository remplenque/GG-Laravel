/*
 * Service worker de Go Gym (PWA).
 *
 * - Páginas (HTML): siempre desde la red, para que los datos estén al día y
 *   nada de la cuenta quede guardado en el teléfono. Sin conexión se muestra
 *   /offline.html.
 * - Assets de Vite (/build/…, llevan hash en el nombre, fuentes incluidas)
 *   e íconos: primero el caché, así la app abre rápido y sin descargar de
 *   nuevo.
 * - POST (guardar, coach…) y todo lo demás pasa directo a la red.
 *
 * Al cambiar este archivo, los íconos, el manifest u offline.html, subir
 * VERSION: el navegador instala el nuevo service worker y borra los cachés
 * de la versión anterior.
 */
const VERSION = 'v3';
const ESTATICO = `gogym-estatico-${VERSION}`;
const RUNTIME = `gogym-runtime-${VERSION}`;
const MAX_RUNTIME = 80;

const PRECACHE = [
    '/offline.html',
    '/manifest.webmanifest',
    '/logo.svg',
    '/favicon.ico',
    '/icono-192.png',
    '/icono-512.png',
    '/icono-maskable-192.png',
    '/apple-touch-icon.png',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(ESTATICO)
            .then((cache) => cache.addAll(PRECACHE))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((claves) => Promise.all(
                claves
                    .filter((clave) => clave.startsWith('gogym-') && clave !== ESTATICO && clave !== RUNTIME)
                    .map((clave) => caches.delete(clave)),
            ))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    if (request.method !== 'GET') {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match('/offline.html')));
        return;
    }

    const url = new URL(request.url);
    const propio = url.origin === self.location.origin;
    const estatico = propio && (url.pathname.startsWith('/build/') || PRECACHE.includes(url.pathname));
    if (estatico) {
        event.respondWith(primeroCache(request));
    }
});

async function primeroCache(request) {
    const guardada = await caches.match(request);
    if (guardada) {
        return guardada;
    }

    const respuesta = await fetch(request);
    if (respuesta.ok) {
        const cache = await caches.open(RUNTIME);
        await cache.put(request, respuesta.clone());
        recortar(cache);
    }

    return respuesta;
}

/* Cada deploy trae assets con hash nuevo: se borran los más viejos. */
async function recortar(cache) {
    const claves = await cache.keys();
    for (const clave of claves.slice(0, Math.max(0, claves.length - MAX_RUNTIME))) {
        await cache.delete(clave);
    }
}
