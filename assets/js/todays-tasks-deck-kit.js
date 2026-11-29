(function() {
  "use strict";
  const D = window.mankaiTasksDeck = window.mankaiTasksDeck || {};
  D.parts = D.parts || {};
  if (D.parts.kit) {
    return;
  }
  D.parts.kit = true;
  const cfg = window.mankaiTasksDeckConfig || {};
  const TX = window.mankaiTasksDeckText || {};
  const ICONS = {
    check: '<polyline points="20 6 9 17 4 12"/>',
    x: '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>',
    chevL: '<polyline points="15 18 9 12 15 6"/>',
    chevR: '<polyline points="9 18 15 12 9 6"/>',
    chevD: '<polyline points="6 9 12 15 18 9"/>',
    msg: '<path d="M21 15a2 2 0 0 1-2 2H8l-5 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
    edit: '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
    calendar: '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
    clock: '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
    mail: '<path d="M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z"/><polyline points="22 6 12 13 2 6"/>',
    send: '<line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/>',
    dollar: '<line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>',
    userx: '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="18" y1="8" x2="23" y2="13"/><line x1="23" y1="8" x2="18" y2="13"/>',
    ban: '<circle cx="12" cy="12" r="10"/><line x1="4.9" y1="4.9" x2="19.1" y2="19.1"/>',
    ext: '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/>',
    sparkle: '<path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/>',
    cards: '<rect x="3" y="3" width="18" height="10" rx="2.5"/><path d="M5.5 17h13"/><path d="M8 21h8"/>',
    image: '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/>',
    file: '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/>',
    clip: '<rect x="8" y="2" width="8" height="4" rx="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/>',
    power: '<path d="M18.36 6.64a9 9 0 1 1-12.73 0"/><line x1="12" y1="2" x2="12" y2="12"/>',
    alert: '<circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>',
    later: '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
    user: '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
    bell: '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
    list: '<line x1="9" y1="6" x2="21" y2="6"/><line x1="9" y1="12" x2="21" y2="12"/><line x1="9" y1="18" x2="21" y2="18"/><circle cx="4.5" cy="6" r="1"/><circle cx="4.5" cy="12" r="1"/><circle cx="4.5" cy="18" r="1"/>'
  };
  function fill(text, vals) {
    let next = 0;
    return String(text || "").replace(
      /%(?:(\d+)\$)?[ds]/g,
      function(match, pos) {
        const v = vals[pos ? Number(pos) - 1 : next++];
        return v === void 0 ? "" : String(v);
      }
    );
  }
  function t(key, ...vals) {
    return fill(TX[key], vals);
  }
  function list(key) {
    return Array.isArray(TX[key]) ? TX[key] : [];
  }
  function h(tag, cls, o) {
    const node = document.createElement(tag);
    if (cls) {
      node.className = cls;
    }
    if (o) {
      if (o.text !== void 0) {
        node.textContent = o.text;
      }
      Object.keys(o.attrs || {}).forEach(function(name) {
        node.setAttribute(name, o.attrs[name]);
      });
      (o.kids || []).forEach(function(kid) {
        if (kid) {
          node.append(kid);
        }
      });
    }
    return node;
  }
  function icon(name, size) {
    const px = size || 18;
    const span = h("span", "cp-tasks-deck-ico", {
      attrs: { "aria-hidden": "true" }
    });
    span.innerHTML = '<svg width="' + px + '" height="' + px + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + (ICONS[name] || ICONS.check) + "</svg>";
    return span;
  }
  function btn(cls, iconName, label, attrs) {
    return h("button", cls, {
      attrs: Object.assign({ type: "button" }, attrs || {}),
      kids: [
        iconName ? icon(iconName) : null,
        h("span", "", { text: label })
      ]
    });
  }
  function slug(value) {
    return String(value || "").replace(/[^a-z0-9_-]/gi, "");
  }
  const KEEP = [
    "id",
    "key",
    "url",
    "open_url",
    "nonce",
    "flow",
    "icon",
    "tone",
    "category",
    "kind",
    "fields",
    "value",
    "html",
    "body_html",
    "say_html"
  ];
  function plain(value, name) {
    if (Array.isArray(value)) {
      return value.map((one) => plain(one));
    }
    if (value && typeof value === "object") {
      const out = {};
      Object.keys(value).forEach(function(key) {
        out[key] = KEEP.indexOf(key) === -1 ? plain(value[key], key) : value[key];
      });
      return out;
    }
    if (typeof value !== "string" || !/&#?\w+;/.test(value) || KEEP.indexOf(name) !== -1) {
      return value;
    }
    return new window.DOMParser().parseFromString(value, "text/html").documentElement.textContent;
  }
  function safeUrl(url) {
    try {
      const parsed = new window.URL(
        String(url || ""),
        window.location.href
      );
      return parsed.protocol === "http:" || parsed.protocol === "https:" ? parsed.href : "";
    } catch {
      return "";
    }
  }
  function request(fields, nonce) {
    const body = new window.FormData();
    Object.keys(fields).forEach(function(name) {
      body.append(name, fields[name]);
    });
    body.append("nonce", nonce || cfg.nonce || "");
    return window.fetch(cfg.ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      body
    }).then(
      function(r) {
        return r.text().then(function(txt) {
          let json = null;
          try {
            json = JSON.parse(txt);
          } catch {
          }
          if (!r.ok || !json || json.success !== true) {
            const data = json && json.data || {};
            const err = new Error(
              data.message || t("requestFailed", r.status)
            );
            err.code = data.code || "";
            throw err;
          }
          return json.data || {};
        });
      },
      function() {
        throw Object.assign(new Error(t("tryAgain")), {
          code: ""
        });
      }
    );
  }
  function reduced() {
    return typeof window.matchMedia === "function" && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  }
  if (window.jQuery) {
    window.jQuery(document).on("heartbeat-tick.mankaiTasksDeck", function(event, data) {
      const fresh = data && data.mankai_minibrain;
      if (fresh && typeof fresh.nonce === "string" && fresh.nonce) {
        cfg.nonce = fresh.nonce;
      }
    });
  }
  D.cfg = cfg;
  D.t = t;
  D.list = list;
  D.h = h;
  D.icon = icon;
  D.btn = btn;
  D.slug = slug;
  D.safeUrl = safeUrl;
  D.plain = plain;
  D.request = request;
  D.reduced = reduced;
  D.active = () => document.documentElement.ownerDocument.activeElement;
})();
