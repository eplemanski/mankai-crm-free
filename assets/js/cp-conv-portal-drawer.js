(function() {
  "use strict";
  const cfg = window.mankaiConvPortalDrawer || {};
  const prefix = String(cfg.storagePrefix || "cp_conv_portal");
  const viewer = String(cfg.viewerKey || "0");
  const conversationId = parseInt(cfg.conversationId, 10) || 0;
  let heldCtx = null;
  let poller = null;
  let lastFocus = null;
  let host = null;
  let panel = null;
  let launcher = null;
  function persistKey() {
    return prefix + ":" + viewer + ":" + conversationId;
  }
  function readStore() {
    try {
      const raw = window.sessionStorage.getItem(persistKey());
      return raw ? JSON.parse(raw) : {};
    } catch (e) {
      return {};
    }
  }
  function writeStore(patch) {
    if (!conversationId) {
      return;
    }
    const next = Object.assign({}, readStore(), patch || {});
    try {
      window.sessionStorage.setItem(
        persistKey(),
        JSON.stringify(next)
      );
    } catch (e) {
    }
  }
  function clearStore() {
    try {
      window.sessionStorage.removeItem(persistKey());
    } catch (e) {
    }
  }
  function clearAllPortalStore() {
    try {
      let i;
      const remove = [];
      for (i = 0; i < sessionStorage.length; i++) {
        const k = sessionStorage.key(i);
        if (k && k.indexOf(prefix + ":") === 0) {
          remove.push(k);
        }
      }
      for (i = 0; i < remove.length; i++) {
        sessionStorage.removeItem(remove[i]);
      }
    } catch (e) {
    }
  }
  function cookieHas(name) {
    return typeof document.cookie === "string" && document.cookie.indexOf(name + "=") !== -1;
  }
  function expireClearCookie() {
    document.cookie = "mankai_conv_portal_clear=; Max-Age=0; path=/";
  }
  function normalizeCtx(ctx) {
    ctx = ctx || {};
    const type = String(ctx.object_type || "").replace(/[^a-z0-9_]/gi, "").toLowerCase();
    const id = parseInt(ctx.object_id, 10) || 0;
    if (!type || !id) {
      return null;
    }
    const route = String(ctx.route || "").replace(/[^a-z0-9_]/gi, "").toLowerCase();
    return {
      object_type: type,
      object_id: id,
      route,
      title: String(
        ctx.title || (typeof document !== "undefined" ? document.title : "") || ""
      ).replace(/\s+/g, " ").trim().slice(0, 255),
      path: String(
        ctx.path || (typeof location !== "undefined" && location.pathname ? location.pathname : "") || ""
      )
    };
  }
  function renderChip(ctx) {
    if (!host) {
      return;
    }
    const slot = host.querySelector("[data-cp-conv-context-slot]");
    if (!slot) {
      return;
    }
    slot.innerHTML = "";
    slot.hidden = true;
    if (!ctx) {
      slot.removeAttribute("data-object-type");
      slot.removeAttribute("data-object-id");
      slot.removeAttribute("data-route");
      return;
    }
    slot.setAttribute("data-object-type", ctx.object_type || "");
    slot.setAttribute("data-object-id", String(ctx.object_id || 0));
    slot.setAttribute("data-route", ctx.route || "");
  }
  function setState(name) {
    if (!host) {
      return;
    }
    host.setAttribute("data-cp-conv-drawer-state", name);
  }
  function isOpen() {
    return host && host.getAttribute("data-cp-conv-drawer-state") !== "closed";
  }
  function announce(text) {
    const live = document.getElementById("cp-conv-drawer-live");
    if (!live || !text) {
      return;
    }
    live.textContent = "";
    window.setTimeout(function() {
      live.textContent = text;
    }, 20);
  }
  function focusables() {
    if (!panel) {
      return [];
    }
    return Array.prototype.slice.call(
      panel.querySelectorAll(
        'a[href], button:not([disabled]), textarea:not([disabled]), input:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])'
      )
    ).filter(function(el) {
      return !el.hasAttribute("hidden") && el.offsetParent !== null;
    });
  }
  function trapFocus(ev) {
    if (!isOpen() || ev.key !== "Tab") {
      return;
    }
    const items = focusables();
    if (!items.length) {
      return;
    }
    const first = items[0];
    const last = items[items.length - 1];
    if (ev.shiftKey && document.activeElement === first) {
      ev.preventDefault();
      last.focus();
    } else if (!ev.shiftKey && document.activeElement === last) {
      ev.preventDefault();
      first.focus();
    }
  }
  function pageHasAutoPoller() {
    return !!document.querySelector(
      '[data-cp-conv-thread]:not([data-cp-conv-poll="manual"])'
    );
  }
  function startPoller() {
    if (poller || !conversationId || !window.mankaiConversationPoller || !host) {
      return;
    }
    if (pageHasAutoPoller()) {
      return;
    }
    const thread = host.querySelector("[data-cp-conv-thread]");
    if (!thread) {
      return;
    }
    poller = window.mankaiConversationPoller.bindStaffThread(thread);
  }
  function stopPoller() {
    if (poller && typeof poller.stop === "function") {
      poller.stop();
    }
    poller = null;
  }
  function syncViewport() {
    if (!host) {
      return;
    }
    const hidden = cfg.dockHiddenRoutes || [];
    const route = String(cfg.route || "");
    host.setAttribute(
      "data-dock-hidden",
      hidden.indexOf(route) !== -1 ? "1" : "0"
    );
    if (!window.visualViewport) {
      host.style.setProperty("--cp-conv-kb", "0px");
      return;
    }
    const vv = window.visualViewport;
    const kb = Math.max(0, window.innerHeight - vv.height - vv.offsetTop);
    host.style.setProperty("--cp-conv-kb", kb + "px");
  }
  function setOffline(offline) {
    if (!host) {
      return;
    }
    const off = host.querySelector("[data-cp-conv-offline-banner]");
    const rec = host.querySelector("[data-cp-conv-reconnect-banner]");
    if (off) {
      off.hidden = !offline;
    }
    if (rec) {
      rec.hidden = offline || navigator.onLine !== false;
    }
    if (offline) {
      setState(isOpen() ? "offline" : "closed");
    } else if (isOpen()) {
      setState("composing");
    }
  }
  function launchers() {
    return document.querySelectorAll("[data-cp-conv-drawer-launch]");
  }
  function syncLaunchers(expanded) {
    launchers().forEach(function(btn) {
      btn.setAttribute("aria-expanded", expanded ? "true" : "false");
    });
  }
  function hideUnreadBadges() {
    document.querySelectorAll("[data-cp-conv-unread-badge]").forEach(function(badge) {
      badge.hidden = true;
    });
  }
  function open() {
    if (!host || !panel || !launcher) {
      return;
    }
    lastFocus = document.activeElement;
    setState("opening");
    panel.hidden = false;
    syncLaunchers(true);
    writeStore({ open: true, ctx: heldCtx });
    syncViewport();
    startPoller();
    window.setTimeout(function() {
      if (!isOpen() && host.getAttribute("data-cp-conv-drawer-state") !== "opening") {
        return;
      }
      const status = String(cfg.status || "open");
      if (status === "closed") {
        setState("closed-conversation");
      } else if (!conversationId) {
        setState("empty");
      } else {
        setState("composing");
      }
      const input = document.getElementById("cp-conv-reply-body");
      if (input && !input.disabled) {
        input.focus();
      } else {
        const items = focusables();
        if (items[0]) {
          items[0].focus();
        }
      }
    }, 0);
  }
  function close() {
    if (!host || !panel || !launcher) {
      return;
    }
    setState("closed");
    panel.hidden = true;
    syncLaunchers(false);
    writeStore({ open: false, ctx: heldCtx });
    stopPoller();
    const back = lastFocus && lastFocus.focus ? lastFocus : launcher;
    if (back && back.focus) {
      back.focus();
    }
  }
  function openWith(ctx) {
    heldCtx = normalizeCtx(ctx);
    renderChip(heldCtx);
    writeStore({ ctx: heldCtx, open: true });
    open();
    return heldCtx;
  }
  function onOpenerClick(ev) {
    const btn = ev.target && ev.target.closest ? ev.target.closest("[data-cp-conv-open]") : null;
    if (!btn) {
      return;
    }
    ev.preventDefault();
    openWith({
      object_type: btn.getAttribute("data-object-type") || "",
      object_id: btn.getAttribute("data-object-id") || 0,
      route: btn.getAttribute("data-route") || ""
    });
  }
  function onKey(ev) {
    if (ev.key === "Escape" && isOpen()) {
      ev.preventDefault();
      close();
      return;
    }
    trapFocus(ev);
  }
  function bindComposerState() {
    const form = document.getElementById("cp-conv-reply");
    if (!form || form.getAttribute("data-cp-conv-drawer-bound") === "1") {
      return;
    }
    form.setAttribute("data-cp-conv-drawer-bound", "1");
    form.addEventListener("submit", function() {
      setState("sending");
    });
    const err = document.getElementById("cp-conv-reply-error");
    if (err) {
      const obs = new MutationObserver(function() {
        if (err.hidden || !err.textContent) {
          if (isOpen() && host.getAttribute("data-cp-conv-drawer-state") === "sending") {
            setState("composing");
          }
          return;
        }
        setState("failed-send");
      });
      obs.observe(err, {
        attributes: true,
        childList: true,
        characterData: true,
        subtree: true
      });
    }
    const retry = host.querySelector("[data-cp-conv-retry]");
    if (retry) {
      retry.addEventListener("click", function() {
        if (form.requestSubmit) {
          form.requestSubmit();
        } else {
          form.dispatchEvent(
            new Event("submit", {
              cancelable: true,
              bubbles: true
            })
          );
        }
      });
    }
  }
  function watchNewMessages() {
    const log = document.getElementById("cp-conv-thread-log");
    if (!log) {
      return;
    }
    let lastSeq = "";
    const obs = new MutationObserver(function() {
      const last = log.querySelector(".cp-conv-msg:last-of-type");
      const seq = last ? String(last.getAttribute("data-seq") || "") : "";
      if (last && seq && seq !== lastSeq) {
        lastSeq = seq;
        if (!document.getElementById("cp-conv-live")) {
          const author = last.querySelector(".cp-conv-msg__author");
          const body = last.querySelector(".cp-conv-msg__body");
          const who = author ? author.textContent : "";
          let text = body ? body.textContent.replace(/\s+/g, " ").slice(0, 160) : "";
          if (!text && last.querySelector(".cp-conv-msg__attachment--image")) {
            text = cfg.strings && cfg.strings.image || "Image";
          }
          announce(who ? who + ": " + text : text);
        }
        if (isOpen()) {
          hideUnreadBadges();
        }
      }
    });
    obs.observe(log, { childList: true });
  }
  function boot() {
    host = document.querySelector("[data-cp-conv-drawer]");
    if (!host) {
      return;
    }
    panel = document.getElementById("cp-conv-drawer-panel");
    launcher = document.querySelector("[data-cp-conv-drawer-launch]");
    if (!panel || !launcher) {
      return;
    }
    if (cookieHas("mankai_conv_portal_clear")) {
      clearAllPortalStore();
      expireClearCookie();
    }
    const stored = readStore();
    if (cfg.pageCtx && (cfg.pageCtx.object_type || cfg.pageCtx.object_id)) {
      heldCtx = normalizeCtx(cfg.pageCtx);
      renderChip(heldCtx);
    } else if (stored.ctx) {
      heldCtx = normalizeCtx(stored.ctx);
      renderChip(heldCtx);
    }
    launchers().forEach(function(btn) {
      btn.addEventListener("click", function() {
        if (isOpen()) {
          close();
        } else {
          open();
        }
      });
    });
    const closer = host.querySelector("[data-cp-conv-drawer-close]");
    if (closer) {
      closer.addEventListener("click", close);
    }
    document.addEventListener("click", onOpenerClick);
    document.addEventListener("keydown", onKey);
    window.addEventListener("online", function() {
      setOffline(false);
    });
    window.addEventListener("offline", function() {
      setOffline(true);
    });
    if (window.visualViewport) {
      window.visualViewport.addEventListener("resize", syncViewport);
      window.visualViewport.addEventListener("scroll", syncViewport);
    }
    window.addEventListener("resize", syncViewport);
    syncViewport();
    bindComposerState();
    watchNewMessages();
    window.mankaiConversation = api;
    if (stored.open) {
      open();
    } else {
      setState("closed");
    }
    if (navigator.onLine === false) {
      setOffline(true);
    }
  }
  var api = {
    openWith,
    getContext() {
      return heldCtx;
    },
    clearContext() {
      heldCtx = null;
      renderChip(null);
      writeStore({ ctx: null });
    },
    open,
    close,
    isOpen,
    clearDraft: clearStore
  };
  window.mankaiConversation = api;
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", boot);
  } else {
    boot();
  }
})();
