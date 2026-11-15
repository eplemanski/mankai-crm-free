const MANKAI_PWA_PUSH_MAX_AGE = 7 * 24 * 60 * 60 * 1e3;
let mankaiPwaPushResyncStarted = false;
function mankaiPwaPushEncodeKey(buffer) {
  const bytes = new Uint8Array(buffer);
  let binary = "";
  for (let i = 0; i < bytes.length; i++) {
    binary += String.fromCharCode(bytes[i]);
  }
  return btoa(binary).replace(/\+/g, "-").replace(/\//g, "_").replace(/=+$/g, "");
}
function mankaiPwaPushNeedsPost(endpoint) {
  const raw = localStorage.getItem("mankaiPushPostedAt");
  const posted = raw && /^\d+$/.test(raw) ? parseInt(raw, 10) : 0;
  if (endpoint !== localStorage.getItem("mankaiPushEndpoint")) {
    return true;
  }
  if (!posted) {
    return true;
  }
  return Date.now() - posted > MANKAI_PWA_PUSH_MAX_AGE;
}
function mankaiPwaPushRemember(endpoint, user) {
  localStorage.setItem("mankaiPushEndpoint", endpoint);
  localStorage.setItem("mankaiPushPostedAt", String(Date.now()));
  if (user) {
    localStorage.setItem("mankaiPushUser", user);
  }
}
function mankaiPwaPushOtherUser(data) {
  const owner = localStorage.getItem("mankaiPushUser");
  return !!(owner && data.pushUser && owner !== data.pushUser);
}
function mankaiPwaPushForget(subscription, data) {
  return subscription.unsubscribe().catch(function() {
    return false;
  }).then(function() {
    localStorage.removeItem("mankaiPushEndpoint");
    localStorage.removeItem("mankaiPushPostedAt");
    localStorage.setItem("mankaiPushUser", data.pushUser || "");
  });
}
function mankaiPwaPushOnLogout(data) {
  const endpoint = localStorage.getItem("mankaiPushEndpoint");
  if (endpoint && data && data.pushNonce && data.ajaxUrl && navigator.sendBeacon) {
    const body = new URLSearchParams();
    body.set("action", "mankai_push_unsubscribe");
    body.set("nonce", data.pushNonce);
    body.set("endpoint", endpoint);
    navigator.sendBeacon(data.ajaxUrl, body);
  }
  localStorage.removeItem("mankaiPushEndpoint");
  localStorage.removeItem("mankaiPushPostedAt");
  localStorage.removeItem("mankaiPushUser");
  mankaiPwaAppBadge(0);
  navigator.serviceWorker.ready.then(function(reg) {
    if (reg.getNotifications) {
      reg.getNotifications().then(function(shown) {
        shown.forEach(function(note) {
          note.close();
        });
      }).catch(function() {
      });
    }
    return reg.pushManager ? reg.pushManager.getSubscription() : null;
  }).then(function(subscription) {
    return subscription ? subscription.unsubscribe() : null;
  }).catch(function() {
  });
}
function mankaiPwaAppBadge(count) {
  if (typeof count !== "number" || count < 0) {
    return;
  }
  try {
    let pending = null;
    if (count > 0 && navigator.setAppBadge) {
      pending = navigator.setAppBadge(count);
    } else if (0 === count && navigator.clearAppBadge) {
      pending = navigator.clearAppBadge();
    }
    if (pending && pending.catch) {
      pending.catch(function() {
      });
    }
  } catch {
  }
}
function mankaiPwaOfflineOnLogout() {
  try {
    localStorage.removeItem("mankaiOfflineAutoAt");
    localStorage.removeItem("mankaiOfflineAutoKey");
  } catch {
  }
}
function mankaiPwaPushLabel() {
  const agent = navigator.userAgent || "";
  if (agent.indexOf("iPad") !== -1) {
    return "iPad";
  }
  if (agent.indexOf("iPhone") !== -1) {
    return "iPhone";
  }
  if (agent.indexOf("Android") !== -1) {
    return "Android";
  }
  if ((navigator.maxTouchPoints || 0) > 1 && agent.indexOf("Macintosh") !== -1) {
    return "iPad";
  }
  return "This computer";
}
function mankaiPwaPushPost(data, subscription) {
  const body = new URLSearchParams();
  body.set("action", "mankai_push_subscribe");
  body.set("nonce", data.pushNonce);
  body.set("endpoint", subscription.endpoint);
  body.set("label", mankaiPwaPushLabel());
  const p256 = subscription.getKey("p256dh");
  const auth = subscription.getKey("auth");
  if (p256) {
    body.set("keys[p256dh]", mankaiPwaPushEncodeKey(p256));
  }
  if (auth) {
    body.set("keys[auth]", mankaiPwaPushEncodeKey(auth));
  }
  return fetch(data.ajaxUrl, {
    method: "POST",
    credentials: "same-origin",
    headers: {
      "Content-Type": "application/x-www-form-urlencoded"
    },
    body: body.toString()
  }).then(function(response) {
    return response.json();
  });
}
function mankaiPwaPushResync(data) {
  if (mankaiPwaPushResyncStarted || !data || !data.pushNonce || !data.ajaxUrl) {
    return;
  }
  if (typeof Notification === "undefined" || Notification.permission !== "granted") {
    return;
  }
  if (!("serviceWorker" in navigator)) {
    return;
  }
  mankaiPwaPushResyncStarted = true;
  navigator.serviceWorker.ready.then(function(reg) {
    if (!reg.pushManager) {
      return null;
    }
    return reg.pushManager.getSubscription();
  }).then(function(subscription) {
    if (!subscription || !subscription.endpoint) {
      return null;
    }
    if (mankaiPwaPushOtherUser(data)) {
      return mankaiPwaPushForget(subscription, data);
    }
    if (!localStorage.getItem("mankaiPushUser") && data.pushUser) {
      localStorage.setItem("mankaiPushUser", data.pushUser);
    }
    if (!mankaiPwaPushNeedsPost(subscription.endpoint)) {
      return null;
    }
    return mankaiPwaPushPost(data, subscription).then(
      function(json) {
        if (json && json.success) {
          mankaiPwaPushRemember(
            subscription.endpoint,
            data.pushUser
          );
        }
      }
    );
  }).catch(function() {
  });
}
const mankaiPwaOfflineHooks = {
  postUser(data) {
    const key = data && typeof data.offlineKey === "string" ? data.offlineKey : "";
    if (!key) {
      return;
    }
    navigator.serviceWorker.ready.then(function(reg) {
      if (!reg.active) {
        return;
      }
      reg.active.postMessage({
        type: "cp-offline-user",
        key
      });
    });
  },
  clickElement(event) {
    const raw = event.target;
    if (!raw) {
      return null;
    }
    if (raw.closest) {
      return raw;
    }
    return raw.parentElement || null;
  },
  isLogoutLink(link, data) {
    if (!link || !link.href) {
      return false;
    }
    let url;
    try {
      url = new URL(link.href, window.location.href);
    } catch {
      return false;
    }
    if (url.searchParams.get("action") !== "logout") {
      return false;
    }
    const path = url.pathname || "";
    if (path.endsWith("wp-login.php")) {
      return true;
    }
    return !!(data && data.logoutPath && path === data.logoutPath);
  },
  clearThenFollow(controller, href) {
    const channel = new MessageChannel();
    let followed = false;
    function follow() {
      if (followed) {
        return;
      }
      followed = true;
      window.location.assign(href);
    }
    channel.port1.onmessage = function() {
      follow();
    };
    controller.postMessage({ type: "cp-offline-clear" }, [
      channel.port2
    ]);
    window.setTimeout(follow, 500);
  },
  bindLogout(data) {
    document.addEventListener(
      "click",
      function(event) {
        if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
          return;
        }
        const el = mankaiPwaOfflineHooks.clickElement(event);
        const link = el && el.closest ? el.closest("a") : null;
        if (!mankaiPwaOfflineHooks.isLogoutLink(link, data)) {
          return;
        }
        mankaiPwaPushOnLogout(data);
        mankaiPwaOfflineOnLogout();
        const controller = navigator.serviceWorker.controller;
        if (!controller) {
          return;
        }
        event.preventDefault();
        mankaiPwaOfflineHooks.clearThenFollow(controller, link.href);
      },
      true
    );
  }
};
(function() {
  if (!("serviceWorker" in navigator)) {
    return;
  }
  const data = window.mankaiPwaRegistration;
  function isStaffOrLegacyScope(scopeUrl) {
    try {
      const p = new URL(scopeUrl, window.location.href).pathname;
      if (data.scope && p === data.scope) {
        return true;
      }
      return !!(data.legacySlug && p.indexOf("/" + data.legacySlug) !== -1);
    } catch {
      return false;
    }
  }
  if (/\.local$|localhost$/.test(window.location.hostname) && !data.allowLocal) {
    navigator.serviceWorker.getRegistrations().then(function(regs) {
      regs.forEach(function(reg) {
        if (isStaffOrLegacyScope(reg.scope)) {
          reg.unregister();
        }
      });
    });
    return;
  }
  function register() {
    navigator.serviceWorker.register(data.swUrl, {
      scope: data.scope,
      updateViaCache: "none"
    }).then(function(reg) {
      console.debug(
        "[mankai PWA] service worker registered",
        reg.scope
      );
      mankaiPwaPushResync(data);
    }).catch(function(err) {
      console.warn(
        "[mankai PWA] service worker registration failed",
        err
      );
    });
  }
  mankaiPwaOfflineHooks.postUser(data);
  mankaiPwaOfflineHooks.bindLogout(data);
  mankaiPwaAppBadge(data.messagesBadge);
  if (navigator.serviceWorker.controller) {
    navigator.serviceWorker.ready.then(function() {
      mankaiPwaPushResync(data);
    });
  }
  if (document.readyState === "complete") {
    register();
  } else {
    window.addEventListener("load", register);
  }
})();
