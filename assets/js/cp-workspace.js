(function() {
  "use strict";
  const boot = window.mankaiWorkspaceBoot || null;
  const root = document.getElementById("cp-ws");
  if (!boot || !root) {
    return;
  }
  let readyShim = window.__mankaiWsReadyShim;
  if (!readyShim || typeof readyShim !== "object") {
    readyShim = window.__mankaiWsReadyShim = { depth: 0, pending: 0 };
    const origDocAdd = document.addEventListener.bind(document);
    const origWinAdd = window.addEventListener.bind(window);
    let domReadyFired = document.readyState === "interactive" || document.readyState === "complete";
    let loadFired = document.readyState === "complete";
    origDocAdd("DOMContentLoaded", function() {
      domReadyFired = true;
    });
    origWinAdd("load", function() {
      loadFired = true;
    });
    document.addEventListener = function(type, fn, opts) {
      if (type === "DOMContentLoaded" && domReadyFired && cpWsFragmentScopeActive() && typeof fn === "function") {
        try {
          fn.call(document, new Event("DOMContentLoaded"));
        } catch (e) {
          cpWsFragmentError(e);
        }
        return;
      }
      return origDocAdd(type, fn, opts);
    };
    window.addEventListener = function(type, fn, opts) {
      if (type === "load" && loadFired && cpWsFragmentScopeActive() && typeof fn === "function") {
        try {
          fn.call(window, new Event("load"));
        } catch (e) {
          cpWsFragmentError(e);
        }
        return;
      }
      return origWinAdd(type, fn, opts);
    };
  }
  function cpWsFragmentScopeActive() {
    const s = window.__mankaiWsReadyShim;
    return !!s && typeof s === "object" && (s.depth > 0 || s.pending > 0);
  }
  function cpWsFragmentError(e) {
    if (window.console && window.console.error) {
      window.console.error(
        "[cp-workspace] fragment ready handler threw",
        e
      );
    }
  }
  function runFragmentScope(fn) {
    const s = window.__mankaiWsReadyShim;
    const scoped = !!s && typeof s === "object";
    if (scoped) {
      s.depth++;
    }
    try {
      return fn();
    } finally {
      if (scoped && s.depth > 0) {
        s.depth--;
      }
    }
  }
  function runFragmentScript(spec, place) {
    const s = document.createElement("script");
    const shim = window.__mankaiWsReadyShim;
    let held = false;
    if (spec.src) {
      if (shim && typeof shim === "object") {
        shim.pending++;
        held = true;
      }
      s.onload = s.onerror = function() {
        if (held) {
          held = false;
          if (shim.pending > 0) {
            shim.pending--;
          }
        }
      };
      s.src = spec.src;
    } else {
      s.textContent = spec.code || "";
    }
    runFragmentScope(function() {
      place(s);
    });
  }
  const i18n = boot.i18n || {};
  const mainBody = document.getElementById("cp-ws-main-body");
  const mainScroll = document.getElementById("cp-ws-main-scroll");
  const rowsEl = document.getElementById("cp-ws-rows");
  const listScroll = document.getElementById("cp-ws-list-scroll");
  const loadMoreBtn = document.getElementById("cp-ws-load-more");
  const loadMoreFoot = document.getElementById("cp-ws-list-foot");
  const searchInput = document.getElementById("cp-ws-search");
  const liveEl = document.getElementById("cp-ws-live");
  const state = {
    id: parseInt(root.getAttribute("data-selected-id") || "0", 10) || 0,
    mode: root.getAttribute("data-mode") || "",
    view: root.getAttribute("data-view") || boot.defaultView,
    status: root.getAttribute("data-status") || "",
    attention: root.getAttribute("data-attention") || "",
    search: root.getAttribute("data-search") || ""
  };
  let dirty = false;
  let fetchToken = 0;
  let panelToken = 0;
  let listToken = 0;
  let searchTimer = null;
  function announce(msg) {
    if (liveEl) {
      liveEl.textContent = msg || "";
    }
  }
  function toast(variant, title, message) {
    if (window.mankaiPortalToast && window.mankaiPortalToast.show) {
      window.mankaiPortalToast.show({
        variant,
        title,
        message: message || ""
      });
    }
  }
  function fd(extra) {
    const f = new FormData();
    f.append("nonce", boot.nonce);
    f.append("entity", boot.entity);
    f.append("cp_view", state.view || "");
    f.append("cp_filter_status", state.status || "");
    f.append("cp_filter_action", state.attention || "");
    f.append("cp_search", state.search || "");
    if (state.id < 0 && boot.altIdParam) {
      f.append(boot.altIdParam, String(-state.id));
    } else if (state.id && state.mode === "edit") {
      f.append(boot.editParam, String(state.id));
    } else if (state.id) {
      f.append(boot.idParam, String(state.id));
    }
    if (extra) {
      Object.keys(extra).forEach(function(k) {
        f.append(k, extra[k]);
      });
    }
    return f;
  }
  function postJSON(formData) {
    return fetch(boot.ajaxUrl, {
      method: "POST",
      body: formData,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json();
    });
  }
  function extractScriptsFromHtml(html) {
    const jsType = /^(module|(text|application)\/(java|ecma)script)?$/i;
    const items = [];
    const cleaned = String(html || "").replace(
      /<script\b([^>]*)>([\s\S]*?)<\/script>/gi,
      function(full, attrs, body) {
        const type = /\stype\s*=\s*["']?\s*([^"'\s>;]*)/i.exec(attrs);
        if (type && !jsType.test(type[1])) {
          return full;
        }
        const m = /\bsrc\s*=\s*(["'])(.*?)\1/i.exec(attrs);
        const src = m ? m[2] : "";
        items.push({ src, code: src ? "" : body });
        return "";
      }
    );
    return { html: cleaned, items };
  }
  function injectHtmlWithScripts(el, html) {
    if (!el) {
      return;
    }
    const parts = extractScriptsFromHtml(html);
    el.innerHTML = parts.html;
    parts.items.forEach(function(item) {
      runFragmentScript(item, (s) => el.appendChild(s));
    });
  }
  function isAdminStaffHost(href) {
    try {
      const u = href instanceof URL ? href : new URL(
        href || window.location.href,
        window.location.origin
      );
      if ((u.searchParams.get("page") || "") === "mankai") {
        return true;
      }
      return /admin\.php$/i.test(u.pathname || "");
    } catch (e) {
      return false;
    }
  }
  function buildUrl(overrides) {
    let loc;
    try {
      loc = new URL(window.location.href);
    } catch (e) {
      loc = null;
    }
    let u;
    try {
      u = new URL(
        boot.baseUrl || (loc ? loc.href : window.location.href),
        window.location.origin
      );
    } catch (e) {
      u = loc ? new URL(loc.href) : new URL(window.location.href);
    }
    if (loc && isAdminStaffHost(loc)) {
      if (!/admin\.php$/i.test(u.pathname || "")) {
        u.pathname = loc.pathname;
      }
      u.searchParams.set("page", "mankai");
      const route = u.searchParams.get("route") || loc.searchParams.get("route") || boot.route || "";
      if (route) {
        u.searchParams.set("route", route);
      }
    }
    if (loc) {
      [
        "cp_account",
        "cp_open_add_client",
        "cp_add_gallery",
        "cp_add_session",
        "cp_quick_session"
      ].forEach(function(k) {
        if (!u.searchParams.has(k) && loc.searchParams.has(k)) {
          u.searchParams.set(k, loc.searchParams.get(k));
        }
      });
    }
    const s = {
      view: state.view,
      status: state.status,
      attention: state.attention,
      search: state.search,
      id: state.id,
      mode: state.mode
    };
    if (overrides) {
      Object.keys(overrides).forEach(function(k) {
        s[k] = overrides[k];
      });
    }
    if (s.view && s.view !== boot.defaultView) {
      u.searchParams.set("cp_view", s.view);
    }
    if (s.status) {
      u.searchParams.set("cp_filter_status", s.status);
    }
    if (s.attention) {
      u.searchParams.set("cp_filter_action", s.attention);
    }
    if (s.search) {
      u.searchParams.set("cp_search", s.search);
    }
    if (s.id < 0 && boot.altIdParam) {
      u.searchParams.set(boot.altIdParam, String(-s.id));
    } else if (s.id && s.mode === "edit") {
      u.searchParams.set(boot.editParam, String(s.id));
    } else if (s.id) {
      u.searchParams.set(boot.idParam, String(s.id));
    }
    return u.toString();
  }
  function historyState() {
    return {
      cpWs: true,
      id: state.id,
      mode: state.mode,
      listScroll: listScroll ? listScroll.scrollTop : 0
    };
  }
  function pushUrl() {
    const prev = window.history.state || {};
    prev.cpWs = true;
    prev.listScroll = listScroll ? listScroll.scrollTop : 0;
    window.history.replaceState(prev, "", window.location.href);
    window.history.pushState(historyState(), "", buildUrl());
  }
  function replaceUrl() {
    window.history.replaceState(historyState(), "", buildUrl());
  }
  function confirmDiscard() {
    const guard = window.mankaiPortalUnsavedGuard;
    return guard.confirmLeave(document.getElementById("cp-sv-side-panel")).then(function(ok) {
      if (!ok || !dirty) {
        return ok;
      }
      return guard.ask().then(function(leave) {
        dirty = !leave;
        return leave;
      });
    });
  }
  document.addEventListener(
    "input",
    function(e) {
      if (state.mode !== "edit") {
        return;
      }
      if (mainBody && mainBody.contains(e.target) && !e.target.closest(
        '[type="search"], .cp-ws-rail__search, .cp-conv-workspace__search'
      )) {
        dirty = true;
      }
    },
    true
  );
  document.addEventListener(
    "change",
    function(e) {
      if (state.mode !== "edit") {
        return;
      }
      if (mainBody && mainBody.contains(e.target) && !e.target.closest(
        '[type="search"], .cp-ws-rail__search, .cp-conv-workspace__search'
      )) {
        dirty = true;
      }
    },
    true
  );
  window.addEventListener("beforeunload", function(e) {
    if (dirty) {
      e.preventDefault();
      e.returnValue = "";
      return "";
    }
  });
  function syncStacked() {
    const stacked = window.matchMedia && window.matchMedia("(max-width: 1024px)").matches;
    root.classList.toggle("cp-ws--stacked", !!stacked);
    root.classList.toggle(
      "cp-ws--detail-open",
      !!(stacked && state.id)
    );
  }
  window.addEventListener("resize", syncStacked);
  let paneLoaderSvgHtml = "";
  function paneLoaderSvgMarkup() {
    if (paneLoaderSvgHtml) {
      return paneLoaderSvgHtml;
    }
    if (window.mankaiLoaderApi && window.mankaiLoaderApi.logo) {
      paneLoaderSvgHtml = window.mankaiLoaderApi.logo();
    }
    return paneLoaderSvgHtml;
  }
  function paneLoader(label) {
    const lbl = label || i18n.loading || "Loading\u2026";
    const safe = String(lbl).replace(/&/g, "&amp;").replace(/"/g, "&quot;").replace(/</g, "&lt;");
    return '<div class="cp-mankai-loader cp-mankai-loader--pane" role="status" aria-busy="true" aria-live="polite" aria-label="' + safe + '"><div class="cp-mankai-loader__inner">' + paneLoaderSvgMarkup() + "</div></div>";
  }
  function paneSkeleton(label) {
    return paneLoader(label);
  }
  function paneError(message, retryId, retryMode) {
    const wrap = document.createElement("div");
    wrap.className = "cp-ws-error";
    const p = document.createElement("p");
    p.className = "cp-ws-error__text";
    p.textContent = message || i18n.loadFailed;
    const btn = document.createElement("button");
    btn.type = "button";
    btn.className = "crm-btn crm-btn--secondary crm-btn--sm";
    btn.textContent = i18n.tryAgain || "Try again";
    btn.addEventListener("click", function() {
      if (retryMode === "edit") {
        openEdit(retryId, { history: "none" });
      } else {
        selectRecord(retryId, { history: "none" });
      }
    });
    wrap.appendChild(p);
    wrap.appendChild(btn);
    return wrap;
  }
  function setPaneHtml(html, chromeOpts) {
    closeWsActionSheet();
    injectHtmlWithScripts(mainBody, html);
    if (mainScroll) {
      mainScroll.scrollTop = 0;
    }
    syncUnifiedChrome(chromeOpts || {});
  }
  function setChromeTitle(text) {
    const el = document.getElementById("cp-ws-chrome-title");
    if (!el) {
      return;
    }
    var fallback = el.getAttribute("data-cp-chrome-default-title") || "";
    el.textContent = text && String(text).trim() ? String(text).trim() : fallback;
  }
  function sessionStatusVariant(status) {
    const map = {
      payment_pending: "warning",
      booked: "info",
      confirmed: "info",
      shoot_completed: "success",
      completed: "success",
      delivered: "success",
      cancelled: "danger",
      canceled: "danger",
      no_show: "warning"
    };
    return map[status] || "neutral";
  }
  function setChromeStatus(status, label) {
    const el = document.getElementById("cp-sv-chrome-status");
    if (!el) {
      return;
    }
    status = String(status || "").replace(/[^a-z0-9_\-]/g, "");
    label = String(label || "").trim();
    const variant = status ? sessionStatusVariant(status) : "";
    el.className = "cp-admin-status" + (variant ? " cp-admin-status--" + variant : "");
    el.textContent = label;
    if (label) {
      el.removeAttribute("hidden");
    } else {
      el.setAttribute("hidden", "hidden");
    }
  }
  function syncSessionChromeStatus(opts) {
    if (boot.entity !== "session") {
      return;
    }
    opts = opts || {};
    if (state.mode === "edit" || !state.id) {
      setChromeStatus("", "");
      return;
    }
    if (opts.status !== void 0 || opts.statusLabel !== void 0) {
      setChromeStatus(opts.status || "", opts.statusLabel || "");
      return;
    }
    const wrap = mainBody ? mainBody.querySelector(".cp-sv-wrap[data-cp-session-status]") : null;
    if (wrap) {
      setChromeStatus(
        wrap.getAttribute("data-cp-session-status") || "",
        wrap.getAttribute("data-cp-session-status-label") || ""
      );
    }
  }
  function clearChromeHosts() {
    const primary = document.getElementById("cp-ws-chrome-primary");
    if (primary) {
      primary.innerHTML = "";
    }
  }
  function toolbarHasHoistable(tb, mode) {
    if (!tb) {
      return false;
    }
    if (mode === "edit") {
      return !!tb.querySelector(".cp-ws-ptoolbar__end > *");
    }
    const kids = tb.children;
    for (let i = 0; i < kids.length; i++) {
      const node = kids[i];
      if (!node.classList) {
        return true;
      }
      if (node.classList.contains("cp-ws-back-btn") || node.classList.contains("cp-ws-ptoolbar__spacer")) {
        continue;
      }
      return true;
    }
    return false;
  }
  function syncUnifiedChrome(opts) {
    opts = opts || {};
    const primary = document.getElementById("cp-ws-chrome-primary");
    var searchWrap = document.querySelector(".cp-ws-chrome-search");
    var filterPop = document.getElementById("cp-ws-filterpop");
    if (!primary) {
      return;
    }
    var tb = mainBody ? mainBody.querySelector(".cp-ws-ptoolbar") : null;
    if (!tb) {
      clearChromeHosts();
      if (searchWrap) {
        searchWrap.hidden = false;
      }
      if (filterPop) {
        filterPop.hidden = false;
      }
      if (opts.title !== void 0) {
        setChromeTitle(opts.title);
      } else if (!state.id) {
        setChromeTitle("");
      }
      syncSessionChromeStatus(opts);
      return;
    }
    const mode = tb.getAttribute("data-ws-toolbar-mode") || "view";
    const hoistControls = toolbarHasHoistable(tb, mode);
    [
      "data-cp-entity-panel-nonce",
      "data-cp-entity-type",
      "data-cp-entity-id"
    ].forEach(function(attr) {
      const v = tb.getAttribute(attr);
      if (v !== null) {
        primary.setAttribute(attr, v);
      }
    });
    primary.setAttribute("data-cp-ws-entity-ctx", "");
    if (mode === "edit") {
      if (searchWrap) {
        searchWrap.hidden = true;
      }
      if (filterPop) {
        filterPop.hidden = true;
      }
      const editTitle = tb.querySelector(".cp-ws-ptoolbar__title");
      if (editTitle) {
        setChromeTitle(editTitle.textContent || "");
      } else if (opts.title) {
        setChromeTitle(
          (i18n.editingTitle || "Editing: %s").replace(
            "%s",
            opts.title
          )
        );
      }
      if (hoistControls) {
        primary.innerHTML = "";
        Array.prototype.slice.call(tb.querySelectorAll(".cp-ws-ptoolbar__end > *")).forEach(function(node) {
          primary.appendChild(node);
        });
      }
    } else {
      if (searchWrap) {
        searchWrap.hidden = false;
      }
      if (filterPop) {
        filterPop.hidden = false;
      }
      if (opts.title) {
        setChromeTitle(opts.title);
      }
      const splitMenus = tb.querySelector(".cp-ws-split-menus");
      if (boot.entity === "session" && splitMenus) {
        primary.innerHTML = "";
        primary.appendChild(splitMenus);
      } else if (hoistControls) {
        primary.innerHTML = "";
        Array.prototype.slice.call(tb.children).forEach(function(node) {
          if (node.classList && (node.classList.contains("cp-ws-back-btn") || node.classList.contains(
            "cp-ws-ptoolbar__spacer"
          ))) {
            return;
          }
          primary.appendChild(node);
        });
      }
    }
    tb.setAttribute("hidden", "hidden");
    tb.style.display = "none";
    syncSessionChromeStatus(opts);
  }
  function focusPane() {
    const h = document.getElementById("cp-ws-chrome-title") || mainBody.querySelector(
      "h1, .cp-sv-at-glance-head__title, .cp-ws-ptoolbar__title"
    );
    if (h) {
      h.setAttribute("tabindex", "-1");
      try {
        h.focus({ preventScroll: true });
      } catch (e) {
        h.focus();
      }
    }
  }
  function markActiveRow() {
    const rows = rowsEl ? rowsEl.querySelectorAll(".cp-ws-row") : [];
    Array.prototype.forEach.call(rows, function(r) {
      const attr = r.getAttribute("data-ws-row");
      const is = attr !== null && state.id !== 0 && parseInt(attr, 10) === state.id;
      r.classList.toggle("is-active", is);
      if (is) {
        r.setAttribute("aria-current", "true");
      } else {
        r.removeAttribute("aria-current");
      }
    });
  }
  function selectRecord(id, opts) {
    opts = opts || {};
    id = parseInt(id, 10) || 0;
    if (!id) {
      return;
    }
    confirmDiscard().then(function(ok) {
      if (!ok) {
        return;
      }
      dismissRecordScopedUi();
      state.id = id;
      state.mode = "view";
      markActiveRow();
      syncStacked();
      if (opts.history === "push") {
        pushUrl();
      } else if (opts.history === "replace") {
        replaceUrl();
      }
      const token = ++fetchToken;
      const title = (opts.title || "").trim();
      announce(
        title ? (i18n.loadingName || "Loading %s\u2026").replace(
          "%s",
          title
        ) : i18n.loading || "Loading\u2026"
      );
      mainBody.setAttribute("aria-busy", "true");
      setPaneHtml(paneSkeleton());
      postJSON(
        fd({ action: "mankai_workspace_detail", id: String(id) })
      ).then(function(d) {
        if (token !== fetchToken) {
          return;
        }
        mainBody.removeAttribute("aria-busy");
        if (d && d.success && d.data && d.data.html) {
          setPaneHtml(d.data.html, {
            title: d.data.title || opts.title || "",
            status: d.data.status || "",
            statusLabel: d.data.status_label || ""
          });
          announce(i18n.loaded || "Loaded");
          if (opts.focus !== false) {
            focusPane();
          }
        } else if (d && !d.success && d.data && d.data.code === "not_found") {
          handleGone(id, d.data.message);
        } else {
          mainBody.innerHTML = "";
          mainBody.appendChild(
            paneError(
              d && d.data && d.data.message || i18n.loadFailed,
              id,
              "view"
            )
          );
        }
      }).catch(function() {
        if (token !== fetchToken) {
          return;
        }
        mainBody.removeAttribute("aria-busy");
        mainBody.innerHTML = "";
        mainBody.appendChild(
          paneError(i18n.networkError, id, "view")
        );
      });
    });
  }
  function handleGone(id, message) {
    const row = rowsEl ? rowsEl.querySelector('.cp-ws-row[data-ws-row="' + id + '"]') : null;
    if (row) {
      row.remove();
    }
    toast("error", i18n.error || "Error", message || i18n.gone);
    state.id = 0;
    state.mode = "";
    replaceUrl();
    refreshList(true);
    postEmptyPane(message || i18n.gone);
    syncStacked();
  }
  function postEmptyPane(message) {
    dismissRecordScopedUi();
    const wrap = document.createElement("div");
    wrap.className = "cp-ws-empty";
    const inner = document.createElement("div");
    inner.className = "cp-ws-empty__inner";
    const p = document.createElement("p");
    p.className = "cp-ws-empty__text";
    p.textContent = message || i18n.selectPrompt || "";
    inner.appendChild(p);
    wrap.appendChild(inner);
    mainBody.innerHTML = "";
    mainBody.appendChild(wrap);
  }
  function goList(opts) {
    opts = opts || {};
    confirmDiscard().then(function(ok) {
      if (!ok) {
        return;
      }
      state.id = 0;
      state.mode = "";
      markActiveRow();
      syncStacked();
      replaceUrl();
      postEmptyPane("");
    });
  }
  function openEdit(id, opts) {
    opts = opts || {};
    id = parseInt(id, 10) || 0;
    if (!id) {
      return;
    }
    if (boot.entity === "print_order" || boot.entity === "invoice") {
      selectRecord(id, opts.history ? opts : { history: "replace" });
      return;
    }
    dismissRecordScopedUi();
    state.id = id;
    state.mode = "edit";
    markActiveRow();
    syncStacked();
    if (opts.history === "push") {
      pushUrl();
    } else if (opts.history === "replace") {
      replaceUrl();
    }
    const token = ++fetchToken;
    announce(i18n.loading || "Loading\u2026");
    mainBody.setAttribute("aria-busy", "true");
    setPaneHtml(paneSkeleton());
    postJSON(fd({ action: "mankai_workspace_edit", id: String(id) })).then(function(d) {
      if (token !== fetchToken) {
        return;
      }
      mainBody.removeAttribute("aria-busy");
      if (d && d.success && d.data && d.data.html) {
        dirty = false;
        setPaneHtml(d.data.html, { title: d.data.title || "" });
        announce(i18n.loaded || "Loaded");
        const firstField = mainBody.querySelector(
          'form input:not([type="hidden"]), form select, form textarea'
        );
        if (firstField) {
          try {
            firstField.focus({ preventScroll: true });
          } catch (e) {
          }
        }
      } else if (d && !d.success && d.data && d.data.code === "not_found") {
        handleGone(id, d.data.message);
      } else {
        mainBody.innerHTML = "";
        mainBody.appendChild(
          paneError(
            d && d.data && d.data.message || i18n.loadFailed,
            id,
            "edit"
          )
        );
      }
    }).catch(function() {
      if (token !== fetchToken) {
        return;
      }
      mainBody.removeAttribute("aria-busy");
      mainBody.innerHTML = "";
      mainBody.appendChild(
        paneError(i18n.networkError, id, "edit")
      );
    });
  }
  function exitEdit() {
    confirmDiscard().then(function(ok) {
      if (!ok) {
        return;
      }
      const h = window.history.state;
      if (h && h.cpWs && h.mode === "edit" && state.id) {
        state.mode = "view";
        selectRecord(state.id, { history: "replace" });
      } else {
        state.mode = "view";
        selectRecord(state.id, { history: "replace" });
      }
    });
  }
  document.addEventListener(
    "submit",
    function(e) {
      const form = e.target;
      if (!form || form.id !== boot.formId || !mainBody.contains(form)) {
        return;
      }
      e.preventDefault();
      const saveBtns = document.querySelectorAll(
        ".cp-ws-save-btn, #" + boot.formId + ' [type="submit"]'
      );
      Array.prototype.forEach.call(saveBtns, function(b) {
        b.disabled = true;
      });
      const stateEl = document.querySelector("[data-ws-save-state]");
      if (stateEl) {
        stateEl.textContent = i18n.loading || "Saving\u2026";
        stateEl.className = "cp-ws-ptoolbar__savestate is-saving";
      }
      const f = new FormData(form);
      f.set("action", "mankai_workspace_save");
      f.append("nonce", boot.nonce);
      f.append("entity", boot.entity);
      f.append("cp_view", state.view || "");
      f.append("cp_filter_status", state.status || "");
      f.append("cp_filter_action", state.attention || "");
      f.append("cp_search", state.search || "");
      postJSON(f).then(function(d) {
        Array.prototype.forEach.call(saveBtns, function(b) {
          b.disabled = false;
        });
        if (d && d.success && d.data) {
          dirty = false;
          state.mode = "view";
          if (d.data.detail_html) {
            setPaneHtml(d.data.detail_html, {
              title: d.data.title || "",
              status: d.data.status || "",
              statusLabel: d.data.status_label || ""
            });
          }
          if (d.data.row_html) {
            patchRow(d.data.id, d.data.row_html);
          }
          if (d.data.counts) {
            applyCounts(d.data.counts);
          }
          window.history.replaceState(
            historyState(),
            "",
            d.data.view_url || buildUrl()
          );
          toast(
            d.data.notice_variant || "success",
            d.data.notice_title || i18n.saved || "Saved",
            d.data.notice || ""
          );
          announce(i18n.saved || "Saved");
          focusPane();
        } else {
          const msg = d && d.data && d.data.message || i18n.saveFailed;
          if (stateEl) {
            stateEl.textContent = msg;
            stateEl.className = "cp-ws-ptoolbar__savestate is-error";
          }
          toast("error", i18n.error || "Error", msg);
          announce(msg);
        }
      }).catch(function() {
        Array.prototype.forEach.call(saveBtns, function(b) {
          b.disabled = false;
        });
        if (stateEl) {
          stateEl.textContent = i18n.networkError;
          stateEl.className = "cp-ws-ptoolbar__savestate is-error";
        }
        toast("error", i18n.error || "Error", i18n.networkError);
      });
    },
    true
  );
  function patchRow(id, html) {
    const row = rowsEl ? rowsEl.querySelector('.cp-ws-row[data-ws-row="' + id + '"]') : null;
    if (!row) {
      return;
    }
    const tpl = document.createElement("template");
    tpl.innerHTML = html.trim();
    const fresh = tpl.content.firstElementChild;
    if (fresh) {
      row.replaceWith(fresh);
      markActiveRow();
    }
  }
  function wsHasMore(val) {
    return val === true || val === 1 || val === "1";
  }
  function syncLoadMoreFoot(hasMore) {
    const show = wsHasMore(hasMore);
    if (loadMoreBtn) {
      loadMoreBtn.hidden = !show;
    }
    if (loadMoreFoot) {
      loadMoreFoot.hidden = !show;
    }
  }
  function refreshList(resetScroll) {
    if (!rowsEl) {
      return;
    }
    const token = ++listToken;
    if (rowsEl) {
      rowsEl.setAttribute("aria-busy", "true");
      rowsEl.classList.add("is-loading");
    }
    postJSON(
      fd({
        action: "mankai_workspace_list",
        offset: "0",
        last_group: ""
      })
    ).then(function(d) {
      if (token !== listToken || !rowsEl) {
        return;
      }
      rowsEl.removeAttribute("aria-busy");
      rowsEl.classList.remove("is-loading");
      if (d && d.success && d.data) {
        rowsEl.innerHTML = d.data.rows_html || "";
        rowsEl.setAttribute(
          "data-offset",
          String(d.data.offset != null ? d.data.offset : 0)
        );
        rowsEl.setAttribute(
          "data-last-group",
          d.data.last_group || ""
        );
        syncLoadMoreFoot(d.data.has_more);
        if (d.data.counts) {
          applyCounts(d.data.counts);
        }
        markActiveRow();
        if (resetScroll && listScroll) {
          listScroll.scrollTop = 0;
        }
      }
    }).catch(function() {
      if (rowsEl) {
        rowsEl.removeAttribute("aria-busy");
        rowsEl.classList.remove("is-loading");
      }
    });
  }
  if (loadMoreBtn) {
    loadMoreBtn.addEventListener("click", function() {
      if (!rowsEl) {
        return;
      }
      const offset = parseInt(rowsEl.getAttribute("data-offset") || "0", 10) || 0;
      const lastGroup = rowsEl.getAttribute("data-last-group") || "";
      loadMoreBtn.disabled = true;
      loadMoreBtn.classList.add("is-loading");
      postJSON(
        fd({
          action: "mankai_workspace_list",
          offset: String(offset),
          last_group: lastGroup
        })
      ).then(function(d) {
        loadMoreBtn.disabled = false;
        loadMoreBtn.classList.remove("is-loading");
        if (d && d.success && d.data) {
          if (d.data.rows_html) {
            rowsEl.insertAdjacentHTML(
              "beforeend",
              d.data.rows_html
            );
          }
          rowsEl.setAttribute(
            "data-offset",
            String(
              d.data.offset != null ? d.data.offset : offset
            )
          );
          rowsEl.setAttribute(
            "data-last-group",
            d.data.last_group || lastGroup
          );
          syncLoadMoreFoot(d.data.has_more);
          markActiveRow();
          if (!d.data.rows_html && !wsHasMore(d.data.has_more)) {
            syncLoadMoreFoot(false);
          }
        } else {
          toast(
            "error",
            i18n.error || "Error",
            d && d.data && d.data.message || i18n.loadFailed || "Could not load more."
          );
        }
      }).catch(function() {
        loadMoreBtn.disabled = false;
        loadMoreBtn.classList.remove("is-loading");
        toast(
          "error",
          i18n.error || "Error",
          i18n.networkError || "Network error."
        );
      });
    });
  }
  function applyCounts(counts) {
    if (!counts) {
      return;
    }
    const sets = {
      view: counts.views || {},
      status: counts.statuses || {},
      attention: counts.attention || {}
    };
    Object.keys(sets).forEach(function(group) {
      Object.keys(sets[group]).forEach(function(key) {
        const el = document.querySelector(
          '[data-ws-count="' + group + ":" + key + '"]'
        );
        if (el) {
          const n = parseInt(sets[group][key], 10) || 0;
          el.textContent = n > 200 ? "200+" : String(n);
        }
      });
    });
  }
  function syncSelectValue(id, value) {
    const el = document.getElementById(id);
    if (el) {
      el.value = value || "";
    }
  }
  function syncFilterControls() {
    syncSelectValue("cp-ws-view-select", state.view || boot.defaultView);
    syncSelectValue("cp-ws-status-select", state.status);
    syncSelectValue("cp-ws-attention-select", state.attention);
    if (searchInput && searchInput.value !== state.search) {
      searchInput.value = state.search || "";
    }
    const navItems = document.querySelectorAll(
      ".cp-ws-nav__item, .cp-ws-rail__bucket"
    );
    Array.prototype.forEach.call(navItems, function(b) {
      let active = false;
      if (b.hasAttribute("data-ws-view")) {
        active = b.getAttribute("data-ws-view") === state.view && !state.status && !state.attention;
      } else if (b.hasAttribute("data-ws-status")) {
        active = b.getAttribute("data-ws-status") === state.status;
      } else if (b.hasAttribute("data-ws-attention")) {
        active = b.getAttribute("data-ws-attention") === state.attention;
      }
      b.classList.toggle("is-active", active);
      b.setAttribute("aria-pressed", active ? "true" : "false");
    });
    const extra = (state.status ? 1 : 0) + (state.attention ? 1 : 0) + (state.search ? 1 : 0);
    const viewOff = !!(state.view && boot.defaultView && state.view !== boot.defaultView);
    const badge = document.getElementById("cp-ws-filter-badge");
    if (badge) {
      badge.hidden = extra === 0;
      badge.textContent = extra ? String(extra) : "";
    }
    const clearBtn = document.getElementById("cp-ws-filters-clear");
    if (clearBtn) {
      clearBtn.hidden = extra === 0 && !viewOff;
    }
    if (typeof revealClientsRailBucket === "function") {
      revealClientsRailBucket();
    }
  }
  function applyFilters(partial) {
    confirmDiscard().then(function(ok) {
      if (!ok) {
        syncFilterControls();
        return;
      }
      Object.keys(partial).forEach(function(k) {
        state[k] = partial[k];
      });
      syncFilterControls();
      replaceUrl();
      refreshList(true);
    });
  }
  document.addEventListener("click", function(e) {
    const b = e.target.closest(".cp-ws-nav__item, .cp-ws-rail__bucket");
    if (!b) {
      return;
    }
    if (root.getAttribute("data-cp-ws-slider-dragged") === "1") {
      return;
    }
    if (b.hasAttribute("data-ws-view")) {
      applyFilters({
        view: b.getAttribute("data-ws-view"),
        status: "",
        attention: ""
      });
    } else if (b.hasAttribute("data-ws-status")) {
      const sv = b.getAttribute("data-ws-status");
      applyFilters({
        status: state.status === sv ? "" : sv,
        attention: "",
        view: "all"
      });
    } else if (b.hasAttribute("data-ws-attention")) {
      const av = b.getAttribute("data-ws-attention");
      applyFilters({
        attention: state.attention === av ? "" : av,
        status: "",
        view: "all"
      });
    }
  });
  document.addEventListener("change", function(e) {
    if (e.target.id === "cp-ws-view-select") {
      applyFilters({
        view: e.target.value,
        status: state.status,
        attention: state.attention
      });
    }
    if (e.target.id === "cp-ws-status-select") {
      applyFilters({
        status: e.target.value,
        attention: "",
        view: e.target.value ? "all" : state.view
      });
    }
    if (e.target.id === "cp-ws-attention-select") {
      applyFilters({
        attention: e.target.value,
        status: "",
        view: e.target.value ? "all" : state.view
      });
    }
  });
  document.addEventListener("click", function(e) {
    if (e.target && e.target.id === "cp-ws-filters-clear") {
      applyFilters({
        view: boot.defaultView,
        status: "",
        attention: "",
        search: ""
      });
      const pop = document.getElementById("cp-ws-filterpop");
      if (pop) {
        pop.removeAttribute("open");
      }
    }
  });
  if (searchInput) {
    searchInput.addEventListener("input", function() {
      if (searchTimer) {
        clearTimeout(searchTimer);
      }
      searchTimer = setTimeout(function() {
        const next = searchInput.value.trim();
        if (next === (state.search || "")) {
          return;
        }
        applyFilters({ search: next });
      }, 300);
    });
    searchInput.addEventListener("keydown", function(e) {
      if (e.key === "Enter") {
        e.preventDefault();
      }
    });
  }
  document.addEventListener("click", function(e) {
    const row = e.target.closest(".cp-ws-row");
    if (!row || !rowsEl || !rowsEl.contains(row)) {
      return;
    }
    if (e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) {
      return;
    }
    if (row.hasAttribute("data-ws-hard")) {
      return;
    }
    e.preventDefault();
    const id = parseInt(row.getAttribute("data-ws-row") || "0", 10);
    if (id && (id !== state.id || state.mode === "edit")) {
      selectRecord(id, {
        history: "push",
        title: (row.querySelector(".cp-ws-row__title") || {}).textContent
      });
    }
  });
  document.addEventListener("click", function(e) {
    const link = e.target.closest("[data-ws-id-link]");
    if (!link) {
      return;
    }
    e.preventDefault();
    selectRecord(
      parseInt(link.getAttribute("data-ws-id-link") || "0", 10),
      { history: "push" }
    );
  });
  document.addEventListener("keydown", function(e) {
    if (!rowsEl) {
      return;
    }
    const inList = e.target.closest && (e.target.closest("#cp-ws-list") || e.target.classList.contains("cp-ws-row"));
    if (!inList) {
      return;
    }
    const rows = Array.prototype.slice.call(
      rowsEl.querySelectorAll(".cp-ws-row")
    );
    if (!rows.length) {
      return;
    }
    let idx = rows.findIndex(function(r) {
      return r === document.activeElement;
    });
    if (idx === -1) {
      idx = rows.findIndex(function(r) {
        return r.classList.contains("is-active");
      });
    }
    let next = null;
    if (e.key === "ArrowDown") {
      next = rows[Math.min(rows.length - 1, idx + 1)] || rows[0];
    } else if (e.key === "ArrowUp") {
      next = rows[Math.max(0, idx - 1)] || rows[0];
    } else if (e.key === "Home") {
      next = rows[0];
    } else if (e.key === "End") {
      next = rows[rows.length - 1];
    } else {
      return;
    }
    e.preventDefault();
    if (next) {
      next.focus();
    }
  });
  function stepSelection(delta) {
    if (!rowsEl) {
      return;
    }
    const rows = Array.prototype.slice.call(
      rowsEl.querySelectorAll(".cp-ws-row")
    );
    if (!rows.length) {
      return;
    }
    const idx = rows.findIndex(function(r) {
      return parseInt(r.getAttribute("data-ws-row") || "0", 10) === state.id;
    });
    const next = rows[idx + delta];
    if (next) {
      var id = parseInt(next.getAttribute("data-ws-row") || "0", 10);
      selectRecord(id, { history: "push" });
      next.scrollIntoView({ block: "nearest" });
    }
  }
  document.addEventListener("click", function(e) {
    if (e.target.closest("[data-ws-prev]")) {
      stepSelection(-1);
    } else if (e.target.closest("[data-ws-next]")) {
      stepSelection(1);
    } else if (e.target.closest("[data-ws-back]")) {
      e.preventDefault();
      goList({ history: "push" });
    } else if (e.target.closest("[data-ws-cancel]")) {
      e.preventDefault();
      exitEdit();
    }
  });
  document.addEventListener("click", function(e) {
    const btn = e.target.closest(".cp-ws-edit-btn[data-ws-edit]");
    if (!btn) {
      return;
    }
    if (e.ctrlKey || e.metaKey || e.shiftKey) {
      return;
    }
    e.preventDefault();
    openEdit(
      parseInt(
        btn.getAttribute("data-ws-edit") || String(state.id),
        10
      ),
      { history: "push" }
    );
  });
  var wsActionSheetLastFocus = null;
  function closeWsActionSheet() {
    const sheet = document.getElementById("cp-ap-action-sheet");
    if (!sheet || sheet.hasAttribute("hidden")) {
      return;
    }
    sheet.classList.remove("is-open");
    sheet.setAttribute("hidden", "");
    sheet.setAttribute("aria-hidden", "true");
    const openBtn = document.querySelector(".cp-ws-action-sheet__open");
    if (openBtn) {
      openBtn.setAttribute("aria-expanded", "false");
    }
    document.body.style.overflow = "";
    if (wsActionSheetLastFocus && typeof wsActionSheetLastFocus.focus === "function") {
      try {
        wsActionSheetLastFocus.focus();
      } catch (e) {
      }
    }
    wsActionSheetLastFocus = null;
  }
  function openWsActionSheet() {
    const sheet = document.getElementById("cp-ap-action-sheet");
    if (!sheet) {
      return;
    }
    wsActionSheetLastFocus = document.activeElement;
    sheet.removeAttribute("hidden");
    sheet.setAttribute("aria-hidden", "false");
    const openBtn = document.querySelector(".cp-ws-action-sheet__open");
    if (openBtn) {
      openBtn.setAttribute("aria-expanded", "true");
    }
    requestAnimationFrame(function() {
      sheet.classList.add("is-open");
    });
    document.body.style.overflow = "hidden";
    const panel = document.getElementById("cp-ap-action-sheet-panel");
    if (panel && typeof panel.focus === "function") {
      try {
        panel.focus();
      } catch (err) {
      }
    }
  }
  document.addEventListener("click", function(e) {
    if (e.target.closest(".cp-ws-action-sheet__open")) {
      e.preventDefault();
      openWsActionSheet();
      return;
    }
    const sheet = document.getElementById("cp-ap-action-sheet");
    if (!sheet || sheet.hasAttribute("hidden")) {
      return;
    }
    if (e.target.closest(".cp-ap-action-sheet__close")) {
      closeWsActionSheet();
      return;
    }
    if (e.target.closest(".cp-ap-action-sheet__backdrop")) {
      closeWsActionSheet();
      return;
    }
    const bodyEl = sheet.querySelector(".cp-ap-action-sheet__body");
    if (bodyEl && bodyEl.contains(e.target)) {
      const t = e.target.closest(
        "a.cp-ap-action-sheet__row, button.cp-ap-action-sheet__row"
      );
      if (!t || t.classList.contains("cp-ap-action-sheet__close")) {
        return;
      }
      if (t.classList.contains("cp-sv-panel-trigger") || t.classList.contains("cp-sv-quick-payment")) {
        const sheetHref = t.getAttribute("href");
        if (!(cpWsIsModifiedClick(e) && sheetHref && sheetHref !== "#")) {
          e.preventDefault();
        }
      }
      const willPanel = t.classList.contains("cp-sv-panel-trigger") || t.classList.contains("cp-sv-quick-payment");
      const willWf = t.hasAttribute("data-cp-wf-trigger");
      if (willPanel || willWf) {
        window.setTimeout(function() {
          closeWsActionSheet();
        }, 0);
      } else {
        closeWsActionSheet();
      }
    }
  });
  document.addEventListener(
    "keydown",
    function(e) {
      if (e.key !== "Escape") {
        return;
      }
      const sheet = document.getElementById("cp-ap-action-sheet");
      if (!sheet || sheet.hasAttribute("hidden")) {
        return;
      }
      e.preventDefault();
      e.stopImmediatePropagation();
      closeWsActionSheet();
    },
    true
  );
  document.addEventListener("click", function(e) {
    const open = document.querySelector("#cp-ws-filterpop[open]");
    if (open && !open.contains(e.target)) {
      open.removeAttribute("open");
    }
  });
  document.addEventListener("keydown", function(e) {
    if (e.key !== "Escape") {
      return;
    }
    const openPop = document.querySelector("#cp-ws-filterpop[open]");
    if (openPop) {
      openPop.removeAttribute("open");
      const s = openPop.querySelector("summary");
      if (s) {
        s.focus();
      }
    }
    const openMenu = document.querySelector(
      "#cp-ws details.cp-ws-menupop[open]"
    );
    if (openMenu) {
      openMenu.removeAttribute("open");
      const ms = openMenu.querySelector("summary");
      if (ms) {
        ms.focus();
      }
    }
  });
  function cpWsMenupopHost() {
    return document.getElementById("cp-ws-chrome-primary") || document.getElementById("cp-ws") || document;
  }
  document.addEventListener(
    "toggle",
    function(e) {
      const d = e.target;
      if (!d || !d.classList || !d.classList.contains("cp-ws-menupop") || !d.open) {
        return;
      }
      const host = cpWsMenupopHost();
      const openMenus = host.querySelectorAll ? host.querySelectorAll("details.cp-ws-menupop[open]") : [];
      Array.prototype.forEach.call(openMenus, function(other) {
        if (other !== d) {
          other.removeAttribute("open");
        }
      });
    },
    true
  );
  document.addEventListener("click", function(e) {
    if (e.target.closest("details.cp-ws-menupop")) {
      return;
    }
    const host = cpWsMenupopHost();
    if (!host || !host.querySelectorAll) {
      return;
    }
    Array.prototype.forEach.call(
      host.querySelectorAll("details.cp-ws-menupop[open]"),
      function(d) {
        d.removeAttribute("open");
      }
    );
  });
  function hydrateFromLocation() {
    const sp = new URL(window.location.href).searchParams;
    const editId = parseInt(sp.get(boot.editParam) || "0", 10) || 0;
    const viewId = parseInt(sp.get(boot.idParam) || "0", 10) || 0;
    const altId = boot.altIdParam ? parseInt(sp.get(boot.altIdParam) || "0", 10) || 0 : 0;
    const next = {
      id: editId || viewId || (altId ? -altId : 0),
      mode: editId ? "edit" : viewId || altId ? "view" : "",
      view: sp.get("cp_view") || "",
      status: sp.get("cp_filter_status") || "",
      attention: sp.get("cp_filter_action") || "",
      search: sp.get("cp_search") || ""
    };
    if (!next.view && !next.status && !next.attention && !next.search) {
      next.view = boot.defaultView;
    }
    if (!next.view) {
      next.view = "all";
    }
    const filtersChanged = next.view !== state.view || next.status !== state.status || next.attention !== state.attention || next.search !== state.search;
    var selectionChanged = next.id !== state.id || next.mode !== state.mode;
    state.view = next.view;
    state.status = next.status;
    state.attention = next.attention;
    state.search = next.search;
    syncFilterControls();
    if (filtersChanged) {
      refreshList(false);
    }
    if (selectionChanged) {
      state.id = next.id;
      state.mode = next.mode;
      markActiveRow();
      syncStacked();
      if (state.id && state.mode === "edit") {
        openEdit(state.id, { history: "none" });
      } else if (state.id) {
        selectRecord(state.id, { history: "none", focus: false });
      } else {
        dirty = false;
        postEmptyPane("");
      }
    }
  }
  window.addEventListener("popstate", function(e) {
    const proceed = function() {
      hydrateFromLocation();
      const st = e.state;
      if (st && st.cpWs && listScroll && typeof st.listScroll === "number") {
        listScroll.scrollTop = st.listScroll;
      }
    };
    confirmDiscard().then(function(ok) {
      if (ok) {
        proceed();
      } else {
        window.history.pushState(historyState(), "", buildUrl());
      }
    });
  });
  const panelTitles = boot.panelTitles || {};
  function panelEls() {
    return {
      panel: document.getElementById("cp-sv-side-panel"),
      backdrop: document.getElementById("cp-sv-side-panel-backdrop"),
      title: document.getElementById("cp-sv-side-panel-title"),
      body: document.getElementById("cp-sv-side-panel-body")
    };
  }
  function getEntityCtx(el) {
    if (!el || !el.closest) {
      return null;
    }
    const ctx = el.closest(".cp-sv-wrap.cp-sv-view") || el.closest("[data-cp-ws-entity-ctx]") || el.closest(
      ".cp-ap-context-command-bar[data-cp-entity-panel-nonce]"
    );
    if (ctx) {
      return ctx;
    }
    const main = el.closest("#cp-ws-main-body");
    if (main) {
      return main.querySelector("[data-cp-ws-entity-ctx]");
    }
    if (el.closest("#cp-ws-chrome-primary, #cp-ap-context-command-bar")) {
      return mainBody && mainBody.querySelector("[data-cp-ws-entity-ctx]") || document.querySelector(
        "#cp-ws-chrome-primary[data-cp-ws-entity-ctx]"
      );
    }
    return null;
  }
  window.mankaiSvGetEntityCtx = getEntityCtx;
  function lockBodyScroll() {
    if (window.matchMedia && window.matchMedia("(min-width: 1025px)").matches) {
      return;
    }
    document.body.style.overflow = "hidden";
  }
  function dismissRecordScopedUi() {
    closeWsActionSheet();
    closePanel();
    closeWfModal();
  }
  function openPanel(key, el) {
    const p = panelEls();
    if (!p.panel || !p.body) {
      return;
    }
    const ctx = getEntityCtx(el);
    if (!ctx) {
      return;
    }
    closeWfModal();
    const token = ++panelToken;
    const customT = el && el.getAttribute("data-cp-panel-title");
    const t = customT || panelTitles[key] || key;
    if (p.title) {
      p.title.textContent = t;
    }
    p.body.innerHTML = '<div class="cp-sv-side-panel__loading"></div>';
    p.body.firstChild.textContent = i18n.loading || "Loading\u2026";
    p.panel.classList.add("is-open");
    p.panel.setAttribute("aria-hidden", "false");
    if (p.backdrop) {
      p.backdrop.classList.add("is-visible");
      p.backdrop.setAttribute("aria-hidden", "false");
    }
    lockBodyScroll();
    const f = new FormData();
    f.append("action", "mankai_portal_entity_panel_html");
    f.append("nonce", ctx.getAttribute("data-cp-entity-panel-nonce"));
    f.append("entity_type", ctx.getAttribute("data-cp-entity-type"));
    f.append("entity_id", ctx.getAttribute("data-cp-entity-id"));
    f.append("panel", key);
    const panelArg = el && el.getAttribute ? el.getAttribute("data-cp-panel-arg") : "";
    if (panelArg) {
      f.append("panel_arg", panelArg);
    }
    fetch(boot.ajaxUrl, {
      method: "POST",
      body: f,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json();
    }).then(function(d) {
      if (token !== panelToken) {
        return;
      }
      const pe = panelEls();
      if (!pe.body || !pe.panel.classList.contains("is-open")) {
        return;
      }
      if (d.success && d.data && d.data.html) {
        injectHtmlWithScripts(pe.body, d.data.html);
        document.dispatchEvent(
          new CustomEvent("cp-finance-uap-init")
        );
      } else {
        pe.body.innerHTML = cpWsPanelErrorHtml(
          d.data && d.data.message || i18n.error || "Error",
          el
        );
      }
    }).catch(function() {
      if (token !== panelToken) {
        return;
      }
      const pe = panelEls();
      if (pe.body) {
        pe.body.innerHTML = cpWsPanelErrorHtml(
          i18n.networkError || "Network error.",
          el
        );
      }
    });
  }
  function closePanel() {
    panelToken += 1;
    const p = panelEls();
    if (!p.panel) {
      return;
    }
    p.panel.classList.remove("is-open");
    p.panel.setAttribute("aria-hidden", "true");
    if (p.backdrop) {
      p.backdrop.classList.remove("is-visible");
      p.backdrop.setAttribute("aria-hidden", "true");
    }
    document.body.style.overflow = "";
    if (p.body) {
      p.body.innerHTML = "";
    }
    window.mankaiPortalUnsavedGuard.reset(p.panel);
  }
  function cpWsPanelErrorHtml(message, trigger) {
    const esc = function(t) {
      const d = document.createElement("div");
      d.textContent = String(t == null ? "" : t);
      return d.innerHTML.replace(/"/g, "&quot;").replace(/'/g, "&#39;");
    };
    let html = '<p class="description">' + esc(message) + "</p>";
    const href = trigger && trigger.getAttribute ? trigger.getAttribute("href") : "";
    if (href && href !== "#") {
      html += '<p><a class="crm-btn crm-btn--secondary" href="' + esc(href) + '">' + esc(i18n.openFullPage || "Open the full page") + "</a></p>";
    }
    return html;
  }
  function cpWsIsModifiedClick(e) {
    return !!(e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) || typeof e.button === "number" && e.button !== 0;
  }
  document.addEventListener("click", function(e) {
    const tr = e.target.closest(".cp-sv-panel-trigger");
    if (tr) {
      const href = tr.getAttribute("href");
      if (cpWsIsModifiedClick(e) && href && href !== "#") {
        return;
      }
      const ctx = getEntityCtx(tr);
      if (!ctx) {
        return;
      }
      const key = tr.getAttribute("data-cp-panel");
      if (!key) {
        return;
      }
      e.preventDefault();
      window.mankaiPortalUnsavedGuard.confirmLeave(panelEls().panel).then(function(ok) {
        if (ok) {
          openPanel(key, tr);
        }
      });
      return;
    }
    if (e.target.closest("#cp-sv-side-panel .cp-sv-side-panel__close")) {
      closePanel();
      return;
    }
    if (e.target === document.getElementById("cp-sv-side-panel-backdrop")) {
      closePanel();
    }
  });
  document.addEventListener("keydown", function(e) {
    if (e.key !== "Escape") {
      return;
    }
    const p = panelEls();
    if (p.panel && p.panel.classList.contains("is-open")) {
      closePanel();
      return;
    }
    const wf = document.getElementById("cp-sv-wf-panel");
    if (wf && wf.classList.contains("is-open")) {
      closeWfModal();
    }
  });
  document.addEventListener("click", function(e) {
    const btn = e.target.closest(".cp-inline-notes-save");
    if (!btn) {
      return;
    }
    const p = panelEls();
    if (!p.panel || !p.panel.contains(btn)) {
      return;
    }
    const nroot = btn.closest("[data-cp-notes-root]");
    if (!nroot) {
      return;
    }
    const ta = nroot.querySelector(".cp-inline-notes-field");
    if (!ta) {
      return;
    }
    const f = new FormData();
    f.append("action", "mankai_portal_save_internal_notes");
    f.append("nonce", nroot.getAttribute("data-cp-notes-nonce"));
    f.append(
      "entity_type",
      nroot.getAttribute("data-cp-notes-entity-type")
    );
    f.append(
      "entity_id",
      nroot.getAttribute("data-cp-notes-entity-id")
    );
    f.append("notes", ta.value);
    btn.disabled = true;
    fetch(boot.ajaxUrl, {
      method: "POST",
      body: f,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json();
    }).then(function(d) {
      btn.disabled = false;
      if (d.success) {
        toast("success", i18n.saved || "Saved", "");
        closePanel();
        if (state.id && state.mode !== "edit") {
          selectRecord(state.id, {
            history: "none",
            focus: false
          });
        }
      } else {
        toast(
          "error",
          i18n.error || "Error",
          d.data && d.data.message || ""
        );
      }
    }).catch(function() {
      btn.disabled = false;
      toast("error", i18n.error || "Error", i18n.networkError);
    });
  });
  function copyText(t, done) {
    if (!t) {
      return;
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(t).then(done).catch(function() {
        legacyCopy(t, done);
      });
    } else {
      legacyCopy(t, done);
    }
  }
  function legacyCopy(t, done) {
    try {
      const x = document.createElement("textarea");
      x.value = t;
      document.body.appendChild(x);
      x.select();
      document.execCommand("copy");
      document.body.removeChild(x);
      done();
    } catch (e) {
    }
  }
  document.addEventListener("click", function(e) {
    const em = e.target.closest(".cp-sv-at-glance-client__email-copy");
    if (em) {
      e.preventDefault();
      copyText(em.getAttribute("data-cp-copy") || "", function() {
        toast("success", i18n.copied || "Copied", "");
      });
      return;
    }
    const ph = e.target.closest("a.cp-sv-at-glance-client__phone-link");
    if (ph && (e.ctrlKey || e.metaKey)) {
      e.preventDefault();
      copyText(ph.getAttribute("data-cp-copy") || "", function() {
        toast("success", i18n.copied || "Copied", "");
      });
    }
  });
  document.addEventListener("click", function(e) {
    const cbtn = e.target.closest(".cp-sess-q-copy");
    if (!cbtn) {
      return;
    }
    e.preventDefault();
    const u = cbtn.getAttribute("data-cp-copy-url") || "";
    if (!u) {
      return;
    }
    const orig = cbtn.textContent;
    copyText(u, function() {
      cbtn.textContent = i18n.copied || "Copied";
      setTimeout(function() {
        cbtn.textContent = orig;
      }, 1600);
    });
  });
  document.addEventListener("click", function(e) {
    const btn = e.target.closest('[id^="cp-pop-deliver-"]');
    if (!btn || btn.disabled) {
      return;
    }
    e.preventDefault();
    const sid = btn.getAttribute("data-sid");
    const gid = btn.getAttribute("data-gid");
    var nonce = btn.getAttribute("data-nonce");
    if (!sid || !gid) {
      return;
    }
    const dlg = window.mankaiPortalDialog;
    const ask = dlg && dlg.confirm ? dlg.confirm({
      title: i18n.deliverTitle,
      message: i18n.deliverMsg,
      confirmLabel: i18n.deliverBtn,
      cancelLabel: i18n.cancel
    }) : Promise.resolve(window.confirm(i18n.deliverMsg));
    ask.then(function(ok) {
      if (!ok) {
        return;
      }
      btn.disabled = true;
      const orig = btn.innerHTML;
      btn.textContent = i18n.delivering || "Delivering\u2026";
      const f = new FormData();
      f.append("action", "mankai_portal_session_deliver_gallery");
      f.append("session_id", sid);
      f.append("gallery_id", gid);
      f.append("nonce", nonce);
      fetch(boot.ajaxUrl, {
        method: "POST",
        body: f,
        credentials: "same-origin"
      }).then(function(r) {
        return r.json();
      }).then(function(resp) {
        if (!resp.success) {
          btn.disabled = false;
          btn.innerHTML = orig;
          toast(
            "error",
            i18n.error || "Error",
            resp.data && resp.data.message || i18n.deliverFail
          );
          return;
        }
        toast("success", i18n.delivered || "Delivered", "");
        if (state.id && state.mode !== "edit") {
          selectRecord(state.id, {
            history: "none",
            focus: false
          });
        }
        refreshList(false);
        postJSON(
          fd({ action: "mankai_workspace_counts" })
        ).then(function(d) {
          if (d && d.success && d.data && d.data.counts) {
            applyCounts(d.data.counts);
          }
        });
      }).catch(function() {
        btn.disabled = false;
        btn.innerHTML = orig;
        toast("error", i18n.error || "Error", i18n.networkError);
      });
    });
  });
  let wfPid = "";
  var wfDone = false;
  function resetWfPicker() {
    const wfPanel = document.getElementById("cp-sv-wf-panel");
    const wfSelect = document.getElementById("cp-sv-wf-select");
    if (wfSelect) {
      wfSelect.value = "";
    }
    if (!wfPanel) {
      return;
    }
    wfPanel.querySelectorAll(
      ".cp-sv-q-attach-opt__input, .cp-wf-panel__radio"
    ).forEach(function(radio) {
      radio.checked = false;
    });
    const search = wfPanel.querySelector(".cp-sv-q-attach-search");
    if (search) {
      search.value = "";
      search.dispatchEvent(new Event("input"));
    }
  }
  function selectedWfId() {
    const wfSelect = document.getElementById("cp-sv-wf-select");
    const wfId = wfSelect ? wfSelect.value : "";
    if (wfId) {
      return wfId;
    }
    const wfPanel = document.getElementById("cp-sv-wf-panel");
    const checked = wfPanel ? wfPanel.querySelector(
      ".cp-sv-q-attach-opt__input:checked, .cp-wf-panel__radio:checked"
    ) : null;
    return checked ? checked.value || "" : "";
  }
  function closeWfModal() {
    const wfPanel = document.getElementById("cp-sv-wf-panel");
    const wfBackdrop = document.getElementById("cp-sv-wf-backdrop");
    const wfResult = document.getElementById("cp-sv-wf-result");
    if (wfPanel) {
      wfPanel.classList.remove("is-open");
      wfPanel.setAttribute("aria-hidden", "true");
    }
    if (wfBackdrop) {
      wfBackdrop.classList.remove("is-visible");
      wfBackdrop.setAttribute("aria-hidden", "true");
    }
    if (wfResult) {
      wfResult.className = "cp-wf-panel__result cp-wf-panel__result--hidden";
      wfResult.innerHTML = "";
    }
    resetWfPicker();
    wfDone = false;
  }
  window.mankaiSvCloseWf = closeWfModal;
  document.addEventListener("click", function(e) {
    const trigger = e.target.closest("[data-cp-wf-trigger]");
    if (!trigger) {
      return;
    }
    e.preventDefault();
    wfPid = trigger.getAttribute("data-wf-pid") || String(state.id || "");
    const wfPanel = document.getElementById("cp-sv-wf-panel");
    const wfBackdrop = document.getElementById("cp-sv-wf-backdrop");
    const wfResult = document.getElementById("cp-sv-wf-result");
    const wfApply = document.getElementById("cp-sv-wf-modal-apply");
    resetWfPicker();
    if (wfResult) {
      wfResult.className = "cp-wf-panel__result cp-wf-panel__result--hidden";
      wfResult.innerHTML = "";
    }
    if (wfApply) {
      wfApply.disabled = false;
      wfApply.textContent = i18n.wfApply || "Apply workflow";
    }
    wfDone = false;
    if (wfBackdrop) {
      wfBackdrop.classList.add("is-visible");
      wfBackdrop.setAttribute("aria-hidden", "false");
    }
    if (wfPanel) {
      wfPanel.classList.add("is-open");
      wfPanel.setAttribute("aria-hidden", "false");
    }
  });
  document.addEventListener("click", function(e) {
    if (e.target.closest("#cp-sv-wf-modal-close")) {
      closeWfModal();
      return;
    }
    const wfApply = e.target.closest("#cp-sv-wf-modal-apply");
    if (!wfApply) {
      return;
    }
    e.preventDefault();
    if (wfDone) {
      closeWfModal();
      return;
    }
    const wfResult = document.getElementById("cp-sv-wf-result");
    const wfId = selectedWfId();
    if (!wfId || !wfPid) {
      if (wfResult) {
        wfResult.className = "cp-wf-panel__result cp-wf-panel__result--err";
        wfResult.textContent = i18n.wfPick || "Please select a workflow.";
      }
      return;
    }
    wfApply.disabled = true;
    wfApply.textContent = i18n.wfRunning || "Running\u2026";
    if (wfResult) {
      wfResult.className = "cp-wf-panel__result cp-wf-panel__result--hidden";
    }
    const f = new FormData();
    f.append("action", "mankai_portal_apply_workflow");
    f.append("nonce", boot.wfNonce);
    f.append("session_id", String(wfPid));
    f.append("workflow_id", String(wfId));
    fetch(boot.ajaxUrl, {
      method: "POST",
      body: f,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json();
    }).then(function(data) {
      if (data && data.success) {
        toast(
          "success",
          i18n.wfDone || "Done",
          i18n.wfApplied || "Workflow applied."
        );
        const res = data.data && data.data.results ? data.data.results : [];
        if (wfResult) {
          wfResult.className = "cp-wf-panel__result cp-wf-panel__result--ok";
          wfResult.textContent = i18n.wfApplied || "Workflow applied.";
          res.forEach(function(r) {
            wfResult.append(
              document.createElement("br"),
              (r.success ? "\u2713" : "\u2717") + " " + (r.label || "")
            );
          });
        }
        wfApply.textContent = i18n.wfDone || "Done";
        wfApply.disabled = false;
        wfDone = true;
        if (state.id && state.mode !== "edit") {
          selectRecord(state.id, {
            history: "none",
            focus: false
          });
        }
      } else {
        const msg = data && data.data && typeof data.data === "string" ? data.data : i18n.wfFailed || "Workflow failed.";
        toast("error", i18n.error || "Error", msg);
        if (wfResult) {
          wfResult.className = "cp-wf-panel__result cp-wf-panel__result--err";
          wfResult.textContent = msg;
        }
        wfApply.disabled = false;
        wfApply.textContent = i18n.wfApply || "Apply workflow";
      }
    }).catch(function() {
      toast("error", i18n.error || "Error", i18n.networkError);
      if (wfResult) {
        wfResult.className = "cp-wf-panel__result cp-wf-panel__result--err";
        wfResult.textContent = i18n.networkError || "Network error.";
      }
      wfApply.disabled = false;
      wfApply.textContent = i18n.wfApply || "Apply workflow";
    });
  });
  document.addEventListener("cp:client-created", function(e) {
    if (boot.entity !== "client") {
      return;
    }
    const uid = e.detail && parseInt(e.detail.user_id || "0", 10);
    if (uid) {
      state.id = uid;
      state.mode = "view";
      replaceUrl();
      refreshList(true);
      selectRecord(uid, { history: "none" });
    } else {
      refreshList(true);
      postJSON(fd({ action: "mankai_workspace_counts" })).then(
        function(d) {
          if (d && d.success && d.data && d.data.counts) {
            applyCounts(d.data.counts);
          }
        }
      );
    }
  });
  document.addEventListener("click", function(e) {
    if (boot.entity !== "client") {
      return;
    }
    const btn = e.target.closest(".cp-ws-new-btn");
    if (!btn || e.ctrlKey || e.metaKey || e.shiftKey) {
      return;
    }
    if (!document.getElementById("cp-add-client-overlay")) {
      return;
    }
    e.preventDefault();
    const proxy = document.createElement("button");
    proxy.setAttribute("data-cp-open-add-client", "1");
    proxy.hidden = true;
    document.body.appendChild(proxy);
    proxy.click();
    proxy.remove();
  });
  document.addEventListener("click", function(e) {
    if (boot.entity !== "session") {
      return;
    }
    const btn = e.target.closest(".cp-ws-new-btn");
    if (!btn || e.ctrlKey || e.metaKey || e.shiftKey) {
      return;
    }
    if (!document.getElementById("cp-cal-quick-modal")) {
      return;
    }
    e.preventDefault();
    const proxy = document.createElement("button");
    proxy.setAttribute("data-cp-open-quick-session", "1");
    proxy.hidden = true;
    document.body.appendChild(proxy);
    proxy.click();
    proxy.remove();
  });
  let wsPwResetBusy = false;
  document.addEventListener("click", function(e) {
    const btn = e.target.closest(".cp-up-pw-reset-btn");
    if (!btn) {
      return;
    }
    e.preventDefault();
    if (wsPwResetBusy) {
      return;
    }
    const uid = btn.getAttribute("data-cp-user-id");
    const nonce = btn.getAttribute("data-cp-nonce");
    if (!uid || !nonce) {
      return;
    }
    const ask = window.mankaiPortalDialog && window.mankaiPortalDialog.confirm ? window.mankaiPortalDialog.confirm({
      title: i18n.pwResetTitle || "Password reset",
      message: i18n.pwResetMsg || "Send a password reset email to this person?",
      confirmLabel: i18n.pwResetSend || "Send email",
      cancelLabel: i18n.cancel || "Cancel"
    }) : Promise.resolve(
      window.confirm(
        i18n.pwResetMsg || "Send a password reset email to this person?"
      )
    );
    ask.then(function(ok) {
      if (!ok) {
        return;
      }
      wsPwResetBusy = true;
      btn.setAttribute("disabled", "disabled");
      const f = new FormData();
      f.append("action", "mankai_portal_send_password_reset");
      f.append("nonce", nonce);
      f.append("user_id", uid);
      fetch(boot.ajaxUrl, {
        method: "POST",
        body: f,
        credentials: "same-origin"
      }).then(function(r) {
        return r.json();
      }).then(function(d) {
        wsPwResetBusy = false;
        btn.removeAttribute("disabled");
        const ok2 = d && d.success;
        const msg = d && d.data && d.data.message || (ok2 ? i18n.pwResetSent || "Password reset email sent." : i18n.pwResetFail || "Could not send reset email.");
        toast(
          ok2 ? "success" : "error",
          ok2 ? i18n.wfDone || "Done" : i18n.error || "Error",
          msg
        );
      }).catch(function() {
        wsPwResetBusy = false;
        btn.removeAttribute("disabled");
        toast(
          "error",
          i18n.error || "Error",
          i18n.networkError || "Network error."
        );
      });
    });
  });
  function wsOpenImagePicker(opts) {
    opts = opts || {};
    if (window.mankaiMediaPicker && typeof window.mankaiMediaPicker.available === "function" && window.mankaiMediaPicker.available()) {
      return window.mankaiMediaPicker.open(opts);
    }
    if (typeof wp === "undefined" || !wp.media) {
      return false;
    }
    const frame = wp.media({
      title: opts.title || "Select",
      multiple: !!opts.multiple,
      library: { type: opts.type || "image" },
      button: { text: opts.buttonText || "Select" }
    });
    frame.on("select", function() {
      const items = [];
      frame.state().get("selection").each(function(att) {
        const j = att.toJSON();
        items.push({
          id: j.id,
          url: j.url,
          thumb: j.sizes && j.sizes.thumbnail ? j.sizes.thumbnail.url : j.url,
          filename: j.filename,
          title: j.title
        });
      });
      if (opts.onSelect) {
        opts.onSelect(items);
      }
    });
    frame.open();
    return true;
  }
  let wsAvatarBusy = false;
  document.addEventListener("click", function(e) {
    const pickBtn = e.target.closest(".cp-ue-avatar-block__pick");
    if (!pickBtn || !mainBody || !mainBody.contains(pickBtn)) {
      return;
    }
    e.preventDefault();
    if (wsAvatarBusy) {
      return;
    }
    const uid = pickBtn.getAttribute("data-cp-user-id");
    const nonce = pickBtn.getAttribute("data-cp-nonce");
    if (!uid || !nonce) {
      return;
    }
    if (!wsOpenImagePicker({
      title: i18n.avatarPick || "Select profile photo",
      multiple: false,
      type: "image",
      buttonText: i18n.avatarUse || "Use photo",
      onSelect(items) {
        if (!items || !items.length || !items[0].id) {
          return;
        }
        const item = items[0];
        wsAvatarBusy = true;
        pickBtn.setAttribute("disabled", "disabled");
        const f = new FormData();
        f.append("action", "mankai_portal_set_user_avatar");
        f.append("nonce", nonce);
        f.append("user_id", uid);
        f.append("attachment_id", String(item.id));
        fetch(boot.ajaxUrl, {
          method: "POST",
          body: f,
          credentials: "same-origin"
        }).then(function(r) {
          return r.json();
        }).then(function(d) {
          wsAvatarBusy = false;
          pickBtn.removeAttribute("disabled");
          const ok = d && d.success;
          if (ok && d.data && d.data.url) {
            const preview = document.getElementById(
              "cp-ue-avatar-preview"
            );
            if (preview) {
              let img = preview.querySelector(
                "img.cp-ue-avatar-block__img"
              );
              if (!img) {
                img = document.createElement("img");
                img.className = "cp-ue-avatar-block__img";
                img.width = 80;
                img.height = 80;
                img.alt = "";
                preview.innerHTML = "";
                preview.appendChild(img);
              }
              img.src = d.data.url;
            }
            const removeWrap = document.getElementById(
              "cp-ue-avatar-remove-wrap"
            );
            if (removeWrap) {
              removeWrap.removeAttribute("hidden");
            }
          }
          const msg = d && d.data && d.data.message || (ok ? i18n.avatarSaved || "Profile photo updated." : i18n.avatarFail || "Could not save profile photo.");
          toast(
            ok ? "success" : "error",
            ok ? i18n.wfDone || "Done" : i18n.error || "Error",
            msg
          );
        }).catch(function() {
          wsAvatarBusy = false;
          pickBtn.removeAttribute("disabled");
          toast(
            "error",
            i18n.error || "Error",
            i18n.networkError || "Network error."
          );
        });
      }
    })) {
      toast(
        "error",
        i18n.error || "Error",
        i18n.mediaUnavailable || "Media picker is not available. Please refresh and try again."
      );
    }
  });
  document.addEventListener("cp:ws-refresh", function(e) {
    const det = e && e.detail || {};
    const id = parseInt(det.id || "0", 10) || 0;
    if (id && state.id === id) {
      if (det.removed) {
        state.id = 0;
        state.mode = "";
        replaceUrl();
        postEmptyPane("");
        syncStacked();
      } else {
        selectRecord(id, { history: "none", focus: false });
      }
    }
    refreshList(false);
  });
  document.addEventListener("cp:payment-created", function() {
    if (boot.entity !== "invoice") {
      return;
    }
    refreshList(false);
    if (state.id && state.mode !== "edit") {
      selectRecord(state.id, { history: "none", focus: false });
    }
  });
  let wsInvRemindBusy = false;
  document.addEventListener("click", function(e) {
    if (boot.entity !== "invoice") {
      return;
    }
    const btn = e.target.closest("[data-cp-ws-invoice-remind]");
    if (!btn) {
      return;
    }
    e.preventDefault();
    if (wsInvRemindBusy) {
      return;
    }
    const pid = parseInt(
      btn.getAttribute("data-cp-ws-invoice-remind") || "0",
      10
    );
    const nonce = btn.getAttribute("data-cp-nonce") || "";
    const dlg = window.mankaiPortalDialog;
    if (!pid || !nonce || !dlg || !dlg.confirm) {
      return;
    }
    dlg.confirm({
      title: i18n.invRemindTitle || "Send payment reminder",
      message: i18n.invRemindMsg || "Email the client a reminder about this overdue balance?",
      confirmLabel: i18n.invRemind || "Send reminder",
      cancelLabel: i18n.cancel || "Cancel"
    }).then(function(ok) {
      if (!ok) {
        return;
      }
      wsInvRemindBusy = true;
      btn.setAttribute("disabled", "disabled");
      const f = new FormData();
      f.append("action", "mankai_portal_send_invoice_reminder");
      f.append("nonce", nonce);
      f.append("entity_id", String(pid));
      fetch(boot.ajaxUrl, {
        method: "POST",
        body: f,
        credentials: "same-origin"
      }).then(function(r) {
        return r.json();
      }).then(function(d) {
        wsInvRemindBusy = false;
        btn.removeAttribute("disabled");
        if (d && d.success) {
          toast(
            "success",
            i18n.wfDone || "Done",
            d.data && d.data.message || i18n.invReminded || "Payment reminder sent."
          );
          refreshList(false);
          if (state.id === pid && state.mode !== "edit") {
            selectRecord(pid, {
              history: "none",
              focus: false
            });
          }
        } else {
          const msg = d && d.data && (typeof d.data === "string" ? d.data : d.data.message) || i18n.error || "Error";
          toast("error", i18n.error || "Error", msg);
        }
      }).catch(function() {
        wsInvRemindBusy = false;
        btn.removeAttribute("disabled");
        toast(
          "error",
          i18n.error || "Error",
          i18n.networkError || "Network error."
        );
      });
    });
  });
  let wsInvCancelBusy = false;
  document.addEventListener("click", function(e) {
    if (boot.entity !== "invoice") {
      return;
    }
    const btn = e.target.closest("[data-cp-ws-invoice-cancel]");
    if (!btn) {
      return;
    }
    e.preventDefault();
    if (wsInvCancelBusy) {
      return;
    }
    const pid = parseInt(
      btn.getAttribute("data-cp-ws-invoice-cancel") || "0",
      10
    );
    const mode = btn.getAttribute("data-cp-mode") === "reopen" ? "reopen" : "cancel";
    const nonce = btn.getAttribute("data-cp-nonce") || "";
    const dlg = window.mankaiPortalDialog;
    if (!pid || !nonce || !dlg || !dlg.confirm) {
      return;
    }
    dlg.confirm({
      title: mode === "reopen" ? i18n.invReopenTitle || "Reopen invoice" : i18n.invCancelTitle || "Cancel invoice",
      message: mode === "reopen" ? i18n.invReopenMsg || "Make this invoice collectable again? Its status is recalculated from payments." : i18n.invCancelMsg || "Stop collecting on this invoice? The record and its payment history are kept.",
      confirmLabel: mode === "reopen" ? i18n.invReopen || "Reopen" : i18n.invCancel || "Cancel invoice",
      cancelLabel: i18n.stay || i18n.cancel || "Keep",
      danger: mode !== "reopen"
    }).then(function(ok) {
      if (!ok) {
        return;
      }
      wsInvCancelBusy = true;
      const f = new FormData();
      f.append("action", "mankai_ws_invoice_cancel");
      f.append("nonce", nonce);
      f.append("invoice_id", String(pid));
      f.append("mode", mode);
      fetch(boot.ajaxUrl, {
        method: "POST",
        body: f,
        credentials: "same-origin"
      }).then(function(r) {
        return r.json();
      }).then(function(d) {
        wsInvCancelBusy = false;
        if (d && d.success) {
          toast(
            "success",
            i18n.wfDone || "Done",
            mode === "reopen" ? i18n.invReopened || "Invoice reopened." : i18n.invCancelled || "Invoice cancelled."
          );
          refreshList(false);
          if (state.id === pid && state.mode !== "edit") {
            selectRecord(pid, {
              history: "none",
              focus: false
            });
          }
        } else {
          const msg = d && d.data && (typeof d.data === "string" ? d.data : d.data.message) || i18n.error || "Error";
          toast("error", i18n.error || "Error", msg);
        }
      }).catch(function() {
        wsInvCancelBusy = false;
        toast(
          "error",
          i18n.error || "Error",
          i18n.networkError || "Network error."
        );
      });
    });
  });
  let wsInvDeleteBusy = false;
  document.addEventListener("click", function(e) {
    if (boot.entity !== "invoice") {
      return;
    }
    const btn = e.target.closest("[data-cp-ws-invoice-delete]");
    if (!btn) {
      return;
    }
    e.preventDefault();
    if (wsInvDeleteBusy) {
      return;
    }
    const pid = parseInt(
      btn.getAttribute("data-cp-ws-invoice-delete") || "0",
      10
    );
    const nonce = btn.getAttribute("data-cp-nonce") || "";
    const dlg = window.mankaiPortalDialog;
    if (!pid || !nonce || !dlg || !dlg.confirm) {
      return;
    }
    dlg.confirm({
      title: i18n.invDeleteTitle || "Delete invoice",
      message: i18n.invDeleteMsg || "Permanently delete this invoice? This cannot be undone.",
      confirmLabel: i18n.invDelete || "Delete",
      cancelLabel: i18n.cancel || "Cancel",
      danger: true
    }).then(function(ok) {
      if (!ok) {
        return;
      }
      wsInvDeleteBusy = true;
      const f = new FormData();
      f.append("action", "mankai_ws_invoice_delete");
      f.append("nonce", nonce);
      f.append("invoice_id", String(pid));
      fetch(boot.ajaxUrl, {
        method: "POST",
        body: f,
        credentials: "same-origin"
      }).then(function(r) {
        return r.json();
      }).then(function(d) {
        wsInvDeleteBusy = false;
        if (d && d.success) {
          toast(
            "destructive",
            i18n.wfDone || "Done",
            i18n.invDeleted || "Invoice deleted."
          );
          if (state.id === pid) {
            state.id = 0;
            state.mode = "";
            replaceUrl();
            postEmptyPane("");
            syncStacked();
          }
          refreshList(false);
        } else {
          const msg = d && d.data && (typeof d.data === "string" ? d.data : d.data.message) || i18n.error || "Error";
          toast("error", i18n.error || "Error", msg);
        }
      }).catch(function() {
        wsInvDeleteBusy = false;
        toast(
          "error",
          i18n.error || "Error",
          i18n.networkError || "Network error."
        );
      });
    });
  });
  let wsPorderBusy = false;
  document.addEventListener("click", function(e) {
    if (boot.entity !== "print_order") {
      return;
    }
    const btn = e.target.closest("[data-cp-ws-porder-stage]");
    if (!btn) {
      return;
    }
    e.preventDefault();
    if (wsPorderBusy) {
      return;
    }
    const pid = parseInt(btn.getAttribute("data-cp-porder") || "0", 10);
    const next = btn.getAttribute("data-cp-ws-porder-stage") || "";
    const nonce = btn.getAttribute("data-cp-nonce") || "";
    if (!pid || !next || !nonce) {
      return;
    }
    if (btn.getAttribute("aria-selected") === "true") {
      const already = btn.closest("details");
      if (already) {
        already.open = false;
      }
      return;
    }
    function run() {
      wsPorderBusy = true;
      const f = new FormData();
      f.append("action", "mankai_portal_update_print_order_status");
      f.append("nonce", nonce);
      f.append("payment_id", String(pid));
      f.append("status", next);
      fetch(boot.ajaxUrl, {
        method: "POST",
        body: f,
        credentials: "same-origin"
      }).then(function(r) {
        return r.json();
      }).then(function(d) {
        wsPorderBusy = false;
        if (d && d.success) {
          toast(
            next === "cancelled" ? "destructive" : "success",
            i18n.wfDone || "Done",
            d.data && d.data.label ? (i18n.porderStaged || "Order moved to %s.").replace("%s", d.data.label) : i18n.saved || "Saved."
          );
          refreshList(false);
          if (state.id === pid && state.mode !== "edit") {
            selectRecord(pid, {
              history: "none",
              focus: false
            });
          }
        } else {
          const msg = d && d.data && (typeof d.data === "string" ? d.data : d.data.message) || i18n.error || "Error";
          toast("error", i18n.error || "Error", msg);
        }
      }).catch(function() {
        wsPorderBusy = false;
        toast(
          "error",
          i18n.error || "Error",
          i18n.networkError || "Network error."
        );
      });
    }
    if (next === "cancelled") {
      const dlg = window.mankaiPortalDialog;
      if (!dlg || !dlg.confirm) {
        return;
      }
      dlg.confirm({
        title: i18n.porderCancelTitle || "Cancel order",
        message: i18n.porderCancelMsg || "Cancel this print order? The payment record is kept; refunds are handled in your payment gateway.",
        confirmLabel: i18n.porderCancel || "Cancel order",
        cancelLabel: i18n.stay || i18n.cancel || "Keep",
        danger: true
      }).then(function(ok) {
        if (ok) {
          run();
        }
      });
    } else {
      run();
    }
  });
  let wsPorderFlagBusy = false;
  document.addEventListener("click", function(e) {
    if (boot.entity !== "print_order") {
      return;
    }
    const btn = e.target.closest("[data-cp-ws-porder-flag]");
    if (!btn) {
      return;
    }
    e.preventDefault();
    if (wsPorderFlagBusy) {
      return;
    }
    const pid = parseInt(btn.getAttribute("data-cp-porder") || "0", 10);
    const flag = btn.getAttribute("data-cp-ws-porder-flag") || "";
    const value = btn.getAttribute("data-cp-flag-value") === "1";
    const nonce = btn.getAttribute("data-cp-nonce") || "";
    if (!pid || !flag || !nonce) {
      return;
    }
    function run(note) {
      wsPorderFlagBusy = true;
      const f = new FormData();
      f.append("action", "mankai_ws_porder_flag");
      f.append("nonce", nonce);
      f.append("order_id", String(pid));
      f.append("flag", flag);
      f.append("value", value ? "1" : "");
      if (note) {
        f.append("note", note);
      }
      fetch(boot.ajaxUrl, {
        method: "POST",
        body: f,
        credentials: "same-origin"
      }).then(function(r) {
        return r.json();
      }).then(function(d) {
        wsPorderFlagBusy = false;
        if (d && d.success) {
          toast(
            "success",
            i18n.wfDone || "Done",
            i18n.saved || "Saved."
          );
          refreshList(false);
          if (state.id === pid && state.mode !== "edit") {
            selectRecord(pid, {
              history: "none",
              focus: false
            });
          }
        } else {
          const msg = d && d.data && (typeof d.data === "string" ? d.data : d.data.message) || i18n.error || "Error";
          toast("error", i18n.error || "Error", msg);
        }
      }).catch(function() {
        wsPorderFlagBusy = false;
        toast(
          "error",
          i18n.error || "Error",
          i18n.networkError || "Network error."
        );
      });
    }
    const dlg = window.mankaiPortalDialog;
    if (flag === "problem" && value && dlg && dlg.prompt) {
      dlg.prompt({
        title: i18n.porderProblemTitle || "Flag a problem",
        message: i18n.porderProblemMsg || "What went wrong with this order?",
        placeholder: i18n.porderProblemPh || "Reprint needed, damaged in transit\u2026",
        confirmLabel: i18n.porderProblemSave || "Flag order",
        cancelLabel: i18n.cancel || "Cancel"
      }).then(function(note) {
        if (note === null || note === void 0 || note === false) {
          return;
        }
        run(String(note));
      });
    } else {
      run("");
    }
  });
  var revealClientsRailBucket = function() {
  };
  (function bindClientsRailSlider() {
    const strip = root.querySelector(".cp-ws-rail__buckets");
    var wrap = root.querySelector(".cp-ws-rail__buckets-wrap");
    if (!strip) {
      return;
    }
    let dragging = false;
    let moved = false;
    let startX = 0;
    let startScroll = 0;
    function syncOverflow() {
      if (!wrap) {
        return;
      }
      const max = strip.scrollWidth - strip.clientWidth;
      const sl = strip.scrollLeft;
      const noOverflow = max <= 1;
      wrap.classList.toggle("is-at-start", noOverflow || sl <= 1);
      wrap.classList.toggle("is-at-end", noOverflow || sl >= max - 1);
    }
    function prefersReduce() {
      return window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    }
    revealClientsRailBucket = function() {
      var active = strip.querySelector(".cp-ws-rail__bucket.is-active");
      if (active) {
        const stripBox = strip.getBoundingClientRect();
        const pillBox = active.getBoundingClientRect();
        const next = strip.scrollLeft + (pillBox.left + pillBox.width / 2) - (stripBox.left + stripBox.width / 2);
        if (prefersReduce() || typeof strip.scrollTo !== "function") {
          strip.scrollLeft = next;
        } else {
          strip.scrollTo({ left: next, behavior: "smooth" });
        }
      }
      window.requestAnimationFrame(syncOverflow);
    };
    strip.addEventListener("pointerdown", function(ev) {
      if (ev.pointerType === "touch" || ev.button !== 0) {
        return;
      }
      dragging = true;
      moved = false;
      startX = ev.clientX;
      startScroll = strip.scrollLeft;
    });
    strip.addEventListener("pointermove", function(ev) {
      if (!dragging) {
        return;
      }
      const dx = ev.clientX - startX;
      if (!moved && Math.abs(dx) > 5) {
        moved = true;
        strip.classList.add("is-dragging");
        try {
          strip.setPointerCapture(ev.pointerId);
        } catch (err) {
        }
      }
      if (moved) {
        strip.scrollLeft = startScroll - dx;
      }
    });
    function endDrag() {
      if (!dragging) {
        return;
      }
      dragging = false;
      strip.classList.remove("is-dragging");
      syncOverflow();
      if (moved) {
        root.setAttribute("data-cp-ws-slider-dragged", "1");
        window.setTimeout(function() {
          root.removeAttribute("data-cp-ws-slider-dragged");
        }, 0);
      }
    }
    strip.addEventListener("pointerup", endDrag);
    strip.addEventListener("pointercancel", endDrag);
    strip.addEventListener("lostpointercapture", endDrag);
    strip.addEventListener("scroll", syncOverflow, { passive: true });
    strip.addEventListener(
      "wheel",
      function(ev) {
        if (strip.scrollWidth <= strip.clientWidth + 1) {
          return;
        }
        if (Math.abs(ev.deltaY) <= Math.abs(ev.deltaX)) {
          return;
        }
        strip.scrollLeft += ev.deltaY;
        ev.preventDefault();
      },
      { passive: false }
    );
    window.addEventListener("resize", syncOverflow);
  })();
  syncStacked();
  syncFilterControls();
  markActiveRow();
  syncUnifiedChrome(state.id ? {} : { title: "" });
  try {
    const bootUrl = new URL(window.location.href);
    const hasIdInUrl = bootUrl.searchParams.has(boot.idParam) || bootUrl.searchParams.has(boot.editParam) || boot.altIdParam && bootUrl.searchParams.has(boot.altIdParam);
    if (state.id && !hasIdInUrl) {
      replaceUrl();
    } else {
      window.history.replaceState(
        historyState(),
        "",
        window.location.href
      );
    }
  } catch (e) {
    window.history.replaceState(historyState(), "", window.location.href);
  }
  try {
    const sp = new URLSearchParams(window.location.search);
    const op = sp.get("cp_open_panel");
    if (op && panelTitles[op]) {
      const ctxHost = document.querySelector(".cp-sv-wrap.cp-sv-view") || document.querySelector("[data-cp-ws-entity-ctx]");
      if (ctxHost) {
        const fk = document.createElement("button");
        fk.setAttribute("data-cp-panel", op);
        ctxHost.appendChild(fk);
        openPanel(op, fk);
        ctxHost.removeChild(fk);
      }
      const u = new URL(window.location.href);
      u.searchParams.delete("cp_open_panel");
      window.history.replaceState(historyState(), "", u.toString());
    }
  } catch (e) {
  }
  const activeRow = rowsEl ? rowsEl.querySelector(".cp-ws-row.is-active") : null;
  if (activeRow) {
    activeRow.scrollIntoView({ block: "center" });
  }
})();
