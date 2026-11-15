const mankaiSwOfflineSeen = {
  key: ""
};
let mankaiSwOfflineSwitchedAt = 0;
let mankaiSwOfflineClearedAt = 0;
let mankaiSwOfflineWarmPending = null;
const mankaiSwOfflineSavedClients = [];
function mankaiSwOfflineNoteSavedClient(event) {
  const id = event && event.resultingClientId;
  if (typeof id !== "string" || id === "") {
    return;
  }
  const at = mankaiSwOfflineSavedClients.indexOf(id);
  if (at !== -1) {
    mankaiSwOfflineSavedClients.splice(at, 1);
  }
  mankaiSwOfflineSavedClients.push(id);
  if (mankaiSwOfflineSavedClients.length > 20) {
    mankaiSwOfflineSavedClients.shift();
  }
}
function mankaiSwOfflineAdoptKey(key) {
  if (mankaiSwOfflineSeen.key && mankaiSwOfflineSeen.key !== key) {
    mankaiSwOfflineSwitchedAt = Date.now();
  }
  mankaiSwOfflineSeen.key = key;
}
function mankaiSwOfflineSaveAllowed(key, started) {
  if (!key) {
    return false;
  }
  if (mankaiSwOfflineClearedAt && started < mankaiSwOfflineClearedAt) {
    return false;
  }
  if (!mankaiSwOfflineSeen.key || mankaiSwOfflineSeen.key === key) {
    return true;
  }
  return !(mankaiSwOfflineSwitchedAt && started < mankaiSwOfflineSwitchedAt);
}
function mankaiSwOfflineConfig() {
  const cfg = self.mankaiStaffSw || {};
  const version = cfg.version || "";
  const offlineUrl = cfg.offlineUrl || "";
  const adminPhpPath = cfg.adminPhpPath || "";
  const placeholderUrl = cfg.placeholderUrl || "";
  const pagesPrefix = cfg.pagesPrefix || "cp-mankai-pages-";
  const listFilters = cfg.listFilters || {};
  return {
    version,
    offlineUrl,
    adminPhpPath,
    placeholderUrl,
    pagesPrefix,
    listFilters
  };
}
function mankaiSwOfflineMaxAge() {
  return 21 * 24 * 60 * 60 * 1e3;
}
function mankaiSwOfflineStamp(response) {
  if (!response) {
    return 0;
  }
  const raw = response.headers.get("X-CP-Saved-At");
  return raw && /^\d+$/.test(raw) ? parseInt(raw, 10) : 0;
}
function mankaiSwOfflineCleanRoute(raw) {
  let route = String(raw || "").toLowerCase();
  route = route.replace(/^\/+|\/+$/g, "");
  route = route.replace(/[^a-z0-9/-]/g, "");
  return route.replace(/^\/+|\/+$/g, "");
}
function mankaiSwOfflineMapRoute(url) {
  const cleaned = mankaiSwOfflineCleanRoute(
    url.searchParams.get("route")
  );
  const parts = cleaned.split("/").filter(function(part) {
    return "" !== part && "0" !== part;
  });
  if ("conversations" !== parts[0]) {
    return { route: cleaned, conversation: "" };
  }
  const id = /^[0-9]+$/.test(parts[1] || "") ? parseInt(parts[1], 10) : 0;
  return {
    route: "communications",
    conversation: id > 0 ? String(id) : ""
  };
}
function mankaiSwOfflineLegacyThread(url) {
  return ["cp_conversation_id", "thread", "cp_thread_id"].some(
    function(key) {
      return url.searchParams.has(key);
    }
  );
}
function mankaiSwOfflineListFilter(url, route) {
  const rule = mankaiSwOfflineConfig().listFilters[route];
  if (!rule || !rule.param || !Array.isArray(rule.values)) {
    return null;
  }
  const raw = url.searchParams.get(rule.param) || "";
  const value = String(raw).toLowerCase();
  if (value === rule.fallback || rule.values.indexOf(value) === -1) {
    return null;
  }
  return { key: rule.param, value };
}
function mankaiSwOfflineCanonical(url) {
  const params = new URLSearchParams();
  const mapped = mankaiSwOfflineMapRoute(url);
  const keep = [
    "conversation",
    "cp_session_id",
    "cp_user_id",
    "cp_view_lead"
  ];
  params.set("page", "mankai");
  if (mapped.route) {
    params.set("route", mapped.route);
  }
  keep.forEach(function(key) {
    const value = url.searchParams.get(key);
    if (value) {
      params.set(key, value);
    }
  });
  if (mapped.conversation) {
    params.set("conversation", mapped.conversation);
  }
  const isRecord = keep.some(function(key) {
    return params.has(key);
  });
  const tab = isRecord ? null : mankaiSwOfflineListFilter(url, mapped.route);
  if (tab) {
    params.set(tab.key, tab.value);
  }
  params.sort();
  const path = mankaiSwOfflineConfig().adminPhpPath || "";
  return self.location.origin + path + "?" + params.toString();
}
function mankaiSwOfflineHeaderKey(response) {
  if (!response || response.status !== 200 || response.type !== "basic") {
    return "";
  }
  const key = response.headers.get("X-CP-Offline") || "";
  return /^[A-Za-z0-9]{16}$/.test(key) ? key : "";
}
function mankaiSwOfflineNavigate(event, url) {
  const page = url.searchParams.get("page");
  if (page !== "mankai") {
    return;
  }
  const route = mankaiSwOfflineMapRoute(url).route;
  const address = self.mankaiStaffAddress;
  if (!address || !address.savable(url, route)) {
    event.respondWith(mankaiSwOfflineNetworkOnly(event));
    return;
  }
  const canonical = mankaiSwOfflineCanonical(url);
  event.respondWith(mankaiSwOfflineRace(event, canonical));
}
function mankaiSwOfflineNetworkOnly(event) {
  return fetch(event.request).catch(function() {
    return self.mankaiStaffAddress ? self.mankaiStaffAddress.needsNet() : Response.error();
  });
}
function mankaiSwOfflineRace(event, canonical) {
  const started = Date.now();
  let timerId = 0;
  const loaded = fetch(event.request).then(
    function(response) {
      clearTimeout(timerId);
      return { response };
    },
    function() {
      clearTimeout(timerId);
      return { failed: true };
    }
  );
  const timed = new Promise(function(resolve) {
    timerId = setTimeout(function() {
      resolve({ timeout: true });
    }, 4e3);
  });
  return Promise.race([loaded, timed]).then(function(winner) {
    if (winner && winner.timeout) {
      return mankaiSwOfflineOnTimeout(
        event,
        loaded,
        canonical,
        started
      );
    }
    return mankaiSwOfflineFinishLoad(event, winner, canonical, started);
  });
}
function mankaiSwOfflineOnTimeout(event, loaded, canonical, started) {
  return mankaiSwOfflineSavedOnly(canonical).then(function(hit) {
    if (hit) {
      mankaiSwOfflineNoteSavedClient(event);
      event.waitUntil(
        mankaiSwOfflineSaveLate(loaded, canonical, started)
      );
      return hit;
    }
    return loaded.then(function(result) {
      return mankaiSwOfflineFinishLoad(
        event,
        result,
        canonical,
        started
      );
    });
  });
}
function mankaiSwOfflineTurnedAway(response) {
  return [403, 429, 502, 503, 504, 508].indexOf(response.status) !== -1;
}
function mankaiSwOfflineSavedInstead(event, response, canonical) {
  return mankaiSwOfflineSavedOnly(canonical).then(
    function(hit) {
      if (!hit) {
        return response;
      }
      mankaiSwOfflineNoteSavedClient(event);
      return hit;
    },
    function() {
      return response;
    }
  );
}
function mankaiSwOfflineFinishLoad(event, winner, canonical, started) {
  if (winner && winner.response) {
    if (mankaiSwOfflineTurnedAway(winner.response)) {
      return mankaiSwOfflineSavedInstead(
        event,
        winner.response,
        canonical
      );
    }
    return mankaiSwOfflineReturnNetwork(
      event,
      winner.response,
      canonical,
      started
    );
  }
  mankaiSwOfflineNoteSavedClient(event);
  return mankaiSwOfflineReadCached(canonical);
}
function mankaiSwOfflineReturnNetwork(event, response, canonical, started) {
  const key = mankaiSwOfflineHeaderKey(response);
  if (!key || !mankaiSwOfflineSaveAllowed(key, started)) {
    return response;
  }
  let copy = null;
  try {
    copy = response.clone();
  } catch {
    copy = null;
  }
  if (copy) {
    mankaiSwOfflineAdoptKey(key);
    event.waitUntil(mankaiSwOfflineStoreCopy(copy, canonical, started));
  }
  return response;
}
function mankaiSwOfflineSaveLate(loaded, canonical, started) {
  return loaded.then(function(result) {
    const response = result && result.response;
    const key = mankaiSwOfflineHeaderKey(response);
    if (!key || !mankaiSwOfflineSaveAllowed(key, started)) {
      return;
    }
    mankaiSwOfflineAdoptKey(key);
    return mankaiSwOfflineStoreCopy(response, canonical, started);
  }).catch(function() {
  });
}
function mankaiSwOfflineStoreCopy(copy, canonical, started, deferFinish) {
  const key = mankaiSwOfflineHeaderKey(copy);
  if (!key || !mankaiSwOfflineSaveAllowed(key, started)) {
    return Promise.resolve();
  }
  const headers = new Headers(copy.headers);
  headers.delete("Content-Encoding");
  headers.delete("Content-Length");
  headers.delete("Transfer-Encoding");
  headers.set("X-CP-Saved-At", String(started || Date.now()));
  const stored = new Response(copy.body, {
    status: copy.status,
    statusText: copy.statusText,
    headers
  });
  const cacheName = mankaiSwOfflineConfig().pagesPrefix + key;
  return caches.open(cacheName).then(function(cache) {
    return mankaiSwOfflinePutIfNewest(
      cache,
      canonical,
      stored,
      started,
      cacheName,
      key,
      deferFinish
    );
  });
}
function mankaiSwOfflinePutIfNewest(cache, canonical, stored, started, cacheName, key, deferFinish) {
  return cache.match(canonical).then(function(existing) {
    if (mankaiSwOfflineStamp(existing) > started) {
      return;
    }
    if (!mankaiSwOfflineSaveAllowed(key, started)) {
      return;
    }
    return cache.put(canonical, stored).then(function() {
      if (deferFinish) {
        return true;
      }
      return mankaiSwOfflineFinishStore(cacheName, key, started);
    });
  });
}
function mankaiSwOfflineFinishStore(cacheName, key, started) {
  if (!mankaiSwOfflineSaveAllowed(key, started)) {
    return caches.delete(cacheName);
  }
  const prefix = mankaiSwOfflineConfig().pagesPrefix;
  return caches.keys().then(function(keys) {
    if (!mankaiSwOfflineSaveAllowed(key, started)) {
      return caches.delete(cacheName);
    }
    return Promise.all(
      keys.filter(function(name) {
        return name.indexOf(prefix) === 0 && name !== cacheName;
      }).map(function(name) {
        return caches.delete(name);
      })
    ).then(function() {
      if (!mankaiSwOfflineSaveAllowed(key, started)) {
        return caches.delete(cacheName);
      }
      return mankaiSwOfflineTrim(cacheName);
    });
  });
}
function mankaiSwOfflineTrim(cacheName) {
  const maxAge = mankaiSwOfflineMaxAge();
  const now = Date.now();
  return caches.open(cacheName).then(function(cache) {
    return cache.keys().then(function(requests) {
      return mankaiSwOfflineStampRows(cache, requests);
    }).then(function(rows) {
      rows.sort(function(a, b) {
        return b.stamp - a.stamp;
      });
      return mankaiSwOfflineDropRows(cache, rows, now, maxAge);
    });
  });
}
function mankaiSwOfflineStampRows(cache, requests) {
  return Promise.all(
    requests.map(function(request) {
      return cache.match(request).then(function(response) {
        return {
          request,
          stamp: mankaiSwOfflineStamp(response)
        };
      });
    })
  );
}
function mankaiSwOfflineDropRows(cache, rows, now, maxAge) {
  const doomed = rows.filter(function(row, index) {
    if (!row.stamp || now - row.stamp > maxAge) {
      return true;
    }
    return index >= 300;
  });
  return Promise.all(
    doomed.map(function(row) {
      return cache.delete(row.request);
    })
  );
}
function mankaiSwOfflineNamesFor() {
  const prefix = mankaiSwOfflineConfig().pagesPrefix;
  return caches.keys().then(function(keys) {
    const names = keys.filter(function(name) {
      return name.indexOf(prefix) === 0;
    });
    if (mankaiSwOfflineSeen.key) {
      const keep = prefix + mankaiSwOfflineSeen.key;
      return names.filter(function(name) {
        return name === keep;
      });
    }
    return names.length === 1 ? names : [];
  });
}
function mankaiSwOfflineSavedOnly(canonical) {
  return mankaiSwOfflineNamesFor().then(function(names) {
    return mankaiSwOfflineFirstHit(names, canonical);
  });
}
function mankaiSwOfflineReadCached(canonical) {
  const cfg = mankaiSwOfflineConfig();
  return mankaiSwOfflineSavedOnly(canonical).then(function(hit) {
    if (hit) {
      return hit;
    }
    if (!cfg.offlineUrl) {
      return Response.error();
    }
    return caches.match(cfg.offlineUrl).then(function(cached) {
      return cached || Response.error();
    });
  });
}
function mankaiSwOfflineFirstHit(names, canonical) {
  if (!names.length) {
    return Promise.resolve(null);
  }
  return caches.open(names[0]).then(function(cache) {
    return cache.match(canonical).then(function(hit) {
      return mankaiSwOfflineKeepFresh(cache, canonical, hit);
    });
  }).then(function(fresh) {
    if (fresh) {
      return fresh;
    }
    return mankaiSwOfflineFirstHit(names.slice(1), canonical);
  });
}
function mankaiSwOfflineKeepFresh(cache, canonical, hit) {
  if (!hit) {
    return Promise.resolve(null);
  }
  const stamp = mankaiSwOfflineStamp(hit);
  if (stamp && Date.now() - stamp <= mankaiSwOfflineMaxAge()) {
    return Promise.resolve(hit);
  }
  return cache.delete(canonical).then(function() {
    return null;
  });
}
function mankaiSwOfflineWarmCanonical(raw) {
  let url;
  try {
    url = new URL(String(raw), self.location.origin);
  } catch {
    return "";
  }
  const admin = mankaiSwOfflineConfig().adminPhpPath || "";
  if (admin && url.pathname !== admin) {
    return "";
  }
  if (url.searchParams.get("page") !== "mankai") {
    return "";
  }
  if (mankaiSwOfflineLegacyThread(url)) {
    return "";
  }
  return mankaiSwOfflineCanonical(url);
}
function mankaiSwOfflineWarmEntries(urls) {
  const list = [];
  const seen = {};
  const raw = Array.isArray(urls) ? urls : [];
  raw.forEach(function(item) {
    const canonical = mankaiSwOfflineWarmCanonical(item);
    if (!canonical) {
      list.push("");
      return;
    }
    if (seen[canonical]) {
      return;
    }
    seen[canonical] = true;
    list.push(canonical);
  });
  return list;
}
function mankaiSwOfflineWarmProgress(done, total) {
  return self.clients.matchAll({ type: "window" }).then(function(clients) {
    clients.forEach(function(client) {
      client.postMessage({
        type: "cp-offline-progress",
        done,
        total
      });
    });
  }).catch(function() {
  });
}
function mankaiSwOfflineWarmStore(response, canonical, started, assets) {
  const key = mankaiSwOfflineHeaderKey(response);
  if (!key || !mankaiSwOfflineSaveAllowed(key, started)) {
    return Promise.resolve(false);
  }
  let copy = null;
  try {
    copy = response.clone();
  } catch {
    copy = null;
  }
  mankaiSwOfflineAdoptKey(key);
  return mankaiSwOfflineStoreCopy(response, canonical, started, true).then(function(stored) {
    if (true !== stored || !copy || !assets || !self.mankaiStaffSwAssets) {
      return key;
    }
    return copy.text().then(
      function(html) {
        const found = self.mankaiStaffSwAssets.collect(html, canonical) || [];
        found.forEach(function(url) {
          if (url) {
            assets.add(url);
          }
        });
        return key;
      },
      function() {
        return key;
      }
    );
  }).catch(function() {
    return false;
  });
}
function mankaiSwOfflineWarmRefusal(response) {
  if (!response || "opaqueredirect" === response.type) {
    return 1;
  }
  const status = response.status;
  if (429 === status || 503 === status || 508 === status) {
    return 2;
  }
  return [401, 403, 502, 504].indexOf(status) !== -1 ? 1 : 0;
}
function mankaiSwOfflineWarmNote(run, response) {
  const weight = mankaiSwOfflineWarmRefusal(response);
  run.refused = weight ? run.refused + weight : 0;
  if (run.refused < 2) {
    return;
  }
  run.halted = true;
  if (response && response.status >= 400) {
    run.backOff = true;
  }
}
function mankaiSwOfflineWarmPace(run, started) {
  const over = run.halted || run.index >= run.entries.length;
  const wait = over ? 0 : 1200 - (Date.now() - started);
  if (wait <= 0) {
    return Promise.resolve();
  }
  return new Promise(function(resolve) {
    setTimeout(resolve, wait);
  });
}
function mankaiSwOfflineWarmOne(canonical, run) {
  const started = Date.now();
  const controller = new AbortController();
  const timer = setTimeout(function() {
    controller.abort();
  }, 3e4);
  return fetch(canonical, {
    credentials: "same-origin",
    redirect: "manual",
    cache: "no-store",
    signal: controller.signal
  }).then(
    function(response) {
      mankaiSwOfflineWarmNote(run, response);
      return mankaiSwOfflineWarmStore(
        response,
        canonical,
        started,
        run.assets
      );
    },
    function() {
      mankaiSwOfflineWarmNote(run, null);
      return false;
    }
  ).catch(function() {
    return false;
  }).then(function(savedKey) {
    clearTimeout(timer);
    return mankaiSwOfflineWarmPace(run, started).then(function() {
      return savedKey;
    });
  });
}
function mankaiSwOfflineWarmLane(run) {
  if (run.index >= run.entries.length) {
    return Promise.resolve();
  }
  const entry = run.entries[run.index];
  run.index += 1;
  const stopped = run.halted || mankaiSwOfflineClearedAt > run.started || mankaiSwOfflineSwitchedAt > run.started;
  const step = entry && !stopped ? mankaiSwOfflineWarmOne(entry, run) : Promise.resolve(false);
  return step.then(function(savedKey) {
    if (savedKey) {
      run.key = savedKey;
      run.saved += 1;
    }
    run.done += 1;
    const posted = run.done < run.total ? mankaiSwOfflineWarmProgress(run.done, run.total) : Promise.resolve();
    return posted.then(function() {
      return mankaiSwOfflineWarmLane(run);
    });
  });
}
function mankaiSwOfflineWarmMetaUrl() {
  const path = mankaiSwOfflineConfig().adminPhpPath || "";
  return self.location.origin + path + "?page=mankai&cp_offline_meta=1";
}
function mankaiSwOfflineWarmMeta(cacheName, run, key) {
  const savedAt = Date.now();
  const body = JSON.stringify({
    savedAt,
    saved: run.saved,
    total: run.total
  });
  const response = new Response(body, {
    status: 200,
    headers: {
      "Content-Type": "application/json",
      "X-CP-Saved-At": String(savedAt)
    }
  });
  return caches.open(cacheName).then(function(cache) {
    if (!mankaiSwOfflineSaveAllowed(key, run.started)) {
      return caches.delete(cacheName);
    }
    return cache.put(mankaiSwOfflineWarmMetaUrl(), response).then(function() {
      if (!mankaiSwOfflineSaveAllowed(key, run.started)) {
        return caches.delete(cacheName);
      }
    });
  });
}
function mankaiSwOfflineWarmFinish(run) {
  const key = run.key || mankaiSwOfflineSeen.key;
  const prefix = mankaiSwOfflineConfig().pagesPrefix;
  let chain = Promise.resolve();
  if (run.key && !mankaiSwOfflineSaveAllowed(run.key, run.started)) {
    chain = caches.delete(prefix + run.key);
  } else if (key && mankaiSwOfflineSaveAllowed(key, run.started)) {
    if (run.key) {
      chain = mankaiSwOfflineFinishStore(
        prefix + key,
        key,
        run.started
      );
    }
    if (run.meta && run.saved > 0) {
      chain = chain.then(function() {
        return mankaiSwOfflineWarmMeta(prefix + key, run, key);
      });
    }
  }
  return chain.then(function() {
    return mankaiSwOfflineWarmProgress(run.total, run.total);
  }).then(function() {
    return {
      saved: run.saved,
      total: run.total,
      halted: run.halted,
      backOff: run.backOff
    };
  });
}
function mankaiSwOfflineWarmRunAssets(run) {
  const stopped = run.halted || mankaiSwOfflineClearedAt > run.started || mankaiSwOfflineSwitchedAt > run.started;
  const assets = !stopped && self.mankaiStaffSwAssets && run.assets;
  if (!assets || !assets.size) {
    return Promise.resolve();
  }
  try {
    return Promise.resolve(
      self.mankaiStaffSwAssets.warm(Array.from(assets))
    ).catch(function() {
    });
  } catch {
    return Promise.resolve();
  }
}
function mankaiSwOfflineWarm(urls, opts) {
  const list = mankaiSwOfflineWarmEntries(urls);
  const run = {
    started: Date.now(),
    total: list.length,
    done: 0,
    saved: 0,
    key: "",
    meta: !!(opts && opts.meta),
    index: 0,
    entries: list.slice(0, list.findIndex(Boolean) + 1 || 1),
    assets: /* @__PURE__ */ new Set(),
    refused: 0,
    halted: false,
    backOff: false
  };
  return mankaiSwOfflineWarmLane(run).then(function() {
    run.entries = list.slice(run.entries.length);
    run.index = 0;
    return Promise.all([
      mankaiSwOfflineWarmLane(run),
      mankaiSwOfflineWarmLane(run)
    ]);
  }).then(function() {
    return mankaiSwOfflineWarmRunAssets(run);
  }).then(function() {
    return mankaiSwOfflineWarmFinish(run);
  }).catch(function() {
    return {
      saved: run.saved,
      total: run.total,
      halted: run.halted,
      backOff: run.backOff
    };
  });
}
function mankaiSwOfflineReplyWarm(event, result) {
  const port = event.ports && event.ports[0];
  if (!port) {
    return;
  }
  port.postMessage({
    type: "cp-offline-warmed",
    saved: result && result.saved ? result.saved : 0,
    total: result && typeof result.total === "number" ? result.total : 0,
    backOff: !!(result && result.backOff)
  });
}
function mankaiSwOfflineWarmFromMessage(event, data) {
  if (!mankaiSwOfflineWarmPending) {
    mankaiSwOfflineWarmPending = mankaiSwOfflineWarm(data.urls, {
      meta: true
    }).then(
      function(result) {
        mankaiSwOfflineWarmPending = null;
        return result;
      },
      function() {
        mankaiSwOfflineWarmPending = null;
        return { saved: 0, total: 0 };
      }
    );
  }
  return mankaiSwOfflineWarmPending.then(function(result) {
    mankaiSwOfflineReplyWarm(event, result);
  });
}
function mankaiSwOfflineOnMessage(event) {
  const data = event.data;
  if (!data || typeof data !== "object") {
    return;
  }
  if (data.type === "cp-offline-user") {
    mankaiSwOfflineAcceptUser(event, data);
    return;
  }
  if (data.type === "cp-offline-warm") {
    event.waitUntil(mankaiSwOfflineWarmFromMessage(event, data));
    return;
  }
  if (data.type === "cp-offline-clear") {
    mankaiSwOfflineClearedAt = Date.now();
    mankaiSwOfflineSeen.key = "";
    event.waitUntil(mankaiSwOfflineClearAll(event));
  }
}
function mankaiSwOfflineAcceptUser(event, data) {
  const key = String(data.key || "");
  if (!/^[A-Za-z0-9]{16}$/.test(key)) {
    return;
  }
  const sourceId = event && event.source && event.source.id;
  if (mankaiSwOfflineSavedClients.indexOf(sourceId) !== -1) {
    return;
  }
  if (mankaiSwOfflineSeen.key !== key) {
    mankaiSwOfflineSwitchedAt = Date.now();
  }
  mankaiSwOfflineSeen.key = key;
  event.waitUntil(mankaiSwOfflineKeepUser(key));
}
function mankaiSwOfflineKeepUser(key) {
  const prefix = mankaiSwOfflineConfig().pagesPrefix;
  const keep = prefix + key;
  return mankaiSwOfflineDeleteNamed(function(name) {
    return name.indexOf(prefix) === 0 && name !== keep;
  });
}
function mankaiSwOfflineClearAll(event) {
  const prefix = mankaiSwOfflineConfig().pagesPrefix;
  return mankaiSwOfflineDeleteNamed(function(name) {
    return name.indexOf(prefix) === 0;
  }).then(function() {
    if (event.ports && event.ports[0]) {
      event.ports[0].postMessage({ ok: true });
    }
  });
}
function mankaiSwOfflineDeleteNamed(match) {
  if (!self.registration) {
    return Promise.resolve();
  }
  return caches.keys().then(function(keys) {
    return Promise.all(
      keys.filter(match).map(function(name) {
        return caches.delete(name);
      })
    );
  });
}
self.mankaiSwOffline = {
  navigate: mankaiSwOfflineNavigate,
  message: mankaiSwOfflineOnMessage,
  warm: mankaiSwOfflineWarm
};
