function mankaiOfflineData() {
  const data = window.mankaiOfflineStatus;
  return data && data.strings ? data : null;
}
function mankaiOfflineFill(text, values) {
  const list = Array.isArray(values) ? values : [];
  let out = String(text || "");
  list.forEach(function(value, index) {
    out = out.split("%" + (index + 1) + "$s").join(String(value));
  });
  if (list.length) {
    out = out.split("%s").join(String(list[0]));
  }
  return out;
}
function mankaiOfflineWhen(ms) {
  const date = new Date(Number(ms) || 0);
  const now = /* @__PURE__ */ new Date();
  const sameDay = date.getFullYear() === now.getFullYear() && date.getMonth() === now.getMonth() && date.getDate() === now.getDate();
  if (sameDay) {
    return date.toLocaleTimeString([], {
      hour: "numeric",
      minute: "2-digit"
    });
  }
  return date.toLocaleString([], {
    month: "short",
    day: "numeric",
    hour: "numeric",
    minute: "2-digit"
  });
}
function mankaiOfflineAge() {
  const data = mankaiOfflineData();
  const rendered = data ? Number(data.renderedAt) : 0;
  return Date.now() / 1e3 - rendered;
}
function mankaiOfflineStored(key) {
  try {
    return window.localStorage.getItem(key);
  } catch {
    return null;
  }
}
function mankaiOfflineStore(key, value) {
  try {
    window.localStorage.setItem(key, String(value));
  } catch {
  }
}
function mankaiOfflineRecent(stamp) {
  const at = Number(stamp) || 0;
  if (!at) {
    return false;
  }
  return Date.now() - at < 30 * 60 * 1e3;
}
function mankaiOfflineMetaUrl() {
  return window.location.origin + window.location.pathname + "?page=mankai&cp_offline_meta=1";
}
function mankaiOfflineReadMeta() {
  const data = mankaiOfflineData();
  if (!data || !data.key || typeof caches === "undefined" || !caches.match) {
    return Promise.resolve(null);
  }
  const name = "cp-mankai-pages-" + data.key;
  return caches.match(mankaiOfflineMetaUrl(), { cacheName: name }).then(function(response) {
    if (!response) {
      return null;
    }
    return response.json().then(function(meta) {
      return meta && typeof meta === "object" ? meta : null;
    });
  }).catch(function() {
    return null;
  });
}
function mankaiOfflinePersistOnce() {
  if (mankaiOfflineStored("mankaiOfflinePersisted")) {
    return;
  }
  const storage = navigator.storage;
  if (!storage || !storage.persist) {
    return;
  }
  try {
    const pending = storage.persist();
    if (pending && pending.catch) {
      pending.catch(function() {
      });
    }
  } catch {
  }
  mankaiOfflineStore("mankaiOfflinePersisted", "1");
}
function mankaiOfflinePlaceBanner(banner) {
  const header = document.querySelector('header[role="banner"]');
  if (header && header.parentNode) {
    header.parentNode.insertBefore(banner, header.nextSibling);
    return;
  }
  const main = document.getElementById("cp-admin-main");
  if (main) {
    main.insertBefore(banner, main.firstChild);
    return;
  }
  document.body.insertBefore(banner, document.body.firstChild);
}
function mankaiOfflineBannerEl() {
  const found = document.querySelector("[data-cp-offline-banner]");
  if (found) {
    return found;
  }
  const banner = document.createElement("div");
  banner.className = "cp-offline-banner";
  banner.setAttribute("role", "status");
  banner.setAttribute("data-cp-offline-banner", "");
  const text = document.createElement("span");
  text.className = "cp-offline-banner__text";
  const button = document.createElement("button");
  button.type = "button";
  button.className = "cp-offline-banner__refresh";
  button.addEventListener("click", function() {
    window.location.reload();
  });
  banner.appendChild(text);
  banner.appendChild(button);
  mankaiOfflinePlaceBanner(banner);
  return banner;
}
function mankaiOfflineStickBanner() {
  const banner = document.querySelector("[data-cp-offline-banner]");
  if (!banner) {
    return;
  }
  const header = document.querySelector('header[role="banner"]');
  let top = 0;
  if (header && "sticky" === window.getComputedStyle(header).position) {
    top = header.offsetHeight;
  }
  banner.style.top = top + "px";
}
function mankaiOfflineShowBanner(text, refresh) {
  const banner = mankaiOfflineBannerEl();
  const label = banner.querySelector(".cp-offline-banner__text");
  const button = banner.querySelector(".cp-offline-banner__refresh");
  if (label) {
    label.textContent = text;
  }
  if (button) {
    button.textContent = refresh || "";
  }
  mankaiOfflineStickBanner();
}
function mankaiOfflineRemoveBanner() {
  const banner = document.querySelector("[data-cp-offline-banner]");
  if (banner && banner.parentNode) {
    banner.parentNode.removeChild(banner);
  }
}
function mankaiOfflinePaintBanner() {
  const data = mankaiOfflineData();
  const strings = data ? data.strings : {};
  const rendered = data ? Number(data.renderedAt) : 0;
  const when = mankaiOfflineWhen(rendered * 1e3);
  if (false === navigator.onLine) {
    mankaiOfflineShowBanner(
      mankaiOfflineFill(strings.offline, [when]),
      ""
    );
    return;
  }
  if (mankaiOfflineAge() > 120) {
    mankaiOfflineShowBanner(
      mankaiOfflineFill(strings.savedCopy, [when]),
      strings.refresh || ""
    );
    return;
  }
  mankaiOfflineRemoveBanner();
}
function mankaiOfflineIsNarrowed(href) {
  const data = mankaiOfflineData();
  const keys = data && Array.isArray(data.unsavedKeys) ? data.unsavedKeys : [];
  let url;
  try {
    url = new URL(String(href), window.location.href);
  } catch {
    return false;
  }
  return keys.some(function(key) {
    return !!url.searchParams.get(key);
  });
}
function mankaiOfflineOnNavFailed(event) {
  const data = mankaiOfflineData();
  const url = event.detail ? event.detail.url : "";
  if (false !== navigator.onLine || !data || !mankaiOfflineIsNarrowed(url)) {
    return;
  }
  event.preventDefault();
  mankaiOfflineSayNeedsNet();
}
function mankaiOfflineSayNeedsNet() {
  const data = mankaiOfflineData();
  if (!data || document.hidden) {
    return;
  }
  mankaiOfflineShowBanner(data.strings.needsNet || "", "");
  window.clearTimeout(window.mankaiOfflineSaid);
  window.mankaiOfflineSaid = window.setTimeout(
    mankaiOfflinePaintBanner,
    5e3
  );
}
function mankaiOfflineNeedsNet(form) {
  const action = String(form.getAttribute("action") || "");
  const method = String(form.getAttribute("method") || "").toLowerCase();
  return action.indexOf("admin-post.php") !== -1 || "post" === method;
}
function mankaiOfflineFindNotice(form, submitter) {
  const inside = form.querySelector("[data-cp-offline-notice]");
  if (inside) {
    return inside;
  }
  const prev = submitter && submitter.previousElementSibling;
  if (prev && prev.hasAttribute("data-cp-offline-notice")) {
    return prev;
  }
  return null;
}
function mankaiOfflineShowNotice(form, submitter, text) {
  let notice = mankaiOfflineFindNotice(form, submitter);
  if (!notice) {
    notice = document.createElement("p");
    notice.className = "cp-offline-notice";
    notice.setAttribute("role", "alert");
    notice.setAttribute("data-cp-offline-notice", "");
  }
  notice.textContent = text;
  const button = submitter || form.querySelector('[type="submit"]');
  if (button && button.parentNode) {
    button.parentNode.insertBefore(notice, button);
    return;
  }
  form.appendChild(notice);
}
function mankaiOfflineClearNotice(form) {
  const notice = mankaiOfflineFindNotice(form, null);
  if (notice && notice.parentNode) {
    notice.parentNode.removeChild(notice);
  }
}
function mankaiOfflineClearNotices() {
  document.querySelectorAll("[data-cp-offline-notice]").forEach(function(notice) {
    if (notice.parentNode) {
      notice.parentNode.removeChild(notice);
    }
  });
}
function mankaiOfflineOnSubmit(event) {
  const form = event.target;
  if (!form || "FORM" !== form.tagName || !mankaiOfflineNeedsNet(form)) {
    return;
  }
  const data = mankaiOfflineData();
  const strings = data ? data.strings : {};
  let text = "";
  if (false === navigator.onLine) {
    text = strings.blockedOffline || "";
  } else if (mankaiOfflineAge() > 36e3) {
    text = strings.blockedStale || "";
  } else {
    mankaiOfflineClearNotice(form);
    return;
  }
  event.preventDefault();
  event.stopImmediatePropagation();
  mankaiOfflineShowNotice(form, event.submitter || null, text);
}
function mankaiOfflineOnOnline() {
  mankaiOfflineClearNotices();
  mankaiOfflinePaintBanner();
}
function mankaiOfflineFetchPack() {
  const data = mankaiOfflineData();
  if (!data || !data.ajaxUrl) {
    return Promise.resolve(null);
  }
  const body = new window.URLSearchParams();
  body.set("action", "mankai_offline_pack");
  body.set("nonce", data.packNonce || "");
  return fetch(data.ajaxUrl, {
    method: "POST",
    credentials: "same-origin",
    headers: {
      "Content-Type": "application/x-www-form-urlencoded"
    },
    body: body.toString()
  }).then(function(response) {
    return response.json();
  }).then(function(json) {
    if (json && json.success && json.data && Array.isArray(json.data.urls)) {
      return json.data.urls;
    }
    return null;
  }).catch(function() {
    return null;
  });
}
function mankaiOfflineWorker(limitMs) {
  if (!navigator.serviceWorker) {
    return Promise.resolve(null);
  }
  if (!limitMs && navigator.serviceWorker.controller) {
    return Promise.resolve(navigator.serviceWorker.controller);
  }
  const ready = navigator.serviceWorker.ready.then(function(reg) {
    return navigator.serviceWorker.controller || reg && reg.active || null;
  });
  if (!limitMs) {
    return ready;
  }
  return Promise.race([
    ready,
    new Promise(function(resolve) {
      window.setTimeout(function() {
        resolve(null);
      }, limitMs);
    })
  ]);
}
function mankaiOfflinePostWorker(message, waitMs, readyMs) {
  return mankaiOfflineWorker(readyMs).then(function(worker) {
    if (!worker) {
      return null;
    }
    return new Promise(function(resolve) {
      const channel = new window.MessageChannel();
      let settled = false;
      const finish = function(value) {
        if (settled) {
          return;
        }
        settled = true;
        resolve(value);
      };
      channel.port1.onmessage = function(event) {
        finish(event.data || null);
      };
      if (waitMs) {
        window.setTimeout(function() {
          finish(null);
        }, waitMs);
      }
      try {
        worker.postMessage(message, [channel.port2]);
      } catch {
        finish(null);
      }
    });
  });
}
function mankaiOfflineWarm(urls) {
  return mankaiOfflinePostWorker(
    { type: "cp-offline-warm", urls },
    3e5,
    5e3
  );
}
function mankaiOfflineStampAuto(value) {
  const data = mankaiOfflineData();
  mankaiOfflineStore("mankaiOfflineAutoAt", value);
  mankaiOfflineStore(
    "mankaiOfflineAutoKey",
    data && data.key ? data.key : ""
  );
}
function mankaiOfflineAutoRecent() {
  const data = mankaiOfflineData();
  const owner = mankaiOfflineStored("mankaiOfflineAutoKey");
  if (owner && data && data.key && owner !== data.key) {
    return false;
  }
  return mankaiOfflineRecent(mankaiOfflineStored("mankaiOfflineAutoAt"));
}
function mankaiOfflineAutoSave() {
  if (false === navigator.onLine || !navigator.serviceWorker) {
    return;
  }
  if (mankaiOfflineAutoRecent()) {
    return;
  }
  mankaiOfflineReadMeta().then(function(meta) {
    if (meta && mankaiOfflineRecent(meta.savedAt)) {
      mankaiOfflinePersistOnce();
      return null;
    }
    return mankaiOfflineWorker(1e4).then(function(worker) {
      if (!worker) {
        return null;
      }
      mankaiOfflineStampAuto(String(Date.now()));
      return mankaiOfflineFetchPack().then(function(urls) {
        if (!urls) {
          mankaiOfflineStampAuto("0");
          return null;
        }
        return mankaiOfflinePostWorker(
          { type: "cp-offline-warm", urls },
          3e5,
          5e3
        );
      });
    });
  }).then(function(reply) {
    if (reply && reply.backOff) {
      mankaiOfflineStampAuto(String(Date.now() + 90 * 60 * 1e3));
    }
    if (reply && reply.saved > 0) {
      mankaiOfflinePersistOnce();
    }
  }).catch(function() {
  });
}
function mankaiOfflineSection() {
  return document.querySelector("[data-cp-offline-section]");
}
function mankaiOfflineSummaryText(meta) {
  const data = mankaiOfflineData();
  const strings = data ? data.strings : {};
  if (!meta) {
    return strings.nothingSaved || "";
  }
  const when = mankaiOfflineWhen(meta.savedAt);
  if (1 === meta.saved) {
    return mankaiOfflineFill(strings.summaryOne, [when]);
  }
  return mankaiOfflineFill(strings.summaryMany, [meta.saved, when]);
}
function mankaiOfflinePaintSummary(meta) {
  const section = mankaiOfflineSection();
  if (!section) {
    return;
  }
  const line = section.querySelector("[data-cp-offline-summary]");
  if (line) {
    line.textContent = mankaiOfflineSummaryText(meta);
  }
}
function mankaiOfflinePaintStorage() {
  const section = mankaiOfflineSection();
  const line = section && section.querySelector("[data-cp-offline-storage]");
  if (!line) {
    return Promise.resolve();
  }
  const storage = navigator.storage;
  if (!storage || !storage.estimate) {
    line.hidden = true;
    return Promise.resolve();
  }
  return storage.estimate().then(function(estimate) {
    if (!estimate || "number" !== typeof estimate.usage) {
      line.hidden = true;
      return;
    }
    const mb = (estimate.usage / (1024 * 1024)).toFixed(1);
    const data = mankaiOfflineData();
    const strings = data ? data.strings : {};
    line.textContent = mankaiOfflineFill(strings.storage, [mb]);
    line.hidden = false;
  }).catch(function() {
    line.hidden = true;
  });
}
function mankaiOfflinePaint() {
  if (!mankaiOfflineSection()) {
    return Promise.resolve(null);
  }
  return mankaiOfflineReadMeta().then(function(meta) {
    mankaiOfflinePaintSummary(meta);
    return mankaiOfflinePaintStorage().then(function() {
      return meta;
    });
  });
}
function mankaiOfflineSetProgress(text, show) {
  const section = mankaiOfflineSection();
  if (!section) {
    return;
  }
  const line = section.querySelector("[data-cp-offline-progress]");
  if (!line) {
    return;
  }
  line.textContent = text || "";
  line.hidden = !show;
}
function mankaiOfflineButtons(disabled) {
  const section = mankaiOfflineSection();
  if (!section) {
    return;
  }
  section.querySelectorAll("button").forEach(function(button) {
    button.disabled = disabled;
  });
}
function mankaiOfflineShowFreshSave(meta) {
  const data = mankaiOfflineData();
  const strings = data ? data.strings : {};
  const at = meta && meta.savedAt ? Number(meta.savedAt) : 0;
  if (at && Date.now() - at < 60 * 1e3) {
    mankaiOfflineSetProgress(strings.saved || "", true);
    return;
  }
  mankaiOfflineSetProgress("", false);
}
function mankaiOfflineOnWorkerMessage(event) {
  const data = event.data;
  if (data && "cp-offline-needs-net" === data.type) {
    mankaiOfflineSayNeedsNet();
    return;
  }
  if (!data || "cp-offline-progress" !== data.type) {
    return;
  }
  const pack = mankaiOfflineData();
  const strings = pack ? pack.strings : {};
  if (data.done < data.total) {
    mankaiOfflineSetProgress(
      mankaiOfflineFill(strings.saving, [data.done, data.total]),
      true
    );
    return;
  }
  mankaiOfflinePaint().then(function(meta) {
    mankaiOfflineShowFreshSave(meta);
  });
}
function mankaiOfflineFinishSave(reply) {
  const data = mankaiOfflineData();
  const strings = data ? data.strings : {};
  if (reply && reply.saved > 0) {
    mankaiOfflineSetProgress(strings.saved || "", true);
    mankaiOfflinePersistOnce();
  } else if (false === navigator.onLine) {
    mankaiOfflineSetProgress(strings.blockedOffline || "", true);
  } else {
    mankaiOfflineSetProgress(strings.blockedStale || "", true);
  }
  mankaiOfflinePaint().then(function() {
    mankaiOfflineButtons(false);
  });
}
function mankaiOfflineSaveNow() {
  const data = mankaiOfflineData();
  const strings = data ? data.strings : {};
  mankaiOfflineButtons(true);
  mankaiOfflineSetProgress("", false);
  mankaiOfflineFetchPack().then(function(urls) {
    if (!Array.isArray(urls)) {
      return null;
    }
    mankaiOfflineSetProgress(
      mankaiOfflineFill(strings.saving, [0, urls.length]),
      true
    );
    return mankaiOfflineWarm(urls);
  }).then(function(reply) {
    mankaiOfflineFinishSave(reply);
  }).catch(function() {
    mankaiOfflineFinishSave(null);
  });
}
function mankaiOfflineClear() {
  mankaiOfflineButtons(true);
  mankaiOfflinePostWorker({ type: "cp-offline-clear" }, 1e3, 5e3).then(function() {
    mankaiOfflineStampAuto(String(Date.now()));
    mankaiOfflineSetProgress("", false);
    return mankaiOfflinePaint();
  }).then(function() {
    mankaiOfflineButtons(false);
  }).catch(function() {
    mankaiOfflineButtons(false);
  });
}
function mankaiOfflineAskClear(event) {
  const button = event.currentTarget;
  const message = button.getAttribute("data-cp-confirm");
  if (!window.mankaiPortalDialog || !message) {
    mankaiOfflineClear();
    return;
  }
  window.mankaiPortalDialog.confirm({
    title: button.getAttribute("data-cp-confirm-title") || "",
    message,
    confirmLabel: button.getAttribute("data-cp-confirm-ok") || "",
    danger: true
  }).then(function(ok) {
    if (ok) {
      mankaiOfflineClear();
    }
  });
}
function mankaiOfflineBindSection() {
  const section = mankaiOfflineSection();
  if (!section || section.getAttribute("data-cp-offline-bound")) {
    return;
  }
  section.setAttribute("data-cp-offline-bound", "1");
  const save = section.querySelector("[data-cp-offline-save]");
  const clear = section.querySelector("[data-cp-offline-clear]");
  if (save) {
    save.addEventListener("click", mankaiOfflineSaveNow);
  }
  if (clear) {
    clear.addEventListener("click", mankaiOfflineAskClear);
  }
  mankaiOfflinePaint().then(function(meta) {
    if (meta) {
      mankaiOfflinePersistOnce();
    }
  });
}
(function() {
  const data = window.mankaiOfflineStatus;
  if (!data || !data.strings || window.mankaiOfflineBound) {
    return;
  }
  window.mankaiOfflineBound = true;
  mankaiOfflinePaintBanner();
  window.addEventListener("online", mankaiOfflineOnOnline);
  window.addEventListener("offline", mankaiOfflinePaintBanner);
  window.addEventListener("pageshow", mankaiOfflinePaintBanner);
  window.addEventListener("resize", mankaiOfflineStickBanner);
  window.addEventListener("submit", mankaiOfflineOnSubmit, true);
  document.addEventListener(
    "cpm:ajax-nav-failed",
    mankaiOfflineOnNavFailed
  );
  if (navigator.serviceWorker) {
    navigator.serviceWorker.addEventListener(
      "message",
      mankaiOfflineOnWorkerMessage
    );
  }
  mankaiOfflineBindSection();
  mankaiOfflineAutoSave();
})();
