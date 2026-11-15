const MANKAI_STAFF_SW_VERSION = self.mankaiStaffSw.version;
const CACHE_PREFIX = "cp-mankai-admin-assets-";
const ADMIN_PHP_PATH = self.mankaiStaffSw.adminPhpPath;
const MANKAI_OFFLINE_URL = self.mankaiStaffSw.offlineUrl;
const MANKAI_PLACEHOLDER_URL = self.mankaiStaffSw.placeholderUrl;
function mankaiStaffSwPrecache(cache, urls) {
  let chain = Promise.resolve();
  urls.forEach(function(one) {
    chain = chain.then(function() {
      return cache.add(new Request(one, { cache: "reload" })).catch(function() {
      });
    });
  });
  return chain;
}
function mankaiStaffSwNavigate(event, url, req) {
  const page = url.searchParams.get("page");
  if (page !== "mankai") {
    return;
  }
  if (self.mankaiSwOffline && self.mankaiSwOffline.navigate) {
    self.mankaiSwOffline.navigate(event, url);
    return;
  }
  event.respondWith(
    fetch(req).catch(function() {
      if (!MANKAI_OFFLINE_URL) {
        return Response.error();
      }
      return caches.match(MANKAI_OFFLINE_URL).then(function(cached) {
        return cached || Response.error();
      });
    })
  );
}
function mankaiStaffSwStaticAllowed(path) {
  const isStatic = /\.(css|js|mjs|woff2?|ttf|otf|png|jpe?g|gif|webp|svg|ico)$/i.test(
    path
  );
  if (!isStatic) {
    return false;
  }
  return path.indexOf("/wp-content/plugins/") !== -1 || // Copies of the plugin's CSS and JS in uploads (src/core/static-mirror.php).
  path.indexOf("/mankai-crm-static/") !== -1 || path.indexOf("/wp-includes/js/") !== -1 || path.indexOf("/wp-includes/css/") !== -1 || path.indexOf("/wp-admin/css/") !== -1 || path.indexOf("/wp-admin/js/") !== -1;
}
function mankaiStaffSwStatic(event, req, path) {
  if (!mankaiStaffSwStaticAllowed(path)) {
    return;
  }
  const cacheName = CACHE_PREFIX + MANKAI_STAFF_SW_VERSION;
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
}
function mankaiStaffSwReadAttr(tag, name) {
  const found = new RegExp(
    "(?:^|\\s)" + name + `\\s*=\\s*(['"])([\\s\\S]*?)\\1`,
    "i"
  ).exec(tag);
  if (!found) {
    return "";
  }
  return found[2].replace(/&#038;/g, "&").replace(/&amp;/g, "&");
}
function mankaiStaffSwLinkAsset(tag) {
  const rel = mankaiStaffSwReadAttr(tag, "rel").toLowerCase().split(/\s+/);
  if (rel.indexOf("stylesheet") !== -1 || rel.indexOf("modulepreload") !== -1) {
    return mankaiStaffSwReadAttr(tag, "href");
  }
  if (rel.indexOf("preload") === -1) {
    return "";
  }
  const kind = mankaiStaffSwReadAttr(tag, "as").toLowerCase();
  if (kind === "script" || kind === "style") {
    return mankaiStaffSwReadAttr(tag, "href");
  }
  return "";
}
function mankaiStaffSwQuotedAssets(html, found, seen, pageUrl) {
  const blocks = String(html || "").match(/<script\b[^>]*>[\s\S]*?<\/script>/gi) || [];
  blocks.forEach(function(block) {
    const bits = block.replace(/\\\//g, "/").match(/https?:\/\/[^"'\\\s<>]+|\/wp-[^"'\\\s<>]+/g) || [];
    bits.forEach(function(raw) {
      mankaiStaffSwPushAsset(
        found,
        seen,
        raw.replace(/\\u0026/g, "&").replace(/&#038;/g, "&").replace(/&amp;/g, "&"),
        pageUrl
      );
    });
  });
}
function mankaiStaffSwAssetHref(raw, pageUrl) {
  if (!raw) {
    return "";
  }
  let page;
  let abs;
  try {
    page = new URL(pageUrl);
    abs = new URL(raw, page);
  } catch {
    return "";
  }
  if (abs.origin !== page.origin) {
    return "";
  }
  if (!mankaiStaffSwStaticAllowed(abs.pathname)) {
    return "";
  }
  abs.hash = "";
  return abs.href;
}
function mankaiStaffSwPushAsset(found, seen, raw, pageUrl) {
  const href = mankaiStaffSwAssetHref(raw, pageUrl);
  if (!href || seen[href]) {
    return;
  }
  seen[href] = true;
  found.push(href);
}
function mankaiStaffSwAssetUrls(html, pageUrl) {
  const found = [];
  const seen = {};
  const tags = String(html || "").match(/<(?:script|link)\b[^>]*>/gi) || [];
  tags.forEach(function(tag) {
    if (/^<script\b/i.test(tag)) {
      mankaiStaffSwPushAsset(
        found,
        seen,
        mankaiStaffSwReadAttr(tag, "src"),
        pageUrl
      );
      return;
    }
    mankaiStaffSwPushAsset(
      found,
      seen,
      mankaiStaffSwLinkAsset(tag),
      pageUrl
    );
  });
  mankaiStaffSwQuotedAssets(html, found, seen, pageUrl);
  return found;
}
function mankaiStaffSwFetchAsset(cache, url, tally) {
  const controller = new AbortController();
  const timer = setTimeout(function() {
    controller.abort();
  }, 3e4);
  tally.fetched += 1;
  return fetch(url, {
    credentials: "same-origin",
    signal: controller.signal
  }).then(function(response) {
    if (response && [403, 429, 503, 508].indexOf(response.status) !== -1) {
      tally.refused += 1;
    }
    if (!response || response.status !== 200 || response.type !== "basic") {
      clearTimeout(timer);
      return 0;
    }
    return cache.put(url, response).then(
      function() {
        clearTimeout(timer);
        return 1;
      },
      function() {
        clearTimeout(timer);
        return 0;
      }
    );
  }).catch(function() {
    clearTimeout(timer);
    return 0;
  });
}
function mankaiStaffSwWarmAssetOne(cache, url, tally) {
  return cache.match(url).then(function(hit) {
    if (hit) {
      return 0;
    }
    return mankaiStaffSwFetchAsset(cache, url, tally);
  }).catch(function() {
    return 0;
  });
}
function mankaiStaffSwWarmAssetNext(tally) {
  if (tally.fetched >= 2 && tally.refused >= tally.fetched) {
    return Promise.resolve(false);
  }
  const wait = tally.fetched ? 125 - (Date.now() - tally.started) : 0;
  if (wait <= 0) {
    return Promise.resolve(true);
  }
  return new Promise(function(resolve) {
    setTimeout(function() {
      resolve(true);
    }, wait);
  });
}
function mankaiStaffSwWarmAssetBatch(cache, urls, index, stored) {
  if (index >= urls.length) {
    return Promise.resolve(stored);
  }
  const batch = urls.slice(index, index + 4);
  const tally = { fetched: 0, refused: 0, started: Date.now() };
  return Promise.all(
    batch.map(function(url) {
      return mankaiStaffSwWarmAssetOne(cache, url, tally);
    })
  ).then(function(counts) {
    let next = stored;
    counts.forEach(function(count) {
      next += count;
    });
    return mankaiStaffSwWarmAssetNext(tally).then(function(go) {
      if (!go) {
        return next;
      }
      return mankaiStaffSwWarmAssetBatch(
        cache,
        urls,
        index + batch.length,
        next
      );
    });
  }).catch(function() {
    return mankaiStaffSwWarmAssetBatch(
      cache,
      urls,
      index + batch.length,
      stored
    );
  });
}
function mankaiStaffSwWarmAssets(urls) {
  const list = [];
  const seen = {};
  const raw = Array.isArray(urls) ? urls : [];
  raw.forEach(function(item) {
    const url = "string" === typeof item ? item : "";
    if (!url || seen[url] || list.length >= 400) {
      return;
    }
    seen[url] = true;
    list.push(url);
  });
  return caches.open(CACHE_PREFIX + MANKAI_STAFF_SW_VERSION).then(function(cache) {
    return mankaiStaffSwWarmAssetBatch(cache, list, 0, 0);
  }).catch(function() {
    return 0;
  });
}
self.addEventListener("install", function(e) {
  self.skipWaiting();
  const urls = [];
  if (MANKAI_OFFLINE_URL) {
    urls.push(MANKAI_OFFLINE_URL);
  }
  if (MANKAI_PLACEHOLDER_URL) {
    urls.push(MANKAI_PLACEHOLDER_URL);
  }
  if (!urls.length) {
    return;
  }
  e.waitUntil(
    caches.open(CACHE_PREFIX + MANKAI_STAFF_SW_VERSION).then(function(cache) {
      return mankaiStaffSwPrecache(cache, urls);
    })
  );
});
self.addEventListener("activate", function(e) {
  const cacheName = CACHE_PREFIX + MANKAI_STAFF_SW_VERSION;
  e.waitUntil(
    caches.keys().then(function(keys) {
      return Promise.all(
        keys.filter(function(k) {
          return k.indexOf(CACHE_PREFIX) === 0 && k !== cacheName || k.indexOf("cp-mkportal-assets-") === 0;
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
  if (self.mankaiStaffImages && self.mankaiStaffImages.claim(event)) {
    return;
  }
  const path = url.pathname;
  if (path.indexOf("admin-ajax.php") !== -1) {
    return;
  }
  if (path.indexOf("admin-post.php") !== -1) {
    return;
  }
  if (path.indexOf("/wp-json/") !== -1) {
    return;
  }
  if (/\.php$/i.test(path) && path !== ADMIN_PHP_PATH) {
    return;
  }
  if (req.mode === "navigate" || req.destination === "document") {
    mankaiStaffSwNavigate(event, url, req);
    return;
  }
  if (/\.php$/i.test(path)) {
    return;
  }
  mankaiStaffSwStatic(event, req, path);
});
self.addEventListener("message", function(event) {
  if (self.mankaiSwOffline && self.mankaiSwOffline.message) {
    self.mankaiSwOffline.message(event);
  }
});
self.mankaiStaffSwAssets = {
  collect: mankaiStaffSwAssetUrls,
  warm: mankaiStaffSwWarmAssets
};
