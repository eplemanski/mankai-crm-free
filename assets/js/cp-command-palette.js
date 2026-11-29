(function() {
  const cfg = window.mankaiCommandPalette || {};
  const items = Array.isArray(cfg.items) ? cfg.items : [];
  const inputPlaceholder = typeof cfg.placeholder === "string" && cfg.placeholder ? cfg.placeholder : "Search anything\u2026";
  const strNoMatches = typeof cfg.noMatches === "string" && cfg.noMatches ? cfg.noMatches : "No matches";
  const L = cfg.words && typeof cfg.words === "object" ? cfg.words : {};
  function escHtml(s) {
    const d = document.createElement("div");
    d.textContent = String(s);
    return d.innerHTML.replace(/"/g, "&quot;");
  }
  const ajaxUrl = typeof cfg.ajaxUrl === "string" ? cfg.ajaxUrl : "";
  const searchNonce = typeof cfg.searchNonce === "string" ? cfg.searchNonce : "";
  const groupLabels = cfg.groupLabels && typeof cfg.groupLabels === "object" ? cfg.groupLabels : {};
  const goTo = cfg.goTo && typeof cfg.goTo === "object" ? cfg.goTo : {};
  const GO_TO_WINDOW_MS = 1500;
  let goPending = 0;
  let ajaxTimer = null;
  let ajaxResults = null;
  let lastAjaxQuery = "";
  function typingTarget(el) {
    if (!el || !el.nodeName) {
      return false;
    }
    const n = el.nodeName;
    if (n === "INPUT" || n === "TEXTAREA" || n === "SELECT") {
      return true;
    }
    if (el.isContentEditable) {
      return true;
    }
    return false;
  }
  function decodeText(text) {
    text = String(text || "");
    if (text.indexOf("&") < 0) {
      return text;
    }
    return text.replace(/&#(\d+);/g, function(_, n) {
      return String.fromCharCode(+n);
    }).replace(/&#x([0-9a-f]+);/gi, function(_, n) {
      return String.fromCharCode(parseInt(n, 16));
    }).replace(/&amp;/g, "&").replace(/&lt;/g, "<").replace(/&gt;/g, ">").replace(/&quot;/g, '"').replace(/&nbsp;/g, " ");
  }
  function kindKey(kind, group) {
    const k = String(kind || group || "nav").toLowerCase();
    if (k === "clients") {
      return "client";
    }
    if (k === "sessions") {
      return "session";
    }
    if (k === "financials" || k === "invoice" || k === "payment" || k === "expense") {
      return k === "financials" ? "money" : k;
    }
    if (k === "documents" || k === "document" || k === "file") {
      return "document";
    }
    if (k === "actions") {
      return "nav";
    }
    return k === "client" || k === "session" || k === "document" ? k : "nav";
  }
  function routeSlug(url) {
    var path = String(url || "");
    try {
      const parsed = new URL(url, window.location.href);
      let route = "";
      try {
        route = decodeURIComponent(
          parsed.searchParams.get("route") || ""
        );
      } catch (e2) {
        route = String(parsed.searchParams.get("route") || "");
      }
      if (route) {
        return String(route).split("/")[0].toLowerCase();
      }
      path = parsed.pathname;
    } catch (e) {
    }
    path = path.replace(/\/+$/, "");
    const parts = path.split("/");
    const last = (parts[parts.length - 1] || "").toLowerCase();
    if (!last || last === "admin.php") {
      return "";
    }
    return last;
  }
  function itemKind(title, url, kind, group) {
    const k = kindKey(kind, group);
    if (k !== "nav") {
      return k;
    }
    const slug = routeSlug(url);
    const map = {
      "": "home",
      users: "client",
      leads: "lead",
      sessions: "session",
      "session-types": "session",
      calendar: "calendar",
      galleries: "gallery",
      "website-public-galleries": "gallery",
      filebase: "gallery",
      invoices: "invoice",
      quotes: "invoice",
      "payment-records": "payment",
      expenses: "expense",
      coupons: "money",
      "gift-cards": "money",
      communications: "message",
      conversations: "message",
      "quick-emails": "message",
      "email-customizer": "message",
      settings: "settings",
      "comm-settings": "settings",
      account: "settings",
      "system-health": "settings",
      forms: "form",
      workflows: "form",
      tasks: "form",
      "doc-templates": "document",
      "print-orders": "print",
      "print-products": "print",
      website: "website",
      "website-blog": "website",
      "website-testimonials": "website",
      "website-testimonial-incentives": "settings",
      testimonials: "settings",
      "testimonials-incentives": "settings",
      "testimonials-google": "settings"
    };
    if (map[slug]) {
      return map[slug];
    }
    const t = String(title || "").toLowerCase();
    if (t.indexOf("settings:") === 0) {
      return "settings";
    }
    if (t.indexOf("print") === 0) {
      return "print";
    }
    return "nav";
  }
  function kindIcon(kind) {
    const icons = {
      home: '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5L12 3l9 7.5V20a1 1 0 01-1 1h-5v-6H9v6H4a1 1 0 01-1-1z"/></svg>',
      client: '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
      lead: '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg>',
      session: '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>',
      calendar: '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/><path d="M8 14h.01M12 14h.01M16 14h.01M8 18h.01M12 18h.01"/></svg>',
      gallery: '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>',
      invoice: '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><path d="M8 13h8M8 17h5"/></svg>',
      payment: '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>',
      expense: '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 1v22M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg>',
      money: '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 1v22M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg>',
      message: '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg>',
      settings: '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 01-2.83 2.83l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-4 0v-.09A1.65 1.65 0 009 19.4a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83-2.83l.06-.06A1.65 1.65 0 004.68 15a1.65 1.65 0 00-1.51-1H3a2 2 0 010-4h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 012.83-2.83l.06.06A1.65 1.65 0 009 4.68a1.65 1.65 0 001-1.51V3a2 2 0 014 0v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 2.83l-.06.06A1.65 1.65 0 0019.4 9a1.65 1.65 0 001.51 1H21a2 2 0 010 4h-.09a1.65 1.65 0 00-1.51 1z"/></svg>',
      form: '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/></svg>',
      document: '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>',
      print: '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>',
      website: '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 014 10 15.3 15.3 0 01-4 10 15.3 15.3 0 01-4-10 15.3 15.3 0 014-10z"/></svg>',
      nav: '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>'
    };
    return icons[kind] || icons.nav;
  }
  let suggestedCache = null;
  function suggestItems() {
    if (suggestedCache) {
      return suggestedCache;
    }
    const order = Array.isArray(cfg.suggestOrder) && cfg.suggestOrder.length === 10 ? cfg.suggestOrder : [
      "Dashboard",
      "Clients",
      "Calendar",
      "Sessions",
      "Galleries",
      "Invoices",
      "Messages",
      "Inbox",
      "Leads",
      "Settings"
    ];
    const byTitle = {};
    items.forEach(function(it) {
      const t = String(it.title || "");
      if (order.indexOf(t) >= 0 && !byTitle[t]) {
        byTitle[t] = it;
      }
    });
    if (byTitle[order[6]] && byTitle[order[7]]) {
      delete byTitle[order[7]];
    }
    const picked = [];
    order.forEach(function(t) {
      if (byTitle[t]) {
        picked.push(byTitle[t]);
      }
    });
    suggestedCache = picked.length ? picked : items.slice(0, 8);
    return suggestedCache;
  }
  function appendHighlighted(el, text, q) {
    text = decodeText(text);
    q = String(q || "").trim();
    if (!q) {
      el.textContent = text;
      return;
    }
    const lower = text.toLowerCase();
    const needle = q.toLowerCase();
    const i = lower.indexOf(needle);
    if (i < 0) {
      el.textContent = text;
      return;
    }
    el.appendChild(document.createTextNode(text.slice(0, i)));
    const mark = document.createElement("mark");
    mark.className = "cp-cmd-palette__mark";
    mark.textContent = text.slice(i, i + q.length);
    el.appendChild(mark);
    el.appendChild(document.createTextNode(text.slice(i + q.length)));
  }
  function setActiveRow(idx) {
    if (!overlay) {
      return;
    }
    const list = overlay.querySelectorAll(".cp-cmd-palette__item");
    if (!list.length) {
      return;
    }
    idx = Math.min(Math.max(0, idx), list.length - 1);
    activeIndex = idx;
    list.forEach(function(li, i) {
      const on = i === idx;
      li.classList.toggle("is-active", on);
      if (on) {
        li.setAttribute("aria-selected", "true");
      } else {
        li.removeAttribute("aria-selected");
      }
    });
  }
  function buildOverlay() {
    const overlay2 = document.createElement("div");
    overlay2.id = "cp-cmd-palette";
    overlay2.className = "cp-cmd-palette";
    overlay2.setAttribute("hidden", "");
    overlay2.setAttribute("data-cp-esc-layer", "");
    overlay2.innerHTML = '<div class="cp-cmd-palette__dialog" role="dialog" aria-modal="true" aria-label="' + escHtml(L.search || "Search") + '"><div class="cp-cmd-palette__search"><span class="cp-cmd-palette__spinner" aria-hidden="true"></span><svg class="cp-cmd-palette__search-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg><input type="search" class="cp-cmd-palette__input" id="cp-cmd-palette-input" autocomplete="off" spellcheck="false" /><kbd class="cp-cmd-palette__esc" data-cp-cmd-close aria-hidden="true">' + escHtml(L.esc || "Esc") + '</kbd></div><ul class="cp-cmd-palette__list" id="cp-cmd-palette-list" role="listbox"></ul><p class="cp-cmd-palette__hint"><span><kbd>\u2191</kbd><kbd>\u2193</kbd> ' + escHtml(L.hintNavigate || "to navigate") + "</span><span><kbd>\u21B5</kbd> " + escHtml(L.hintOpen || "to open") + "</span><span><kbd>" + escHtml((L.esc || "Esc").toLowerCase()) + "</kbd> " + escHtml(L.hintClose || "to close") + "</span></p></div>";
    document.body.appendChild(overlay2);
    const phInput = document.getElementById("cp-cmd-palette-input");
    if (phInput) {
      phInput.placeholder = inputPlaceholder;
    }
    overlay2.querySelector(".cp-cmd-palette__dialog").addEventListener("click", function(e) {
      e.stopPropagation();
    });
    const escBtn = overlay2.querySelector("[data-cp-cmd-close]");
    if (escBtn) {
      escBtn.addEventListener("click", function(e) {
        e.preventDefault();
        close();
      });
    }
    bindPaletteInput();
    const listEl = overlay2.querySelector("#cp-cmd-palette-list");
    if (listEl) {
      listEl.addEventListener("mousemove", function(e) {
        const li = e.target && e.target.closest ? e.target.closest(".cp-cmd-palette__item") : null;
        if (!li || !listEl.contains(li)) {
          return;
        }
        const rows = listEl.querySelectorAll(".cp-cmd-palette__item");
        const idx = Array.prototype.indexOf.call(rows, li);
        if (idx < 0 || idx === activeIndex) {
          return;
        }
        setActiveRow(idx);
      });
    }
    return overlay2;
  }
  function bindPaletteInput() {
    if (paletteInputBound) {
      return;
    }
    const input = document.getElementById("cp-cmd-palette-input");
    if (!input) {
      return;
    }
    paletteInputBound = true;
    input.addEventListener("input", function() {
      const v = input.value;
      filterStatic(v);
      activeIndex = 0;
      if (ajaxUrl && searchNonce) {
        const t = (v || "").trim();
        if (t !== lastAjaxQuery) {
          ajaxResults = null;
        }
        renderList();
        scheduleAjax(v);
      } else {
        renderList();
      }
    });
  }
  var overlay = null;
  var filteredStatic = [];
  var selectable = [];
  var activeIndex = 0;
  var paletteInputBound = false;
  var renderListClampDepth = 0;
  var idleListReady = false;
  var goIconHtml = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
  function filterStatic(q) {
    q = (q || "").toLowerCase().trim();
    if (!q) {
      filteredStatic = suggestItems();
    } else {
      filteredStatic = items.filter(function(it) {
        const hay = (String(it.title || "") + " " + String(it.keywords || "")).toLowerCase();
        return hay.indexOf(q) !== -1;
      });
    }
  }
  function fetchAjax(q) {
    if (!ajaxUrl || !searchNonce || q.length < 2) {
      ajaxResults = null;
      lastAjaxQuery = "";
      if (overlay) {
        overlay.classList.remove("is-searching");
      }
      renderList();
      return;
    }
    if (q === lastAjaxQuery && ajaxResults !== null) {
      renderList();
      return;
    }
    const body = new URLSearchParams();
    body.set("action", "mankai_portal_global_search");
    body.set("nonce", searchNonce);
    body.set("q", q);
    if (overlay) {
      overlay.classList.add("is-searching");
    }
    fetch(ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded" },
      body: body.toString()
    }).then(function(r) {
      if (!r.ok) {
        throw new Error("cp_palette_http_" + r.status);
      }
      return r.json();
    }).then(function(data) {
      if (!data || !data.success || !data.data || !data.data.groups) {
        ajaxResults = {};
      } else {
        ajaxResults = data.data.groups;
      }
      lastAjaxQuery = q;
      renderList();
    }).catch(function() {
      ajaxResults = { _error: true };
      lastAjaxQuery = "";
      renderList();
    }).then(function() {
      if (overlay) {
        overlay.classList.remove("is-searching");
      }
    });
  }
  function scheduleAjax(q) {
    if (ajaxTimer) {
      clearTimeout(ajaxTimer);
    }
    const t = (q || "").trim();
    if (t.length < 2) {
      ajaxResults = null;
      lastAjaxQuery = "";
      if (overlay) {
        overlay.classList.remove("is-searching");
      }
      return;
    }
    ajaxTimer = setTimeout(function() {
      ajaxTimer = null;
      fetchAjax(t);
    }, 120);
  }
  function open() {
    activeIndex = 0;
    if (!overlay) {
      overlay = buildOverlay();
    }
    ajaxResults = null;
    lastAjaxQuery = "";
    filterStatic("");
    const input = document.getElementById("cp-cmd-palette-input");
    if (input) {
      input.value = "";
    }
    if (!idleListReady) {
      renderList();
    } else {
      setActiveRow(0);
      const ul = document.getElementById("cp-cmd-palette-list");
      if (ul) {
        ul.scrollTop = 0;
      }
    }
    overlay.removeAttribute("hidden");
    document.body.classList.add("cp-cmd-palette-open");
    if (input) {
      input.focus({ preventScroll: true });
    }
  }
  function close() {
    activeIndex = 0;
    if (overlay) {
      overlay.setAttribute("hidden", "");
      document.body.classList.remove("cp-cmd-palette-open");
    }
    ajaxResults = null;
    lastAjaxQuery = "";
    if (overlay) {
      overlay.classList.remove("is-searching");
    }
  }
  function renderList() {
    const ul = document.getElementById("cp-cmd-palette-list");
    if (!ul) {
      return;
    }
    selectable = [];
    const input = document.getElementById("cp-cmd-palette-input");
    const q = input ? input.value.trim() : "";
    idleListReady = !q;
    const frag = document.createDocumentFragment();
    function addSection(label) {
      const li = document.createElement("li");
      li.className = "cp-cmd-palette__section";
      li.textContent = label;
      frag.appendChild(li);
    }
    function addRow(title, url, subtitle, kind, group) {
      const i = selectable.length;
      const li = document.createElement("li");
      const type = itemKind(title, url, kind, group);
      li.className = "cp-cmd-palette__item" + (i === activeIndex ? " is-active" : "");
      li.setAttribute("role", "option");
      if (i === activeIndex) {
        li.setAttribute("aria-selected", "true");
      }
      const a = document.createElement("a");
      a.href = url;
      a.className = "cp-cmd-palette__link";
      const ico = document.createElement("span");
      ico.className = "cp-cmd-palette__ico cp-cmd-palette__ico--" + type;
      ico.setAttribute("aria-hidden", "true");
      ico.innerHTML = kindIcon(type);
      a.appendChild(ico);
      const copy = document.createElement("span");
      copy.className = "cp-cmd-palette__copy";
      const t = document.createElement("span");
      t.className = "cp-cmd-palette__title";
      appendHighlighted(t, title, q);
      copy.appendChild(t);
      if (subtitle) {
        const s = document.createElement("span");
        s.className = "cp-cmd-palette__sub";
        appendHighlighted(s, subtitle, q);
        copy.appendChild(s);
      }
      a.appendChild(copy);
      const go = document.createElement("span");
      go.className = "cp-cmd-palette__go";
      go.setAttribute("aria-hidden", "true");
      go.innerHTML = goIconHtml;
      a.appendChild(go);
      li.appendChild(a);
      frag.appendChild(li);
      selectable.push({ url });
    }
    const order = ["nav"];
    const staticByGroup = {};
    filteredStatic.forEach(function(it) {
      const g = it.group || "nav";
      if (!staticByGroup[g]) {
        staticByGroup[g] = [];
      }
      staticByGroup[g].push(it);
    });
    let hasAny = false;
    const seen = {};
    function staticGroupLabel(g) {
      if (g === "actions") {
        return groupLabels.actions || "Actions";
      }
      if (g === "nav") {
        if (!q) {
          return groupLabels.jump || "Jump to";
        }
        return groupLabels.nav || "Navigation";
      }
      return typeof groupLabels[g] === "string" ? groupLabels[g] : g;
    }
    function emitGroup(g) {
      const list = staticByGroup[g];
      if (!list || !list.length) {
        return;
      }
      hasAny = true;
      seen[g] = true;
      addSection(staticGroupLabel(g));
      list.forEach(function(it) {
        addRow(
          it.title,
          it.url,
          it.subtitle || "",
          it.kind || "",
          it.group || g
        );
      });
    }
    function emitAjaxGroups() {
      if (!ajaxResults || q.length < 2) {
        return;
      }
      if (ajaxResults._error) {
        const errLi = document.createElement("li");
        errLi.className = "cp-cmd-palette__empty cp-cmd-palette__empty--error";
        errLi.textContent = typeof cfg.searchError === "string" && cfg.searchError ? cfg.searchError : "Search failed. Check your connection and try again.";
        frag.appendChild(errLi);
        hasAny = true;
        return;
      }
      ["clients", "financials", "sessions", "documents"].forEach(
        function(gk) {
          const rows = ajaxResults[gk];
          if (!rows || !rows.length) {
            return;
          }
          hasAny = true;
          const lab = groupLabels[gk] || gk;
          addSection(lab);
          rows.forEach(function(row) {
            addRow(
              row.title || "",
              row.url || "#",
              row.subtitle || "",
              row.kind || gk,
              gk
            );
          });
        }
      );
    }
    emitAjaxGroups();
    order.forEach(function(g) {
      emitGroup(g);
    });
    Object.keys(staticByGroup).forEach(function(g) {
      if (!seen[g]) {
        emitGroup(g);
      }
    });
    const activeBeforeClamp = activeIndex;
    if (selectable.length) {
      activeIndex = Math.min(
        Math.max(0, activeIndex),
        selectable.length - 1
      );
    } else {
      activeIndex = 0;
    }
    if (selectable.length > 0 && activeBeforeClamp !== activeIndex && renderListClampDepth < 1) {
      renderListClampDepth++;
      renderList();
      renderListClampDepth--;
      return;
    }
    if (!hasAny) {
      const empty = document.createElement("li");
      empty.className = "cp-cmd-palette__empty";
      empty.setAttribute("role", "status");
      const illustUrl = typeof mankaiCommandPalette !== "undefined" && mankaiCommandPalette.illustUrl ? String(mankaiCommandPalette.illustUrl) : "";
      if (illustUrl) {
        const img = document.createElement("img");
        img.className = "cp-illust cp-illust--search";
        img.src = illustUrl;
        img.alt = "";
        img.setAttribute("aria-hidden", "true");
        img.width = 180;
        img.height = 180;
        empty.appendChild(img);
      }
      const copy = document.createElement("span");
      copy.textContent = strNoMatches;
      empty.appendChild(copy);
      frag.appendChild(empty);
    }
    ul.replaceChildren(frag);
    if (q) {
      const activeLi = ul.querySelector(
        ".cp-cmd-palette__item.is-active"
      );
      if (activeLi && typeof activeLi.scrollIntoView === "function") {
        activeLi.scrollIntoView({ block: "nearest" });
      }
    }
  }
  function goActive() {
    if (!selectable.length) {
      return;
    }
    const cur = selectable[activeIndex];
    const u = cur && cur.url ? String(cur.url).trim() : "";
    if (u && u !== "#") {
      window.mankaiPortalUnsavedGuard.leavePage().then(function(ok) {
        if (ok) {
          window.location.href = u;
        }
      });
    }
  }
  window.mankaiOpenCommandPalette = open;
  function paletteOpen() {
    return !!overlay && !overlay.hasAttribute("hidden");
  }
  function letterOf(e) {
    const typed = String(e.key).toLowerCase();
    const code = /^Key([A-Z])$/.exec(e.code || "");
    return /^[a-z]$/.test(typed) || !code ? typed : code[1].toLowerCase();
  }
  function goToKey(e) {
    const key = letterOf(e);
    if (/^(shift|control|alt|meta)$/.test(key)) {
      return false;
    }
    const armed = goPending && Date.now() - goPending < GO_TO_WINDOW_MS;
    goPending = 0;
    if (e.ctrlKey || e.metaKey || e.altKey || e.shiftKey || e.repeat || typingTarget(e.target) || paletteOpen() || document.querySelector(".cp-portal-dialog-overlay")) {
      return false;
    }
    if ("g" === key) {
      goPending = Date.now();
      return false;
    }
    const page = armed ? goTo[key] : null;
    if (!page || !page.url) {
      return false;
    }
    e.preventDefault();
    if (page.url !== window.location.href) {
      window.mankaiPortalUnsavedGuard.leavePage().then(function(ok) {
        if (ok) {
          window.location.href = page.url;
        }
      });
    }
    return true;
  }
  window.addEventListener(
    "keydown",
    function(e) {
      if (e.key === "Escape" && overlay && !overlay.hasAttribute("hidden")) {
        e.preventDefault();
        e.stopImmediatePropagation();
        close();
      }
    },
    true
  );
  document.addEventListener("keydown", function(e) {
    if ((e.ctrlKey || e.metaKey) && letterOf(e) === "k") {
      e.preventDefault();
      if (overlay && !overlay.hasAttribute("hidden")) {
        close();
      } else {
        open();
      }
      return;
    }
    if (e.key === "/" && !typingTarget(e.target)) {
      e.preventDefault();
      open();
      return;
    }
    if ((e.key === "?" || e.code === "Slash" && e.shiftKey) && !(e.ctrlKey || e.metaKey || e.altKey) && !typingTarget(e.target) && !paletteOpen() && typeof window.mankaiOpenShortcutSheet === "function") {
      e.preventDefault();
      window.mankaiOpenShortcutSheet();
      return;
    }
    if (Object.keys(goTo).length && goToKey(e)) {
      return;
    }
    if (!overlay || overlay.hasAttribute("hidden")) {
      return;
    }
    if (e.key === "Escape") {
      e.preventDefault();
      close();
      return;
    }
    if (e.key === "ArrowDown") {
      e.preventDefault();
      setActiveRow(activeIndex + 1);
      const down = overlay && overlay.querySelector(".cp-cmd-palette__item.is-active");
      if (down && down.scrollIntoView) {
        down.scrollIntoView({ block: "nearest" });
      }
      return;
    }
    if (e.key === "ArrowUp") {
      e.preventDefault();
      setActiveRow(activeIndex - 1);
      const up = overlay && overlay.querySelector(".cp-cmd-palette__item.is-active");
      if (up && up.scrollIntoView) {
        up.scrollIntoView({ block: "nearest" });
      }
      return;
    }
    if (e.key === "Home" || e.key === "End") {
      const palInput = document.getElementById("cp-cmd-palette-input");
      if (palInput && e.target === palInput) {
        return;
      }
      e.preventDefault();
      if (e.key === "Home" && selectable.length) {
        setActiveRow(0);
      } else if (e.key === "End" && selectable.length) {
        setActiveRow(selectable.length - 1);
      }
      const jump = overlay && overlay.querySelector(".cp-cmd-palette__item.is-active");
      if (jump && jump.scrollIntoView) {
        jump.scrollIntoView({ block: "nearest" });
      }
      return;
    }
    if (e.key === "Enter") {
      e.preventDefault();
      goActive();
    }
  });
  document.addEventListener("click", function(e) {
    if (overlay && !overlay.hasAttribute("hidden") && e.target === overlay) {
      close();
    }
  });
  document.addEventListener("DOMContentLoaded", function() {
    if (!items.length && !ajaxUrl) {
      return;
    }
    if (!overlay) {
      overlay = buildOverlay();
    } else {
      bindPaletteInput();
    }
    filterStatic("");
    renderList();
  });
})();
