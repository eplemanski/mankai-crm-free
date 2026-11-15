function mankaiStaffAddressSavable(url, route) {
  const cfg = self.mankaiStaffSw || {};
  const keys = Array.isArray(cfg.savedKeys) ? cfg.savedKeys.slice() : [];
  const rule = (cfg.listFilters || {})[route];
  if (rule && rule.param) {
    keys.push(rule.param);
  }
  let plain = keys.length > 0;
  url.searchParams.forEach(function(value, key) {
    if (keys.indexOf(key) === -1) {
      plain = false;
    }
  });
  if (!plain || !rule || !rule.param) {
    return plain;
  }
  const tab = String(
    url.searchParams.get(rule.param) || ""
  ).toLowerCase();
  return "" === tab || tab === rule.fallback || Array.isArray(rule.values) && rule.values.indexOf(tab) !== -1;
}
function mankaiStaffAddressOfflinePage() {
  const offlineUrl = (self.mankaiStaffSw || {}).offlineUrl || "";
  if (!offlineUrl) {
    return Promise.resolve(Response.error());
  }
  return caches.match(offlineUrl).then(function(cached) {
    return cached || Response.error();
  });
}
function mankaiStaffAddressNeedsNet() {
  return self.clients.matchAll({ type: "window" }).then(function(clients) {
    const open = clients.filter(function(client) {
      return "visible" === client.visibilityState;
    });
    if (!open.length) {
      return mankaiStaffAddressOfflinePage();
    }
    open.forEach(function(client) {
      client.postMessage({ type: "cp-offline-needs-net" });
    });
    return new Response(null, { status: 204 });
  }).catch(mankaiStaffAddressOfflinePage);
}
self.mankaiStaffAddress = {
  savable: mankaiStaffAddressSavable,
  needsNet: mankaiStaffAddressNeedsNet
};
