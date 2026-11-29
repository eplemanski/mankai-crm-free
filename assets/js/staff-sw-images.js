function mankaiStaffImagesConfig() {
  const cfg = self.mankaiStaffSw || {};
  return {
    version: cfg.version || "",
    adminPhpPath: cfg.adminPhpPath || "",
    placeholderUrl: cfg.placeholderUrl || "",
    imagePaths: cfg.imagePaths || [],
    restPath: cfg.restPath || "/wp-json/"
  };
}
function mankaiSwOfflineClaimImage(event) {
  const req = event.request;
  if (!req || req.destination !== "image") {
    return false;
  }
  if (mankaiSwOfflineForeignAdminImage(req)) {
    return false;
  }
  const referrerPage = mankaiSwOfflineReferrerPage(req);
  if (referrerPage !== "mankai" && !mankaiSwOfflineIsPhpImage(req)) {
    return false;
  }
  event.respondWith(mankaiSwOfflineImageBody(event));
  return true;
}
function mankaiSwOfflineReferrerPage(req) {
  if (!req.referrer) {
    return "";
  }
  return mankaiSwOfflineHrefIsMankai(req.referrer) ? "mankai" : "other";
}
function mankaiSwOfflineIsPhpImage(req) {
  let path = "";
  try {
    path = new URL(req.url).pathname;
  } catch {
    return false;
  }
  if (path.indexOf("admin-post.php") !== -1 || path.indexOf(mankaiStaffImagesConfig().restPath) === 0) {
    return false;
  }
  if (path.indexOf("admin-ajax.php") !== -1) {
    return true;
  }
  return /\.php$/i.test(path);
}
function mankaiSwOfflineForeignAdminImage(req) {
  if (!req.referrer) {
    return false;
  }
  let ref;
  try {
    ref = new URL(req.referrer);
  } catch {
    return false;
  }
  const admin = mankaiStaffImagesConfig().adminPhpPath;
  if (!admin || ref.origin !== self.location.origin || ref.pathname !== admin) {
    return false;
  }
  const page = ref.searchParams.get("page");
  if (!page) {
    return false;
  }
  return page !== "mankai";
}
function mankaiSwOfflineImageBody(event) {
  const req = event.request;
  return mankaiSwOfflineClientIsMankai(event).then(function(isMankai) {
    if (!isMankai) {
      return fetch(req);
    }
    if (mankaiSwOfflineAppImage(req)) {
      return mankaiSwOfflineStaticImage(req);
    }
    return fetch(req).catch(function() {
      return mankaiSwOfflinePlaceholder();
    });
  });
}
function mankaiSwOfflineAppImage(req) {
  let url;
  try {
    url = new URL(req.url);
  } catch {
    return false;
  }
  if (url.origin !== self.location.origin) {
    return false;
  }
  const path = url.pathname;
  return mankaiStaffImagesConfig().imagePaths.some(function(prefix) {
    return prefix !== "" && path.indexOf(prefix) === 0;
  });
}
function mankaiSwOfflineAssetCacheName() {
  return "cp-mankai-admin-assets-" + (mankaiStaffImagesConfig().version || "");
}
function mankaiSwOfflineStaticImage(req) {
  const cacheName = mankaiSwOfflineAssetCacheName();
  return caches.open(cacheName).then(function(cache) {
    return cache.match(req).then(function(cached) {
      if (cached) {
        return cached;
      }
      return mankaiSwOfflineFetchAsset(cache, req);
    });
  });
}
function mankaiSwOfflineFetchAsset(cache, req) {
  return fetch(req).then(function(response) {
    if (response && response.status === 200) {
      try {
        cache.put(req, response.clone());
      } catch {
      }
    }
    return response;
  }).catch(function() {
    return mankaiSwOfflinePlaceholder();
  });
}
function mankaiSwOfflineClientIsMankai(event) {
  const req = event.request;
  if (req.referrer && mankaiSwOfflineHrefIsMankai(req.referrer)) {
    return Promise.resolve(true);
  }
  if (!event.clientId) {
    return Promise.resolve(false);
  }
  return self.clients.get(event.clientId).then(function(client) {
    return !!(client && client.url && mankaiSwOfflineHrefIsMankai(client.url));
  }).catch(function() {
    return false;
  });
}
function mankaiSwOfflineHrefIsMankai(href) {
  try {
    const url = new URL(href, self.location.origin);
    return url.origin === self.location.origin && url.searchParams.get("page") === "mankai";
  } catch {
    return false;
  }
}
function mankaiSwOfflinePlaceholder() {
  const url = mankaiStaffImagesConfig().placeholderUrl;
  if (!url) {
    return Promise.resolve(Response.error());
  }
  return caches.match(url).then(function(cached) {
    return cached || Response.error();
  });
}
self.mankaiStaffImages = {
  claim: mankaiSwOfflineClaimImage
};
