const MANKAI_PORTAL_SW_VERSION = self.mankaiPortalSw.version;
const CACHE_PREFIX = "cp-portal-pwa-assets-";
const MANKAI_OFFLINE_URL = self.mankaiPortalSw.offlineUrl;
const MANKAI_PLUGIN_PATH = self.mankaiPortalSw.pluginPath;
const MANKAI_REST_PATH = self.mankaiPortalSw.restPath || "/wp-json/";
self.addEventListener("install", function(e) {
  self.skipWaiting();
  if (MANKAI_OFFLINE_URL) {
    e.waitUntil(
      caches.open(CACHE_PREFIX + MANKAI_PORTAL_SW_VERSION).then(function(cache) {
        return cache.add(
          new Request(MANKAI_OFFLINE_URL, {
            cache: "reload"
          })
        ).catch(function() {
        });
      })
    );
  }
});
self.addEventListener("activate", function(e) {
  const cacheName = CACHE_PREFIX + MANKAI_PORTAL_SW_VERSION;
  e.waitUntil(
    caches.keys().then(function(keys) {
      return Promise.all(
        keys.filter(function(k) {
          return k.indexOf("cp-portal-pwa-assets-") === 0 && k !== cacheName;
        }).map(function(k) {
          return caches.delete(k);
        })
      );
    }).then(function() {
      return self.clients.claim();
    })
  );
});
self.addEventListener("fetch", function(event) {
  const req = event.request;
  if (req.method !== "GET") {
    return;
  }
  let url;
  try {
    url = new URL(req.url);
  } catch {
    return;
  }
  if (url.origin !== self.location.origin) {
    return;
  }
  const path = url.pathname;
  if (path.indexOf("admin-ajax.php") !== -1 || path.indexOf("admin-post.php") !== -1 || path.indexOf(MANKAI_REST_PATH) === 0) {
    return;
  }
  if (req.mode === "navigate") {
    if (MANKAI_OFFLINE_URL) {
      event.respondWith(
        fetch(req).catch(function() {
          return caches.open(CACHE_PREFIX + MANKAI_PORTAL_SW_VERSION).then(function(cache) {
            return cache.match(MANKAI_OFFLINE_URL).then(function(page) {
              return page || Response.error();
            });
          });
        })
      );
    }
    return;
  }
  const isStatic = /\.(css|js|mjs|woff2?)(\?.*)?$/i.test(path);
  const isOurs = path.indexOf(MANKAI_PLUGIN_PATH) !== -1;
  if (!isStatic || !isOurs) {
    return;
  }
  const cacheName = CACHE_PREFIX + MANKAI_PORTAL_SW_VERSION;
  event.respondWith(
    caches.open(cacheName).then(function(cache) {
      return cache.match(req).then(function(cached) {
        const fetchPromise = fetch(req).then(function(response) {
          if (response && response.status === 200) {
            try {
              cache.put(req, response.clone());
            } catch {
            }
          }
          return response;
        }).catch(function() {
          return cached;
        });
        return cached || fetchPromise;
      });
    })
  );
});
