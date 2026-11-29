(function() {
  if (window.mankaiListMemoryReady || window.self !== window.top) {
    return;
  }
  window.mankaiListMemoryReady = true;
  const cfg = window.mankaiListMemoryCfg || {};
  if (!cfg.route) {
    return;
  }
  const keys = Array.isArray(cfg.keys) ? cfg.keys : [];
  const COOKIE = cfg.cookie || "mankai_list_memory";
  const pathMode = !!cfg.path;
  const restoredArrival = "" !== (cfg.restored || "");
  if (restoredArrival && window.history && window.history.replaceState) {
    try {
      window.history.replaceState(
        window.history.state,
        "",
        window.location.pathname + "?" + cfg.restored
      );
    } catch {
    }
  }
  const here = new URLSearchParams(window.location.search);
  const route = here.get("route") || "";
  if (!route) {
    return;
  }
  function clearCookie(name) {
    try {
      document.cookie = name + "=; path=" + (cfg.cookiePath || "/") + "; max-age=0; SameSite=Lax";
    } catch {
    }
  }
  if (cfg.sentCookie) {
    clearCookie(cfg.sentCookie);
  }
  [].concat(cfg.oldCookie || []).forEach(clearCookie);
  function readAll() {
    try {
      const found = document.cookie.match(
        new RegExp("(?:^|; )" + COOKIE + "=([^;]*)")
      );
      const data = found ? JSON.parse(decodeURIComponent(found[1])) : {};
      return data && "object" === typeof data && !Array.isArray(data) ? data : {};
    } catch {
      return {};
    }
  }
  function writeAll(data) {
    try {
      const empty = !Object.keys(data).length;
      document.cookie = COOKIE + "=" + (empty ? "" : encodeURIComponent(JSON.stringify(data))) + "; path=" + (cfg.viewPath || cfg.cookiePath || "/") + "; max-age=" + (empty ? 0 : 31536e3) + "; SameSite=Lax" + ("https:" === window.location.protocol ? "; Secure" : "");
    } catch {
    }
  }
  function remember(value) {
    if (window.mankaiApp) {
      return;
    }
    const data = readAll();
    if ((data[cfg.route] || "") === value) {
      return;
    }
    if (value) {
      data[cfg.route] = value;
    } else {
      delete data[cfg.route];
    }
    writeAll(data);
  }
  function viewOf(search) {
    const from = new URLSearchParams(search);
    const out = new URLSearchParams();
    keys.forEach(function(key) {
      from.getAll(key).forEach(function(value) {
        if ("" !== value) {
          out.append(key, value);
        }
      });
    });
    return out.toString();
  }
  function tabOf(path) {
    return 0 === path.indexOf(cfg.route + "/") ? path.slice(cfg.route.length + 1) : "";
  }
  function currentView() {
    if (pathMode) {
      const tab = tabOf(
        new URLSearchParams(window.location.search).get("route") || ""
      );
      return tab === (cfg.home || "") ? "" : tab;
    }
    return viewOf(window.location.search);
  }
  const arrivedView = currentView();
  function isPlain(params) {
    let plain = true;
    params.forEach(function(value, key) {
      if ("page" !== key && "route" !== key) {
        plain = false;
      }
    });
    return plain;
  }
  function namesView() {
    return !isPlain(here) || pathMode && "" !== tabOf(route);
  }
  function cameFromRoute() {
    try {
      if (!document.referrer) {
        return false;
      }
      const from = new URL(document.referrer);
      const fromRoute = from.searchParams.get("route") || "";
      return from.origin === window.location.origin && from.pathname === window.location.pathname && (pathMode ? fromRoute === cfg.route || "" !== tabOf(fromRoute) : fromRoute === route);
    } catch {
      return false;
    }
  }
  function leave() {
    if ((new URLSearchParams(window.location.search).get("route") || "") !== route) {
      return;
    }
    const now = new URLSearchParams(window.location.search);
    if ((cfg.editor || []).some(function(key) {
      return now.has(key);
    })) {
      return;
    }
    if (!cfg.always && namesView() && !restoredArrival && !cameFromRoute() && currentView() === arrivedView) {
      return;
    }
    remember(currentView());
  }
  function calendar() {
    document.addEventListener("click", function(event) {
      const button = event.target instanceof Element ? event.target.closest(".cp-cal-view-btn[data-view]") : null;
      if (button) {
        remember(button.getAttribute("data-view"));
      }
    });
  }
  if (cfg.calendar) {
    calendar();
    return;
  }
  window.addEventListener("pagehide", leave);
  document.addEventListener("visibilitychange", function() {
    if ("hidden" === document.visibilityState) {
      leave();
    }
  });
  window.addEventListener("popstate", leave);
  ["pushState", "replaceState"].forEach(function(method) {
    const original = window.history[method];
    if ("function" !== typeof original) {
      return;
    }
    window.history[method] = function() {
      const result = original.apply(this, arguments);
      leave();
      return result;
    };
  });
})();
