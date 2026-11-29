(function() {
  "use strict";
  const PARTS = window.mankaiGuidedChatParts = window.mankaiGuidedChatParts || {};
  const SVG_NS = "http://www.w3.org/2000/svg";
  const ICON_CLOSE = "M18 6 6 18M6 6l12 12";
  const ICON_NEXT = "m9 6 6 6-6 6";
  const ICON_BACK = "m15 6-6 6 6 6";
  const MARK = [
    "M12 2.5c.5 4.6 2.9 7 7.5 7.5-4.6.5-7 2.9-7.5 7.5-.5-4.6-2.9-7-7.5-7.5 4.6-.5 7-2.9 7.5-7.5Z",
    "M18.5 15.5c.2 1.8 1.2 2.8 3 3-1.8.2-2.8 1.2-3 3-.2-1.8-1.2-2.8-3-3 1.8-.2 2.8-1.2 3-3Z"
  ];
  const FOCUSABLE = 'button:not(:disabled):not([tabindex="-1"]),a[href]:not([tabindex="-1"]),input:not(:disabled):not([tabindex="-1"]),textarea:not(:disabled):not([tabindex="-1"]),[tabindex]:not([tabindex="-1"])';
  let api = null;
  let root = null;
  let ui = null;
  let view = "guided";
  let live = null;
  let boot = null;
  let token = "";
  let started = false;
  let shown = false;
  let cssReady = Promise.resolve();
  let turnFirst = null;
  let turnText = [];
  let pendingFocus = null;
  let flushQueued = false;
  let lastFocus = null;
  let lastSpeaker = "";
  const dateContext = { date: "", type: "" };
  const closeHooks = [];
  const partLoads = {};
  function guidedCfg() {
    return api && api.cfg && api.cfg.guided || window.mankaiConvWidget && window.mankaiConvWidget.guided || {};
  }
  function S(key, fallback) {
    const strings = guidedCfg().strings || {};
    return strings[key] || fallback || "";
  }
  function reduced() {
    return typeof window.matchMedia === "function" && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  }
  function h(tag, cls, text, attrs) {
    const node = document.createElement(tag);
    if (cls) {
      node.className = cls;
    }
    if (text !== void 0 && text !== null && text !== "") {
      node.textContent = String(text);
    }
    if (attrs) {
      Object.keys(attrs).forEach(function(name) {
        node.setAttribute(name, attrs[name]);
      });
    }
    return node;
  }
  function icon(d, size) {
    const svg = document.createElementNS(SVG_NS, "svg");
    const path = document.createElementNS(SVG_NS, "path");
    svg.setAttribute("viewBox", "0 0 24 24");
    svg.setAttribute("width", String(size || 18));
    svg.setAttribute("height", String(size || 18));
    svg.setAttribute("aria-hidden", "true");
    svg.setAttribute("focusable", "false");
    path.setAttribute("d", d);
    path.setAttribute("fill", "none");
    path.setAttribute("stroke", "currentColor");
    path.setAttribute("stroke-width", "2");
    path.setAttribute("stroke-linecap", "round");
    path.setAttribute("stroke-linejoin", "round");
    svg.appendChild(path);
    return svg;
  }
  function safeUrl(url) {
    const raw = String(url || "").trim();
    if (!raw) {
      return "";
    }
    try {
      const parsed = new URL(raw, window.location.href);
      return /^(https?|mailto|tel):$/.test(parsed.protocol) ? parsed.href : "";
    } catch {
      return "";
    }
  }
  function markIcon() {
    const svg = document.createElementNS(SVG_NS, "svg");
    svg.setAttribute("viewBox", "0 0 24 24");
    svg.setAttribute("aria-hidden", "true");
    svg.setAttribute("focusable", "false");
    MARK.forEach(function(d) {
      const path = document.createElementNS(SVG_NS, "path");
      path.setAttribute("d", d);
      path.setAttribute("fill", "currentColor");
      svg.appendChild(path);
    });
    return svg;
  }
  function identity() {
    return {
      name: boot && boot.assistant_label || api && api.cfg && api.cfg.siteName || S("assistant", "Assistant"),
      photo: safeUrl(boot && boot.assistant_photo)
    };
  }
  function face(mod) {
    const box = h(
      "span",
      "cp-gchat__face" + (mod ? " " + mod : ""),
      "",
      {
        "aria-hidden": "true"
      }
    );
    const photo = identity().photo;
    box.appendChild(
      photo ? h("img", "", "", { src: photo, alt: "" }) : markIcon()
    );
    return box;
  }
  function pill(label, onClick, mod) {
    const btn = h(
      "button",
      "cp-gchat__pill" + (mod ? " " + mod : ""),
      label,
      { type: "button" }
    );
    btn.addEventListener("click", onClick);
    return btn;
  }
  function linkPill(label, url, mod) {
    return h("a", "cp-gchat__pill" + (mod ? " " + mod : ""), label, {
      href: url
    });
  }
  function topicButton(label, onClick, mod, meta) {
    const btn = h(
      "button",
      "cp-gchat__topic" + (mod ? " " + mod : ""),
      "",
      {
        type: "button"
      }
    );
    btn.appendChild(h("span", "cp-gchat__topic-label", label));
    if (meta) {
      btn.appendChild(h("span", "cp-gchat__topic-meta", meta));
    }
    btn.appendChild(icon(ICON_NEXT, 18));
    btn.addEventListener("click", onClick);
    return btn;
  }
  function parseResponse(res) {
    return res.json().catch(function() {
      return null;
    }).then(function(body) {
      if (res.ok && body && body.ok !== false) {
        return body;
      }
      const err = new Error(
        body && body.message || S("requestFailed", "Request failed")
      );
      err.status = res.status;
      err.code = body && body.code || (res.status === 429 ? "rate" : "");
      err.body = body || {};
      throw err;
    });
  }
  function queryString(payload) {
    const params = new window.URLSearchParams();
    Object.keys(payload).forEach(function(key) {
      if (payload[key] !== void 0 && payload[key] !== null) {
        params.append(key, payload[key]);
      }
    });
    return params.toString();
  }
  function request(method, path, data, opts) {
    const payload = Object.assign({}, data || {});
    let url = String(guidedCfg().restRoot || "") + path;
    const init = {
      method,
      credentials: "same-origin",
      cache: "no-store",
      headers: { Accept: "application/json" }
    };
    if (token && path !== "bootstrap") {
      init.headers["X-Mankai-Gchat-Token"] = token;
    }
    if (api && api.cfg && api.cfg.restNonce) {
      init.headers["X-WP-Nonce"] = api.cfg.restNonce;
    }
    if (method === "GET") {
      const qs = queryString(payload);
      if (qs) {
        url += (url.indexOf("?") === -1 ? "?" : "&") + qs;
      }
    } else {
      init.headers["Content-Type"] = "application/json";
      init.body = JSON.stringify(payload);
    }
    if (opts && opts.keepalive) {
      init.keepalive = true;
    }
    return window.fetch(url, init).then(parseResponse);
  }
  function partUrl(name) {
    const g = guidedCfg();
    if (g.partUrls && g.partUrls[name]) {
      return String(g.partUrls[name]);
    }
    return String(g.scriptUrl || "").replace(
      /cp-guided-chat\.js/,
      "cp-guided-chat-" + name + ".js"
    );
  }
  function loadPart(name) {
    if (PARTS[name]) {
      return Promise.resolve(PARTS[name]);
    }
    if (!partLoads[name]) {
      partLoads[name] = new Promise(function(resolve, reject) {
        const s = document.createElement("script");
        s.src = partUrl(name);
        s.async = true;
        s.onload = function() {
          if (PARTS[name]) {
            resolve(PARTS[name]);
          } else {
            reject(new Error("part"));
          }
        };
        s.onerror = function() {
          reject(new Error("part"));
        };
        document.head.appendChild(s);
      }).catch(function(err) {
        delete partLoads[name];
        throw err;
      });
    }
    return partLoads[name];
  }
  function announce(text) {
    const line = h("p", "", text);
    ui.sr.appendChild(line);
    while (ui.sr.childNodes.length > 4) {
      ui.sr.removeChild(ui.sr.firstChild);
    }
  }
  function firstFocusable(from) {
    let node = from;
    while (node) {
      if (node.matches && node.matches(FOCUSABLE)) {
        return node;
      }
      const inner = node.querySelector && node.querySelector(FOCUSABLE);
      if (inner) {
        return inner;
      }
      node = node.nextElementSibling;
    }
    return null;
  }
  function reveal(first) {
    const body = ui.body;
    const box = body.getBoundingClientRect();
    const top = first.getBoundingClientRect().top - box.top + body.scrollTop;
    const fits = body.scrollHeight - top <= body.clientHeight - 12;
    const target = fits ? body.scrollHeight : top - 12;
    body.scrollTo({
      top: Math.max(0, target),
      behavior: reduced() ? "auto" : "smooth"
    });
  }
  function focusInTurn(first) {
    const active = api && api.shadow.activeElement;
    let node = first;
    while (active && node) {
      if (node === active || node.contains(active)) {
        return true;
      }
      node = node.nextElementSibling;
    }
    return false;
  }
  function flush() {
    flushQueued = false;
    const first = turnFirst;
    const lines = turnText;
    turnFirst = null;
    turnText = [];
    if (!first || !ui) {
      return;
    }
    reveal(first);
    const wanted = pendingFocus && pendingFocus.isConnected ? pendingFocus : null;
    const target = wanted || firstFocusable(first);
    pendingFocus = null;
    if (target && shown && (wanted || !focusInTurn(first))) {
      lastFocus = target;
      target.focus({ preventScroll: true });
    }
    if (lines.length) {
      announce(lines.join(" "));
    }
  }
  function add(node) {
    ui.thread.appendChild(node);
    if (!turnFirst || !turnFirst.isConnected) {
      turnFirst = node;
    }
    if (!flushQueued) {
      flushQueued = true;
      window.requestAnimationFrame(flush);
    }
    return node;
  }
  function focusOn(node) {
    pendingFocus = node;
  }
  function speaker() {
    if (lastSpeaker === "assistant") {
      return;
    }
    lastSpeaker = "assistant";
    const head = h("div", "cp-gchat__who");
    head.append(
      face(),
      h("span", "cp-gchat__who-name", identity().name)
    );
    add(head);
  }
  function say(text) {
    if (!text) {
      return null;
    }
    turnText.push(String(text));
    speaker();
    return add(h("div", "cp-gchat__bubble is-assistant", text));
  }
  function visitor(text) {
    lastSpeaker = "visitor";
    return add(h("div", "cp-gchat__bubble is-visitor", text));
  }
  function addNote(text, plain) {
    if (!text) {
      return null;
    }
    lastSpeaker = "";
    turnText.push(String(text));
    return add(
      h("p", "cp-gchat__event" + (plain ? " is-plain" : ""), text)
    );
  }
  function choices(node) {
    node.classList.add("cp-gchat__choices");
    return add(node);
  }
  function retire() {
    const old = ui.thread.querySelectorAll(".cp-gchat__choices");
    Array.prototype.forEach.call(old, function(node) {
      node.remove();
    });
  }
  function loading() {
    if (boot) {
      speaker();
    }
    const bubble = h(
      "div",
      "cp-gchat__bubble is-assistant is-loading",
      "",
      {
        role: "status"
      }
    );
    bubble.appendChild(
      h("span", "cp-gchat__sr", S("loading", "Loading"))
    );
    bubble.appendChild(
      h("span", "cp-gchat__dots", "", { "aria-hidden": "true" })
    );
    bubble.lastChild.append(
      h("i", "cp-gchat__dot"),
      h("i", "cp-gchat__dot"),
      h("i", "cp-gchat__dot")
    );
    return add(bubble);
  }
  function isDirect(err) {
    return !!(err && err.status >= 400 && err.status < 500 && err.code !== "rate" && err.message);
  }
  function errorText(err) {
    if (err && err.code === "rate") {
      return S("rate", "Please wait a moment, then try again.");
    }
    return isDirect(err) ? err.message : S("error", "Something went wrong. Please try again.");
  }
  function showError(err, again) {
    const direct = isDirect(err);
    const bubble = say(errorText(err));
    const row = h("div", "cp-gchat__row");
    if (again && !direct) {
      row.appendChild(
        pill(
          S("retry", "Try again"),
          function() {
            retire();
            if (bubble) {
              bubble.remove();
            }
            again();
          },
          "is-primary"
        )
      );
    }
    if (boot) {
      row.appendChild(topicsPill());
    }
    if (row.childNodes.length) {
      choices(row);
    }
  }
  function backPill(label, onClick) {
    const btn = pill(label, onClick, "is-back");
    btn.insertBefore(icon(ICON_BACK, 16), btn.firstChild);
    return btn;
  }
  function topicsPill() {
    return pill(S("back", "Back to topics"), function() {
      showTopics(boot && boot.anything_else);
    });
  }
  function backRow(extras) {
    const row = h("div", "cp-gchat__row");
    (extras || []).forEach(function(node) {
      row.appendChild(node);
    });
    row.appendChild(topicsPill());
    return choices(row);
  }
  function showTopics(intro) {
    PARTS.topics.showTopics(kit, intro);
  }
  function start() {
    started = true;
    const wait = loading();
    return Promise.all([
      request("GET", "bootstrap"),
      loadPart("topics")
    ]).then(function(loaded) {
      const res = loaded[0];
      wait.remove();
      boot = res;
      token = String(res.token || "");
      ui.title.textContent = res.assistant_label || ui.title.textContent;
      const fresh = face("is-header");
      ui.face.replaceWith(fresh);
      ui.face = fresh;
      const unread = res.conversation && res.conversation.unread;
      if (unread && api && api.setUnread) {
        api.setUnread(unread);
      }
      if (res.note) {
        addNote(res.note, true);
      }
      showTopics(res.greeting);
    }).catch(function(err) {
      wait.remove();
      started = false;
      showError(err, start);
    });
  }
  function loadLive() {
    if (live) {
      return Promise.resolve();
    }
    return new Promise(function(resolve, reject) {
      const s = document.createElement("script");
      s.src = String(api && api.cfg && api.cfg.panelUrl || "");
      s.async = true;
      s.onload = function() {
        const loaded = window.mankaiConvWidgetPanel;
        window.mankaiConvWidgetPanel = controller;
        if (loaded && loaded !== controller && typeof loaded.mount === "function") {
          live = loaded;
          resolve();
        } else {
          reject(new Error("live"));
        }
      };
      s.onerror = function() {
        reject(new Error("live"));
      };
      document.head.appendChild(s);
    });
  }
  function liveApi() {
    return Object.assign({}, api, {
      assistant: identity(),
      resumeGuided,
      paintPerson
    });
  }
  function paintPerson(panel, messages, studio) {
    PARTS.forms?.endConnecting?.(panel, studio);
    let person = null;
    (messages || []).forEach(function(m) {
      if (m.author_type === "system" && m.event) {
        person = m.event === "joined" && m.author_name ? m : null;
      } else if (m.author_type === "staff" && m.author_name) {
        person = m;
      }
    });
    const title = panel && panel.querySelector("#cp-conv-panel-title");
    const av = panel && panel.querySelector("[data-cp-head-av]");
    if (!title || !av) {
      return;
    }
    title.textContent = person ? person.author_name : studio;
    panel.classList.toggle("has-person", !!person);
    av.hidden = !person;
    av.textContent = "";
    if (person && safeUrl(person.author_avatar)) {
      av.appendChild(
        h("img", "", "", {
          src: safeUrl(person.author_avatar),
          alt: ""
        })
      );
    } else if (person) {
      av.textContent = person.author_name.charAt(0).toUpperCase();
    }
  }
  function switchToLive() {
    return loadLive().then(function() {
      view = "live";
      hideGuided(true);
      live.mount(liveApi());
      live.open();
    });
  }
  function resumeGuided() {
    view = "guided";
    if (boot) {
      boot.conversation = { exists: false, unread: 0 };
    }
    cssReady.then(function() {
      show();
      if (boot) {
        addNote(boot.assistant_back);
        showTopics(boot.anything_else);
      }
    });
  }
  function trapFocus(ev) {
    if (!root || root.hidden) {
      return;
    }
    if (ev.key !== "Tab") {
      return;
    }
    const list = Array.prototype.filter.call(
      root.querySelectorAll(FOCUSABLE),
      function(node) {
        return !node.disabled && node.offsetParent !== null;
      }
    );
    if (!list.length) {
      return;
    }
    const active = api.shadow.activeElement;
    if (ev.shiftKey && active === list[0]) {
      ev.preventDefault();
      list[list.length - 1].focus();
    } else if (!ev.shiftKey && active === list[list.length - 1]) {
      ev.preventDefault();
      list[0].focus();
    }
  }
  function onDocKey(ev) {
    if (ev.key === "Escape" && root && !root.hidden) {
      ev.preventDefault();
      close();
    }
  }
  function applyKeyboardInset() {
    if (!root || !window.visualViewport) {
      return;
    }
    const vv = window.visualViewport;
    root.style.setProperty(
      "--cp-gchat-vvh",
      Math.round(vv.height) + "px"
    );
    root.style.bottom = window.innerWidth <= 640 ? Math.max(0, window.innerHeight - vv.height - vv.offsetTop) + "px" : "";
  }
  function listen(on) {
    const method = on ? "addEventListener" : "removeEventListener";
    document[method]("keydown", onDocKey, true);
    root[method]("keydown", trapFocus);
    if (window.visualViewport) {
      window.visualViewport[method]("resize", applyKeyboardInset);
      window.visualViewport[method]("scroll", applyKeyboardInset);
    }
  }
  function buildPanel() {
    const wrap = h("div", "cp-gchat", "", {
      role: "dialog",
      "aria-modal": "true",
      "aria-labelledby": "cp-gchat-title"
    });
    wrap.hidden = true;
    const header = h("div", "cp-gchat__header");
    const heading = h("div", "cp-gchat__heading");
    const title = h("h2", "cp-gchat__title", identity().name, {
      id: "cp-gchat-title"
    });
    const avatar = face("is-header");
    heading.append(title);
    const closeBtn = h("button", "cp-gchat__close", "", {
      type: "button",
      "aria-label": S("close", "Close")
    });
    closeBtn.appendChild(icon(ICON_CLOSE, 18));
    closeBtn.addEventListener("click", close);
    header.append(avatar, heading, closeBtn);
    const body = h("div", "cp-gchat__body", "", { tabindex: "-1" });
    const thread = h("div", "cp-gchat__thread");
    body.appendChild(thread);
    const sr = h("div", "cp-gchat__sr", "", {
      "aria-live": "polite",
      "aria-atomic": "false"
    });
    wrap.append(header, body, sr);
    return { wrap, title, face: avatar, body, thread, sr, closeBtn };
  }
  function loadStyles() {
    const href = guidedCfg().cssUrl;
    if (!href) {
      return;
    }
    cssReady = new Promise(function(resolve) {
      const link = h("link", "", "", { rel: "stylesheet", href });
      link.onload = resolve;
      link.onerror = resolve;
      window.setTimeout(resolve, 4e3);
      api.shadow.appendChild(link);
    });
  }
  function mount(nextApi) {
    api = nextApi;
    if (!api || !api.shadow) {
      return;
    }
    if (live) {
      live.mount(liveApi());
    }
    if (root) {
      return;
    }
    loadStyles();
    ui = buildPanel();
    root = ui.wrap;
    api.shadow.appendChild(root);
  }
  function show() {
    root.hidden = false;
    shown = true;
    if (api.launcher) {
      api.launcher.setAttribute("aria-expanded", "true");
    }
    listen(true);
    applyKeyboardInset();
    if (!started) {
      ui.thread.textContent = "";
      start();
    } else if (lastFocus && lastFocus.isConnected) {
      lastFocus.focus({ preventScroll: true });
    } else {
      ui.closeBtn.focus();
    }
  }
  function open() {
    if (view === "live" && live) {
      live.mount(liveApi());
      live.open();
      return;
    }
    if (!root) {
      return;
    }
    cssReady.then(show);
  }
  function hideGuided(silent) {
    if (!root || root.hidden) {
      return;
    }
    root.hidden = true;
    shown = false;
    listen(false);
    closeHooks.forEach(function(hook) {
      hook();
    });
    if (!silent && api.launcher) {
      api.launcher.setAttribute("aria-expanded", "false");
      api.launcher.focus();
    }
  }
  function close() {
    if (view === "live" && live) {
      live.close();
      return;
    }
    hideGuided(false);
  }
  function todayString() {
    if (boot && boot.today) {
      return boot.today;
    }
    const d = /* @__PURE__ */ new Date();
    return d.getFullYear() + "-" + String(d.getMonth() + 1).padStart(2, "0") + "-" + String(d.getDate()).padStart(2, "0");
  }
  const kit = {
    S,
    h,
    icon,
    pill,
    backPill,
    linkPill,
    topicButton,
    safeUrl,
    request,
    say,
    visitor,
    choices,
    add,
    retire,
    loading,
    focusOn,
    backRow,
    addNote,
    speaker,
    showTopics,
    chooseType(opts) {
      PARTS.topics.chooseType(kit, opts);
    },
    checkDate(typeKey) {
      PARTS.topics.checkDate(kit, typeKey);
    },
    datesTopic() {
      return PARTS.topics.datesTopic(kit);
    },
    showError,
    errorText,
    switchToLive,
    reduced,
    loadPart,
    boot() {
      return boot;
    },
    lang() {
      return String(guidedCfg().lang || "").replace(/_/g, "-");
    },
    today: todayString,
    holdEnded() {
      return boot && boot.hold_ended || "";
    },
    anythingElse() {
      return boot && boot.anything_else || "";
    },
    setDate(date, type) {
      dateContext.date = date;
      dateContext.type = type || "";
    },
    context() {
      return dateContext.date ? [
        {
          kind: "date",
          date: dateContext.date,
          type: dateContext.type
        }
      ] : [];
    },
    markConversation() {
      if (boot) {
        boot.conversation = Object.assign({}, boot.conversation, {
          exists: true
        });
      }
    },
    onClose(hook) {
      closeHooks.push(hook);
    },
    isOpen() {
      return shown;
    }
  };
  const controller = { mount, open, close };
  window.mankaiConvWidgetPanel = controller;
})();
