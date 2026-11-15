(function() {
  "use strict";
  const cfg = window.mankaiConvWidget || {};
  if (window.mankaiConvGuided) {
    cfg.guided = window.mankaiConvGuided;
  }
  Object.assign(cfg, window.mankaiConvWidgetAssets || {});
  if (!cfg.restRoot || !cfg.panelUrl) {
    return;
  }
  if (document.getElementById("cp-conv-widget-host")) {
    return;
  }
  const Z = parseInt(cfg.zIndex, 10) || 2147483e3;
  const strings = cfg.strings || {};
  let shadow;
  let btn;
  let panelQueued = [];
  let panelLoading = false;
  let fontLoading = false;
  let holdOn = false;
  const live = !!(cfg.guided && cfg.guided.liveNow);
  const css = ":host{all:initial;position:fixed;right:16px;bottom:calc(16px + env(safe-area-inset-bottom,0px));z-index:" + Z + ';--cp-chat-font:"Mankai Chat",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;font-family:var(--cp-chat-font)}' + (cfg.launcherCss || "");
  const NUDGE_KEY = "cp_conv_nudge_dismissed";
  const NUDGE_REARM_MS = 7 * 24 * 60 * 60 * 1e3;
  function storeGet(k) {
    try {
      return window.localStorage.getItem(k);
    } catch (e) {
      return null;
    }
  }
  function storeSet(k, v) {
    try {
      window.localStorage.setItem(k, v);
    } catch (e) {
    }
  }
  function ready(fn) {
    if (document.body) {
      fn();
      return;
    }
    document.addEventListener("DOMContentLoaded", fn);
  }
  function labelFor(unread) {
    unread = parseInt(unread, 10) || 0;
    if (unread > 0 && strings.launcherUnread) {
      return String(strings.launcherUnread).replace(
        "%d",
        String(unread)
      );
    }
    if (live && strings.launcherLive) {
      return strings.launcherLive;
    }
    return strings.launcher || "Messages";
  }
  function offsetForBanners() {
    const nodes = document.querySelectorAll(
      '#onetrust-banner-sdk,.cc-window,[id*="cookie-banner"],[class*="cookie-banner"],[class*="CookieBanner"]'
    );
    let extra = 0;
    let i;
    let r;
    const viewH = window.innerHeight || 0;
    for (i = 0; i < nodes.length; i++) {
      r = nodes[i].getBoundingClientRect();
      if (r.width < 40 || r.height < 20) {
        continue;
      }
      if (r.bottom > viewH - 120 && r.top < viewH) {
        extra = Math.max(extra, Math.ceil(viewH - r.top));
      }
    }
    if (shadow && shadow.host) {
      shadow.host.style.bottom = extra ? extra + 16 + "px" : "";
    }
  }
  function mounted() {
    const p = window.mankaiConvWidgetPanel;
    if (p && typeof p.mount === "function") {
      p.mount({
        shadow,
        cfg,
        launcher: btn,
        setUnread
      });
      return true;
    }
    return false;
  }
  function mountPanel(cb) {
    if (mounted()) {
      cb();
      return;
    }
    panelQueued.push(cb);
    if (panelLoading) {
      return;
    }
    panelLoading = true;
    const s = document.createElement("script");
    s.src = String(
      cfg.guided && cfg.guided.scriptUrl ? cfg.guided.scriptUrl : cfg.panelUrl
    );
    s.async = true;
    s.onload = function() {
      let i;
      mounted();
      for (i = 0; i < panelQueued.length; i++) {
        panelQueued[i]();
      }
      panelQueued = [];
    };
    document.head.appendChild(s);
  }
  function setUnread(n) {
    n = parseInt(n, 10) || 0;
    const count = shadow.querySelector(".cp-conv-launcher__count");
    btn.setAttribute("aria-label", labelFor(n));
    if (!count) {
      return;
    }
    count.textContent = String(n);
    if (n > 0) {
      count.classList.add("is-on");
    } else {
      count.classList.remove("is-on");
    }
  }
  function loadFont() {
    if (fontLoading || !cfg.font || !window.FontFace || !document.fonts) {
      return;
    }
    fontLoading = true;
    cfg.font.forEach(function(part) {
      const face = new window.FontFace(
        "Mankai Chat",
        "url(" + part.url + ') format("woff2")',
        { weight: "300 700", unicodeRange: part.range, display: "swap" }
      );
      document.fonts.add(face);
      face.load().catch(function() {
      });
    });
  }
  function openPanel() {
    loadFont();
    if (!btn) {
      window.mankaiConvWidgetPendingOpen = true;
      return;
    }
    hideNudge(false);
    btn.setAttribute("aria-expanded", "true");
    mountPanel(function() {
      if (window.mankaiConvWidgetPanel && window.mankaiConvWidgetPanel.open) {
        window.mankaiConvWidgetPanel.open();
      }
    });
  }
  function hideNudge(persist) {
    const n = shadow && shadow.querySelector(".cp-conv-nudge");
    if (n) {
      n.classList.remove("is-on");
    }
    if (persist) {
      storeSet(NUDGE_KEY, String(Date.now()));
    }
  }
  function nudgeAllowed() {
    const n = cfg.nudge || {};
    if (!n.enabled || !n.message) {
      return false;
    }
    const last = parseInt(storeGet(NUDGE_KEY), 10);
    if (last && Date.now() - last < NUDGE_REARM_MS) {
      return false;
    }
    return true;
  }
  function armNudge() {
    if (!nudgeAllowed() || Math.random() < 0.5) {
      return;
    }
    const n = cfg.nudge || {};
    window.setTimeout(
      function() {
        if (!shadow || holdOn || btn.getAttribute("aria-expanded") === "true") {
          return;
        }
        const msg = String(n.message);
        const el = document.createElement("div");
        el.className = "cp-conv-nudge";
        el.innerHTML = '<button type="button" class="cp-conv-nudge__go"></button><button type="button" class="cp-conv-nudge__x">\xD7</button>';
        const go = el.querySelector(".cp-conv-nudge__go");
        const x = el.querySelector(".cp-conv-nudge__x");
        go.setAttribute("aria-label", msg);
        x.setAttribute("aria-label", strings.nudgeClose || "Dismiss");
        go.addEventListener("click", function() {
          hideNudge(true);
          openPanel();
        });
        x.addEventListener("click", function() {
          hideNudge(true);
        });
        shadow.appendChild(el);
        el.classList.add("is-on");
        let i = window.matchMedia && window.matchMedia("(prefers-reduced-motion:reduce)").matches ? msg.length - 1 : 0;
        window.setTimeout(function type() {
          go.textContent = msg.slice(0, ++i);
          if (i < msg.length) {
            window.setTimeout(type, 38);
          }
        }, 1100);
      },
      (parseInt(n.delay, 10) || 12) * 1e3
    );
  }
  function holdWatch() {
    const load = function() {
      if (cfg.guided && cfg.guided.holdUrl && !holdOn) {
        holdOn = true;
        const s = document.createElement("script");
        s.src = cfg.guided.holdUrl;
        document.head.appendChild(s);
      }
    };
    window.addEventListener("cp-gchat-hold", load);
    try {
      if (window.sessionStorage.getItem("cp_gchat_hold")) {
        load();
      }
    } catch {
    }
  }
  ready(function() {
    const host = document.createElement("div");
    host.id = "cp-conv-widget-host";
    host.setAttribute("data-cp-conv-widget", "1");
    document.body.appendChild(host);
    shadow = host.attachShadow({ mode: "closed" });
    shadow.innerHTML = "<style>" + css + '</style><button type="button" class="cp-conv-launcher' + (live ? " is-live" : "") + '" aria-expanded="false" aria-haspopup="dialog"></button>';
    btn = shadow.querySelector(".cp-conv-launcher");
    const colors = cfg.colors || {};
    Object.keys(colors).forEach(function(k) {
      host.style.setProperty(
        "--cp-bubble" + ("bubble" === k ? "" : "-" + k),
        colors[k]
      );
    });
    btn.innerHTML = '<span class="cp-conv-launcher__disc"><svg class="cp-conv-launcher__icon" viewBox="0 0 24 24" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.4 8.4 0 0 1 3.8-.9h.5a8.5 8.5 0 0 1 8 8z"/></svg><span class="cp-conv-launcher__words" aria-hidden="true"><span></span></span></span><span class="cp-conv-launcher__live" aria-hidden="true"></span><span class="cp-conv-launcher__count" aria-hidden="true">0</span>';
    btn.querySelector(".cp-conv-launcher__words > span").textContent = strings.launcherWords || "Chat with us";
    btn.setAttribute("aria-label", labelFor(0));
    btn.addEventListener("click", function() {
      if (btn.getAttribute("aria-expanded") === "true" && window.mankaiConvWidgetPanel && window.mankaiConvWidgetPanel.close) {
        window.mankaiConvWidgetPanel.close();
        return;
      }
      openPanel();
    });
    offsetForBanners();
    window.addEventListener("cp-conv-widget-resize", offsetForBanners);
    window.addEventListener("resize", offsetForBanners);
    holdWatch();
    if (window.mankaiConvWidgetPendingOpen || cfg.autoOpen) {
      window.mankaiConvWidgetPendingOpen = false;
      openPanel();
      return;
    }
    armNudge();
  });
  window.mankaiConvWidgetOpen = openPanel;
  window.addEventListener("cp-conv-widget-open", function() {
    openPanel();
  });
})();
