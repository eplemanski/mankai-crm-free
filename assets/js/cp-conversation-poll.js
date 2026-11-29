(function() {
  "use strict";
  const FAST_MS = 3e3;
  const IDLE_MS = 1e4;
  const HIDDEN_MS = 6e4;
  const BACKOFF_MAX_MS = 3e5;
  const ACTIVITY_MS = 6e4;
  const HEARTBEAT_MS = 2e4;
  const READ_VISIBLE_MS = 1e3;
  const running = {};
  function cw(key, fallback) {
    const words = window.mankaiConversationWords || {};
    return words[key] || fallback;
  }
  function bootCfg() {
    return window.mankaiConversationPoll || {};
  }
  function persistViewer() {
    const drawer = window.mankaiConvPortalDrawer || {};
    return String(drawer.viewerKey || "0");
  }
  function persistPrefix() {
    const drawer = window.mankaiConvPortalDrawer || {};
    return String(drawer.storagePrefix || "cp_conv_portal");
  }
  function persistKeyFor(id) {
    return persistPrefix() + ":" + persistViewer() + ":" + id;
  }
  function persistRead(key) {
    try {
      const raw = window.sessionStorage.getItem(key);
      return raw ? JSON.parse(raw) : {};
    } catch (e) {
      return {};
    }
  }
  function persistMerge(key, patch) {
    const next = Object.assign({}, persistRead(key), patch || {});
    try {
      window.sessionStorage.setItem(key, JSON.stringify(next));
    } catch (e) {
    }
    return next;
  }
  function toInt(v, fallback) {
    const n = parseInt(v, 10);
    return isNaN(n) ? fallback : n;
  }
  function trimSlash(s) {
    s = String(s || "");
    return s.replace(/\/+$/, "");
  }
  function joinUrl(root, path, query) {
    let url = trimSlash(root) + "/" + String(path || "").replace(/^\/+/, "");
    if (query) {
      url += (url.indexOf("?") === -1 ? "?" : "&") + query;
    }
    return url;
  }
  function hiddenNow() {
    return typeof document.hidden !== "undefined" && !!document.hidden;
  }
  function encodeFields(fields) {
    const out = [];
    let key;
    for (key in fields) {
      if (!Object.prototype.hasOwnProperty.call(fields, key)) {
        continue;
      }
      let val = fields[key];
      if (val && typeof val === "object") {
        val = JSON.stringify(val);
      }
      out.push(
        encodeURIComponent(key) + "=" + encodeURIComponent(String(val == null ? "" : val))
      );
    }
    return out.join("&");
  }
  function maxSeq(rows, current) {
    let i;
    let seq;
    let high = current;
    if (!rows || !rows.length) {
      return high;
    }
    for (i = 0; i < rows.length; i++) {
      seq = toInt(rows[i] && rows[i].seq, 0);
      if (seq > high) {
        high = seq;
      }
    }
    return high;
  }
  function detached(el) {
    if (!el || el.nodeType !== 1) {
      return false;
    }
    if (typeof el.isConnected === "boolean") {
      return !el.isConnected;
    }
    return !document.documentElement.contains(el);
  }
  function init(opts) {
    opts = opts || {};
    const boot = bootCfg();
    const owner = opts.root || null;
    let id = toInt(opts.conversationId, 0);
    if (!id && owner && owner.getAttribute) {
      id = toInt(owner.getAttribute("data-conversation-id"), 0);
    }
    if (!id) {
      id = toInt(boot.conversationId, 0);
    }
    const root = opts.restRoot || boot.restRoot || "";
    let nonce = opts.nonce || boot.nonce || "";
    let csrf = opts.csrf || "";
    if (!csrf && owner && owner.getAttribute) {
      csrf = owner.getAttribute("data-csrf") || "";
    }
    if (!csrf && owner && owner.closest) {
      const pane = owner.closest("[data-csrf]");
      if (pane && pane.getAttribute) {
        csrf = pane.getAttribute("data-csrf") || "";
      }
    }
    if (!csrf) {
      const csrfInput = document.querySelector(
        '#cp-conv-reply input[name="csrf"]'
      );
      csrf = csrfInput ? String(csrfInput.value || "") : "";
    }
    if (!csrf && toInt(boot.conversationId, 0) === id) {
      csrf = boot.csrf || "";
    }
    if (!id || !root) {
      return {
        stop() {
        },
        poke() {
        },
        rendered() {
        }
      };
    }
    const surface = String(opts.surface || boot.surface || "");
    const onMessages = typeof opts.onMessages === "function" ? opts.onMessages : function() {
    };
    const onPresence = typeof opts.onPresence === "function" ? opts.onPresence : function() {
    };
    if (running[id]) {
      running[id].stop();
    }
    let lastSeq = toInt(opts.sinceSeq, 0);
    let lastActivity = Date.now();
    let lastTouch = 0;
    let errorBackoff = 0;
    let timer = null;
    let readTimer = null;
    let pendingReadSeq = 0;
    let lastMarkedSeq = 0;
    let inFlight = false;
    let gen = 0;
    let stopped = false;
    let left = false;
    function nextDelay() {
      return delayForState({
        errorBackoff,
        hidden: hiddenNow(),
        active: Date.now() - lastActivity < ACTIVITY_MS
      });
    }
    function schedule() {
      if (stopped) {
        return;
      }
      if (timer) {
        clearTimeout(timer);
      }
      timer = setTimeout(tick, nextDelay());
    }
    function failBackoff() {
      const current = errorBackoff || nextDelay();
      errorBackoff = Math.min(
        Math.max(current, FAST_MS) * 2,
        BACKOFF_MAX_MS
      );
    }
    function headers(mutating) {
      const h = { Accept: "application/json" };
      if (nonce) {
        h["X-WP-Nonce"] = nonce;
      }
      if (mutating && csrf) {
        h["X-CP-Conv-CSRF"] = csrf;
      }
      if (mutating) {
        h["Content-Type"] = "application/x-www-form-urlencoded; charset=UTF-8";
      }
      return h;
    }
    function presenceState() {
      if (hiddenNow()) {
        return "";
      }
      if (Date.now() - lastActivity < ACTIVITY_MS) {
        return "active";
      }
      return "visible";
    }
    function getMessages(touch) {
      let q = "since_seq=" + encodeURIComponent(String(lastSeq));
      const presence = touch ? presenceState() : "";
      if (presence) {
        q += "&presence=" + encodeURIComponent(presence);
        q += "&touch=1";
      }
      if (surface) {
        q += "&surface=" + encodeURIComponent(surface);
      }
      return fetch(
        joinUrl(root, "conversations/" + id + "/messages", q),
        {
          method: "GET",
          credentials: "same-origin",
          headers: headers(false)
        }
      );
    }
    function postPath(suffix, fields) {
      const body = encodeFields(fields);
      return fetch(
        joinUrl(root, "conversations/" + id + "/" + suffix),
        {
          method: "POST",
          credentials: "same-origin",
          headers: headers(true),
          body
        }
      );
    }
    function shouldTouch() {
      if (hiddenNow()) {
        return false;
      }
      return Date.now() - lastTouch >= HEARTBEAT_MS;
    }
    function tick() {
      timer = null;
      if (!stopped && detached(owner)) {
        stop();
        return;
      }
      if (stopped || inFlight) {
        schedule();
        return;
      }
      inFlight = true;
      const mine = ++gen;
      const touch = shouldTouch();
      getMessages(touch).then(function(res) {
        if (stopped || mine !== gen) {
          return;
        }
        if (!res || !res.ok) {
          failBackoff();
          return;
        }
        return res.json().then(function(data) {
          if (stopped || mine !== gen) {
            return;
          }
          errorBackoff = 0;
          if (touch) {
            lastTouch = Date.now();
            onPresence({ self: true, seen: true });
          }
          const rows = data && data.messages ? data.messages : [];
          if (rows.length) {
            lastActivity = Date.now();
            lastSeq = maxSeq(rows, lastSeq);
            onMessages(rows);
          }
        });
      }).then(
        function() {
          inFlight = false;
          schedule();
        },
        function() {
          if (!stopped && mine === gen) {
            failBackoff();
          }
          inFlight = false;
          schedule();
        }
      );
    }
    function fireRead(seq) {
      if (stopped || seq <= lastMarkedSeq || hiddenNow()) {
        return;
      }
      postPath("read", { csrf, seq }).then(
        function(res) {
          if (res && res.ok) {
            lastMarkedSeq = seq;
            if (pendingReadSeq <= seq) {
              pendingReadSeq = 0;
            }
          }
        },
        function() {
        }
      );
    }
    function armRead() {
      if (readTimer) {
        clearTimeout(readTimer);
        readTimer = null;
      }
      if (stopped || !pendingReadSeq || pendingReadSeq <= lastMarkedSeq || hiddenNow()) {
        return;
      }
      readTimer = setTimeout(function() {
        readTimer = null;
        if (hiddenNow()) {
          return;
        }
        fireRead(pendingReadSeq);
      }, READ_VISIBLE_MS);
    }
    function rendered(seq) {
      seq = toInt(seq, 0);
      if (seq <= lastMarkedSeq) {
        return;
      }
      if (seq > pendingReadSeq) {
        pendingReadSeq = seq;
      }
      armRead();
    }
    function leaveBeacon() {
      if (left || !id) {
        return;
      }
      left = true;
      let url = joinUrl(root, "conversations/" + id + "/typing");
      if (nonce) {
        url += (url.indexOf("?") === -1 ? "?" : "&") + "_wpnonce=" + encodeURIComponent(nonce);
      }
      const body = encodeFields({ csrf, leave: 1 });
      if (navigator.sendBeacon) {
        try {
          navigator.sendBeacon(
            url,
            new Blob([body], {
              type: "application/x-www-form-urlencoded;charset=UTF-8"
            })
          );
        } catch (e) {
          try {
            navigator.sendBeacon(url, body);
          } catch (e2) {
          }
        }
      }
      onPresence({ self: true, seen: false });
    }
    function onVisibility() {
      if (stopped) {
        return;
      }
      if (hiddenNow()) {
        if (readTimer) {
          clearTimeout(readTimer);
          readTimer = null;
        }
        return;
      }
      lastActivity = Date.now();
      armRead();
      if (inFlight) {
        return;
      }
      tick();
    }
    function onPageHide() {
      leaveBeacon();
      if (timer) {
        clearTimeout(timer);
        timer = null;
      }
      if (readTimer) {
        clearTimeout(readTimer);
        readTimer = null;
      }
    }
    function onPageShow() {
      if (stopped) {
        return;
      }
      left = false;
      lastActivity = Date.now();
      armRead();
      if (!inFlight) {
        tick();
      }
    }
    function bumpActivity() {
      lastActivity = Date.now();
    }
    function poke() {
      lastActivity = Date.now();
      if (!hiddenNow() && !inFlight && !stopped) {
        if (timer) {
          clearTimeout(timer);
          timer = null;
        }
        tick();
      }
    }
    function stop() {
      if (stopped) {
        return;
      }
      stopped = true;
      if (timer) {
        clearTimeout(timer);
        timer = null;
      }
      if (readTimer) {
        clearTimeout(readTimer);
        readTimer = null;
      }
      gen += 1;
      document.removeEventListener("visibilitychange", onVisibility);
      document.removeEventListener("pointerdown", bumpActivity, true);
      document.removeEventListener("keydown", bumpActivity, true);
      document.removeEventListener("scroll", bumpActivity, true);
      window.removeEventListener("focus", bumpActivity);
      window.removeEventListener("pagehide", onPageHide);
      window.removeEventListener("pageshow", onPageShow);
      if (running[id] === handle) {
        delete running[id];
      }
    }
    function send(fields) {
      if (stopped) {
        return Promise.resolve({
          res: { ok: false, status: 0 },
          data: null
        });
      }
      fields = fields || {};
      if (!fields.csrf && csrf) {
        fields.csrf = csrf;
      }
      if (surface && !fields.surface) {
        fields.surface = surface;
      }
      if (!fields.ctx && window.mankaiConversation && typeof window.mankaiConversation.getContext === "function") {
        fields.ctx = window.mankaiConversation.getContext();
      }
      if (fields.ctx && typeof fields.ctx === "object") {
        if (!fields.ctx.path && typeof location !== "undefined" && location.pathname) {
          fields.ctx.path = location.pathname;
        }
      } else {
        delete fields.ctx;
      }
      return postPath("messages", fields).then(function(res) {
        return res.json().then(
          function(data) {
            return { res, data };
          },
          function() {
            return { res, data: null };
          }
        );
      });
    }
    function uploadFile(file, onProgress) {
      const fd = new FormData();
      fd.append("file", file);
      if (csrf) {
        fd.append("csrf", csrf);
      }
      const url = joinUrl(root, "conversations/" + id + "/attachments");
      return new Promise(function(resolve, reject) {
        const xhr = new XMLHttpRequest();
        xhr.open("POST", url);
        xhr.withCredentials = true;
        xhr.setRequestHeader("Accept", "application/json");
        if (nonce) {
          xhr.setRequestHeader("X-WP-Nonce", nonce);
        }
        if (csrf) {
          xhr.setRequestHeader("X-CP-Conv-CSRF", csrf);
        }
        if (xhr.upload && typeof onProgress === "function") {
          xhr.upload.addEventListener("progress", function(ev) {
            if (!ev.lengthComputable) {
              onProgress(-1, 0, 0);
              return;
            }
            onProgress(
              Math.round(ev.loaded / ev.total * 100),
              ev.loaded,
              ev.total
            );
          });
        }
        xhr.onload = function() {
          let data = null;
          try {
            data = JSON.parse(xhr.responseText || "null");
          } catch (ignore) {
            data = null;
          }
          resolve({
            res: {
              ok: xhr.status >= 200 && xhr.status < 300,
              status: xhr.status
            },
            data
          });
        };
        xhr.onerror = function() {
          reject(new Error("network"));
        };
        xhr.send(fd);
      });
    }
    function nudgeCard(cardId) {
      return postPath("cards/" + toInt(cardId, 0) + "/nudge", {
        csrf
      }).then(function(res) {
        return res.json().then(
          function(data) {
            return { res, data };
          },
          function() {
            return { res, data: null };
          }
        );
      });
    }
    function actCard(cardId) {
      return postPath("cards/" + toInt(cardId, 0) + "/act", {
        csrf
      }).then(function(res) {
        return res.json().then(
          function(data) {
            return { res, data };
          },
          function() {
            return { res, data: null };
          }
        );
      });
    }
    function lifecycleCard(cardId, action) {
      return postPath("cards/" + toInt(cardId, 0) + "/" + action, {
        csrf
      }).then(function(res) {
        return res.json().then(
          function(data) {
            return { res, data };
          },
          function() {
            return { res, data: null };
          }
        );
      });
    }
    function completeCard(cardId) {
      return lifecycleCard(cardId, "complete");
    }
    function cancelCard(cardId) {
      return lifecycleCard(cardId, "cancel");
    }
    function deleteAttachment(attId) {
      attId = toInt(attId, 0);
      if (!attId) {
        return Promise.resolve({
          res: { ok: false, status: 0 },
          data: null
        });
      }
      return fetch(
        joinUrl(
          root,
          "conversations/" + id + "/attachments/" + attId
        ),
        {
          method: "DELETE",
          credentials: "same-origin",
          headers: headers(true),
          body: encodeFields({ csrf })
        }
      ).then(function(res) {
        return res.json().then(
          function(data) {
            return { res, data };
          },
          function() {
            return { res, data: null };
          }
        );
      });
    }
    function refresh(tokens) {
      nonce = tokens.nonce || nonce;
      csrf = tokens.csrf || csrf;
    }
    var handle = {
      stop,
      refresh,
      leave: leaveBeacon,
      poke,
      rendered,
      send,
      uploadFile,
      actCard,
      nudgeCard,
      completeCard,
      cancelCard,
      deleteAttachment
    };
    running[id] = handle;
    document.addEventListener("visibilitychange", onVisibility);
    document.addEventListener("pointerdown", bumpActivity, true);
    document.addEventListener("keydown", bumpActivity, true);
    document.addEventListener("scroll", bumpActivity, true);
    window.addEventListener("focus", bumpActivity);
    window.addEventListener("pagehide", onPageHide);
    window.addEventListener("pageshow", onPageShow);
    tick();
    return handle;
  }
  function uuid() {
    if (typeof crypto !== "undefined" && typeof crypto.randomUUID === "function") {
      return crypto.randomUUID();
    }
    return "xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx".replace(
      /[xy]/g,
      function(c) {
        const r = Math.floor(Math.random() * 16);
        const v = c === "x" ? r : 8 + r % 4;
        return v.toString(16);
      }
    );
  }
  function isStaffThread() {
    return !!(document.querySelector(".cp-conv-workspace") || document.querySelector(".cp-conversations-workspace-page"));
  }
  function avatarInitials(name) {
    const parts = String(name || "").trim().split(/\s+/);
    const first = parts[0] ? parts[0].charAt(0) : "";
    const last = parts.length > 1 ? parts[parts.length - 1].charAt(0) : "";
    return (first + last).toUpperCase() || "\u2022";
  }
  function avatarPalette(seed) {
    let h = 0;
    let i;
    const s = String(seed || "");
    for (i = 0; i < s.length; i++) {
      h = (h << 5) - h + s.charCodeAt(i);
      h |= 0;
    }
    return Math.abs(h) % 8;
  }
  function buildMessageAvatar(name, msg) {
    const wrap = document.createElement("span");
    const seed = String(name || "") + "#" + String(msg && msg.author_user_id || 0);
    wrap.className = "cp-conv-av cp-conv-av--sm cp-conv-av--p" + avatarPalette(seed) + " cp-conv-msg__av";
    wrap.setAttribute("aria-hidden", "true");
    const txt = document.createElement("span");
    txt.className = "cp-conv-av__txt";
    txt.textContent = avatarInitials(name);
    wrap.appendChild(txt);
    const url = msg && msg.avatar_url ? String(msg.avatar_url) : "";
    if (url) {
      const img = document.createElement("img");
      img.className = "cp-conv-av__img";
      img.src = url;
      img.alt = "";
      wrap.appendChild(img);
    }
    return wrap;
  }
  function formatTime(utc) {
    if (!utc) {
      return "";
    }
    const raw = String(utc);
    const ts = Date.parse(
      raw.indexOf("T") !== -1 ? raw : raw.replace(" ", "T") + "Z"
    );
    if (isNaN(ts)) {
      return raw;
    }
    try {
      return new Date(ts).toLocaleString();
    } catch (e) {
      return raw;
    }
  }
  function restMessage(data, fallback) {
    if (!data || typeof data !== "object") {
      return fallback;
    }
    if (typeof data.message === "string" && data.message) {
      return data.message;
    }
    if (data.data && typeof data.data.message === "string" && data.data.message) {
      return data.data.message;
    }
    if (typeof data.data === "string" && data.data) {
      return data.data;
    }
    return fallback;
  }
  function attachmentMeta(att) {
    const parts = [];
    if (att && att.type) {
      parts.push(String(att.type).toUpperCase());
    }
    if (att && att.size_label) {
      parts.push(String(att.size_label));
    }
    return parts.join(" \xB7 ");
  }
  function isImageAtt(att) {
    const type = String(att && att.type || "").toLowerCase();
    return !!(att && (att.is_image || /^(jpg|jpeg|png|gif|webp)$/.test(type)));
  }
  function replaceAttachmentUnavailable(li, isImage) {
    if (!li) {
      return;
    }
    li.className = "cp-conv-msg__attachment cp-conv-msg__attachment--unavailable";
    li.innerHTML = "";
    const span = document.createElement("span");
    span.className = "cp-conv-msg__unavailable";
    span.textContent = isImage ? cw("imageGone", "Image unavailable") : cw("fileGone", "File unavailable");
    li.appendChild(span);
  }
  function appendAttachment(list, att) {
    if (!att || !att.filename && !att.unavailable) {
      return;
    }
    if (att.unavailable) {
      const gone = document.createElement("li");
      gone.className = "cp-conv-msg__attachment cp-conv-msg__attachment--unavailable";
      if (att.id) {
        gone.setAttribute("data-att-id", String(att.id));
      }
      replaceAttachmentUnavailable(gone, isImageAtt(att));
      list.appendChild(gone);
      return;
    }
    const preview = att.preview_url ? String(att.preview_url) : "";
    const isImage = isImageAtt(att) && !!preview;
    const li = document.createElement("li");
    li.className = "cp-conv-msg__attachment cp-conv-msg__attachment--" + (isImage ? "image" : "file");
    if (att.id) {
      li.setAttribute("data-att-id", String(att.id));
    }
    let inner;
    if (isImage) {
      inner = document.createElement("img");
      inner.className = "cp-conv-msg__shot";
      inner.src = preview;
      inner.alt = "";
    } else {
      inner = document.createElement("span");
      const badge = document.createElement("span");
      badge.className = "cp-conv-msg__filebadge";
      badge.textContent = String(att.type || "file").toUpperCase();
      const name = document.createElement("span");
      name.className = "cp-conv-msg__filename";
      name.textContent = String(att.filename);
      inner.appendChild(badge);
      inner.appendChild(name);
    }
    if (isImage) {
      const shotBtn = document.createElement("button");
      shotBtn.type = "button";
      shotBtn.className = "cp-conv-msg__attachment-link";
      shotBtn.setAttribute("data-cp-conv-lightbox", "1");
      shotBtn.appendChild(inner);
      li.appendChild(shotBtn);
    } else {
      const href = att.url ? String(att.url) : "";
      if (href) {
        const a = document.createElement("a");
        a.className = "cp-conv-msg__attachment-link";
        a.href = href;
        a.appendChild(inner);
        li.appendChild(a);
      } else {
        li.appendChild(inner);
      }
    }
    if (isStaffThread() && att.can_delete && isImage) {
      const rm = document.createElement("button");
      rm.type = "button";
      rm.className = "cp-conv-msg__att-remove";
      rm.setAttribute("data-att-id", String(att.id || ""));
      rm.setAttribute("aria-label", "Remove image");
      rm.textContent = "\xD7";
      li.appendChild(rm);
    }
    list.appendChild(li);
  }
  function htmlToEl(html) {
    const tpl = document.createElement("template");
    tpl.innerHTML = String(html || "").trim();
    return tpl.content.firstElementChild;
  }
  function refreshCardCopies(root, data) {
    const fresh = data && data.card_html ? htmlToEl(data.card_html) : null;
    const id = fresh ? fresh.getAttribute("data-card-id") : "";
    if (!root || !id) {
      return;
    }
    const nodes = root.querySelectorAll(
      '.cp-conv-card[data-card-id="' + toInt(id, 0) + '"]'
    );
    let i;
    for (i = 0; i < nodes.length; i++) {
      const copy = htmlToEl(
        nodes[i].classList.contains("is-reminder") && data.reminder_html ? data.reminder_html : data.card_html
      );
      if (copy && nodes[i].parentNode) {
        nodes[i].parentNode.replaceChild(copy, nodes[i]);
      }
    }
  }
  function buildContextBtn(ctx) {
    const blurb = String(
      ctx && (ctx.activity_blurb || ctx.activity) || ""
    );
    if (!blurb) {
      return null;
    }
    const btn = document.createElement("button");
    btn.type = "button";
    btn.className = "cp-conv-msg__ctx";
    btn.setAttribute("data-cp-conv-ctx", "1");
    btn.setAttribute("aria-expanded", "false");
    btn.setAttribute("aria-label", "Where they sent this from");
    btn.setAttribute("data-blurb", blurb);
    btn.setAttribute(
      "data-page",
      String(ctx && ctx.activity_page || "")
    );
    btn.setAttribute(
      "data-label",
      String(ctx && (ctx.activity_label || ctx.title) || "")
    );
    btn.setAttribute("data-url", String(ctx && ctx.url || ""));
    btn.innerHTML = '<svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.4 12S6.2 6.2 12 6.2 21.6 12 21.6 12 17.8 17.8 12 17.8 2.4 12 2.4 12Z"/><circle cx="12" cy="12" r="2.35"/></svg>';
    return btn;
  }
  function buildLogRowEl(msg, type, seq) {
    const row = document.createElement("article");
    row.className = "cp-conv-msg cp-conv-msg--" + type + " cp-conv-msg--kind-event message-system cp-conv-msg--log";
    row.setAttribute("data-seq", String(seq));
    row.setAttribute("data-kind", "event");
    row.setAttribute("data-author-type", type);
    const line = htmlToEl(msg.log_html);
    if (line) {
      row.appendChild(line);
    }
    return row;
  }
  function buildMessageEl(msg, prevEl) {
    const kind = String(msg && msg.kind || "message");
    const type = String(msg && msg.author_type || "unknown");
    const seq = toInt(msg && msg.seq, 0);
    if (kind === "event" && msg && msg.log_html) {
      return buildLogRowEl(msg, type, seq);
    }
    const article = document.createElement("article");
    let role = " message-human";
    if (kind === "note") {
      role = " cp-conv-msg--note message-note";
    } else if (kind === "action_card" || kind === "nudge") {
      role = " message-card";
    } else if (type === "system" || type === "automation") {
      role = " message-system";
    }
    article.className = "cp-conv-msg cp-conv-msg--" + type + " cp-conv-msg--kind-" + kind + role;
    const prevType = prevEl && prevEl.getAttribute ? String(prevEl.getAttribute("data-author-type") || "") : "";
    const prevKind = prevEl && prevEl.getAttribute ? String(prevEl.getAttribute("data-kind") || "") : "";
    if (prevEl && prevType === type && prevKind === kind && kind !== "action_card" && kind !== "nudge" && kind !== "note") {
      article.className += " cp-conv-msg--cont";
    }
    article.setAttribute("data-seq", String(seq));
    article.setAttribute("data-kind", kind);
    article.setAttribute("data-author-type", type);
    const header = document.createElement("header");
    header.className = "cp-conv-msg__meta";
    const authorName = String(
      msg && msg.author_label || (type === "staff" ? cw("staff", "Staff") : type === "client" ? cw("client", "Client") : cw("system", "System"))
    );
    if (type !== "system" && type !== "automation") {
      header.appendChild(buildMessageAvatar(authorName, msg));
    }
    const author = document.createElement("span");
    author.className = "cp-conv-msg__author";
    author.textContent = authorName;
    header.appendChild(author);
    const time = document.createElement("time");
    time.className = "cp-conv-msg__time";
    time.setAttribute(
      "datetime",
      String(msg && msg.created_at || "")
    );
    time.textContent = msg && msg.time_label || formatTime(msg && msg.created_at);
    header.appendChild(time);
    const ctx = msg && msg.ctx || {};
    if (isStaffThread() && type === "client" && (ctx.activity_blurb || ctx.activity)) {
      const ctxBtn = buildContextBtn(ctx);
      if (ctxBtn) {
        header.appendChild(ctxBtn);
      }
    }
    if (kind === "note") {
      const flag = document.createElement("span");
      flag.className = "cp-conv-msg__note-flag";
      flag.textContent = cw(
        "noteFlag",
        "Internal note, not visible to the client"
      );
      header.appendChild(flag);
    }
    article.appendChild(header);
    const ctxType = String(ctx.object_type || "");
    const ctxId = String(ctx.object_id || 0);
    let ctxKey = String(ctx.activity_key || "");
    if (!ctxKey && (ctxType || ctx.route || ctx.activity)) {
      ctxKey = ctxType + "|" + ctxId + "|" + String(ctx.route || "");
    }
    if (ctxType) {
      article.setAttribute("data-ctx-type", ctxType);
      article.setAttribute("data-ctx-id", ctxId);
    }
    if (ctxKey) {
      article.setAttribute("data-ctx-key", ctxKey);
    }
    article.setAttribute("data-author-type", type);
    const atts = msg && msg.attachments;
    if (kind === "action_card" || kind === "nudge") {
      const cardBody = document.createElement("div");
      cardBody.className = "cp-conv-msg__card";
      const cardEl = htmlToEl(msg && msg.card_html);
      if (cardEl) {
        cardBody.appendChild(cardEl);
      }
      article.appendChild(cardBody);
    } else {
      if (atts && atts.length) {
        const ul = document.createElement("ul");
        ul.className = "cp-conv-msg__attachments attachment";
        let i;
        for (i = 0; i < atts.length; i++) {
          appendAttachment(ul, atts[i]);
        }
        article.appendChild(ul);
      }
      const text = String(msg && msg.body_text || "");
      if (text) {
        const body = document.createElement("div");
        body.className = "cp-conv-msg__body";
        const textEl = document.createElement("div");
        textEl.className = "cp-conv-msg__text";
        textEl.textContent = text;
        body.appendChild(textEl);
        article.appendChild(body);
      }
    }
    return article;
  }
  function bindStaffThread(root) {
    if (window.MankaiConvThreadPops) {
      window.MankaiConvThreadPops.bind();
    }
    root = root || document.querySelector("[data-cp-conv-thread]");
    if (!root) {
      return null;
    }
    const log = root.querySelector("#cp-conv-thread-log") || root;
    const form = document.getElementById("cp-conv-reply");
    const input = document.getElementById("cp-conv-reply-body");
    const err = document.getElementById("cp-conv-reply-error");
    const since = toInt(root.getAttribute("data-since-seq"), 0);
    const seen = {};
    const persistOn = root.getAttribute("data-cp-conv-persist") === "1";
    const persistId = toInt(
      root.getAttribute("data-conversation-id"),
      0
    );
    const persistKey = persistOn && persistId ? persistKeyFor(persistId) : "";
    const persistData = persistKey ? persistRead(persistKey) : {};
    let lastReadSeq = Math.max(
      toInt(root.getAttribute("data-last-read-seq"), 0),
      toInt(persistData.lastReadSeq, 0)
    );
    let retryUuid = persistData.clientMsgUuid ? String(persistData.clientMsgUuid) : "";
    let dividerPlaced = !!(log && log.querySelector(".cp-conv-unread-divider"));
    function markSeen(el) {
      const seq = toInt(
        el && el.getAttribute && el.getAttribute("data-seq"),
        0
      );
      if (seq) {
        seen[seq] = true;
      }
      return seq;
    }
    const existing = log.querySelectorAll(".cp-conv-msg");
    let i;
    let high = since;
    for (i = 0; i < existing.length; i++) {
      const seq = markSeen(existing[i]);
      if (seq > high) {
        high = seq;
      }
    }
    function emptyNote() {
      const empty = log.querySelector(".cp-conv-thread__empty");
      if (empty) {
        empty.parentNode.removeChild(empty);
      }
    }
    let announcedSeq = 0;
    function announceOnce(msg) {
      const live = document.getElementById("cp-conv-live");
      const seq = toInt(msg && msg.seq, 0);
      if (!live || !seq || seq === announcedSeq) {
        return;
      }
      announcedSeq = seq;
      const who = String(msg && msg.author_label || "");
      const text = String(msg && msg.body_text || "").replace(/\s+/g, " ").slice(0, 160);
      live.textContent = who ? who + ": " + text : text;
    }
    function addMessages(rows, poller2) {
      if (!rows || !rows.length) {
        return 0;
      }
      let max = 0;
      let n;
      for (n = 0; n < rows.length; n++) {
        const msg = rows[n];
        const seq = toInt(msg && msg.seq, 0);
        if (seq && seen[seq]) {
          continue;
        }
        if (seq) {
          seen[seq] = true;
        }
        emptyNote();
        if (!dividerPlaced && seq && seq > lastReadSeq && (persistOn || root.hasAttribute("data-last-read-seq"))) {
          const div = document.createElement("div");
          div.className = "cp-conv-unread-divider unread-divider";
          div.setAttribute("role", "separator");
          const span = document.createElement("span");
          span.textContent = "New messages";
          div.appendChild(span);
          log.appendChild(div);
          dividerPlaced = true;
        }
        const existingMsgs = log.querySelectorAll(".cp-conv-msg");
        const lastMsg = existingMsgs.length ? existingMsgs[existingMsgs.length - 1] : null;
        log.appendChild(buildMessageEl(msg, lastMsg));
        announceOnce(msg);
        if (seq > max) {
          max = seq;
        }
      }
      if (max && poller2) {
        poller2.rendered(max);
      }
      if (max && persistKey) {
        lastReadSeq = Math.max(lastReadSeq, max);
        persistMerge(persistKey, { lastReadSeq });
      }
      if (max) {
        log.scrollTop = log.scrollHeight;
      }
      return max;
    }
    var poller = init({
      conversationId: toInt(
        root.getAttribute("data-conversation-id"),
        0
      ),
      csrf: root.getAttribute("data-csrf") || "",
      sinceSeq: high,
      root,
      onMessages(rows) {
        addMessages(rows, poller);
      }
    });
    if (high) {
      poller.rendered(high);
    }
    if (form) {
      form.cpConvPoller = poller;
    }
    if (log) {
      log.cpConvPoller = poller;
    }
    if (log && isStaffThread() && log.getAttribute("data-cp-att-del") !== "1") {
      log.setAttribute("data-cp-att-del", "1");
      log.addEventListener("click", function(ev) {
        const btn = ev.target && ev.target.closest ? ev.target.closest(".cp-conv-msg__att-remove") : null;
        if (!btn || !log.contains(btn)) {
          return;
        }
        ev.preventDefault();
        ev.stopPropagation();
        const attId = toInt(btn.getAttribute("data-att-id"), 0);
        if (!attId || btn.disabled) {
          return;
        }
        if (!window.confirm(
          cw(
            "removeImage",
            "Remove this image? It will show as unavailable."
          )
        )) {
          return;
        }
        btn.disabled = true;
        poller.deleteAttachment(attId).then(function(pack) {
          const ok = pack && pack.res && pack.res.ok && pack.data && pack.data.ok;
          if (!ok) {
            btn.disabled = false;
            return;
          }
          const tiles = log.querySelectorAll(
            '.cp-conv-msg__attachment[data-att-id="' + String(attId) + '"]'
          );
          let t;
          for (t = 0; t < tiles.length; t++) {
            replaceAttachmentUnavailable(tiles[t], true);
          }
        });
      });
    }
    if (form && form.getAttribute("data-cp-poll-bound") === "1" || log && log.getAttribute("data-cp-poll-bound") === "1") {
      return poller;
    }
    if (form) {
      form.setAttribute("data-cp-poll-bound", "1");
    }
    if (log) {
      log.setAttribute("data-cp-poll-bound", "1");
    }
    if (form && input) {
      let showErr = function(msg) {
        if (err && (msg || !err.hidden)) {
          err.hidden = !msg;
          err.textContent = msg || "";
        }
      }, uploadingCount = function() {
        let n = 0;
        let k;
        for (k = 0; k < pending.length; k++) {
          if (pending[k] && pending[k].state === "uploading") {
            n++;
          }
        }
        return n;
      }, pendingIsImage = function(item) {
        const type = String(
          item && item.type || ""
        ).toLowerCase();
        if (type.indexOf("image/") === 0) {
          return true;
        }
        if (/^(jpg|jpeg|png|gif|webp)$/.test(type)) {
          return true;
        }
        const name = String(
          item && item.filename || ""
        ).toLowerCase();
        return /\.(jpe?g|png|gif|webp)$/.test(name);
      }, revokePendingPreview = function(item) {
        const url = item && item.previewUrl ? String(item.previewUrl) : "";
        if (url.indexOf("blob:") === 0 && window.URL && URL.revokeObjectURL) {
          URL.revokeObjectURL(url);
        }
      }, persistablePending = function() {
        return pending.filter(function(row) {
          return row && toInt(row.id, 0) > 0 && row.state !== "uploading";
        }).map(function(row) {
          return {
            id: toInt(row.id, 0),
            filename: String(row.filename || "file"),
            type: String(row.type || ""),
            size: toInt(row.size, 0),
            size_label: String(row.size_label || "")
          };
        });
      }, syncUploadChrome = function() {
        const busy = uploadingCount() > 0;
        form.classList.toggle("is-uploading", busy);
        form.setAttribute("aria-busy", busy ? "true" : "false");
        if (drop) {
          drop.classList.toggle("is-uploading", busy);
        }
      }, updateUploadProgress = function(localId, pct) {
        const li = pendingList ? pendingList.querySelector(
          '[data-upload-id="' + localId + '"]'
        ) : null;
        let k;
        for (k = 0; k < pending.length; k++) {
          if (pending[k] && pending[k].localId === localId) {
            pending[k].progress = pct < 0 ? pending[k].progress : pct;
            pending[k].indeterminate = pct < 0;
            break;
          }
        }
        if (!li) {
          return;
        }
        const pctEl = li.querySelector(".cp-conv-reply__pending-pct");
        if (pct < 0) {
          li.classList.add("is-indeterminate");
          if (pctEl) {
            pctEl.textContent = cw("uploading", "Uploading\u2026");
          }
          return;
        }
        li.classList.remove("is-indeterminate");
        const fill = li.querySelector(".cp-conv-reply__pending-fill");
        li.setAttribute("aria-valuenow", String(pct));
        if (fill) {
          fill.style.width = String(pct) + "%";
        }
        if (pctEl) {
          pctEl.textContent = pct >= 100 ? cw("finishing", "Finishing\u2026") : String(pct) + "%";
        }
      }, renderPending = function() {
        if (!pendingList) {
          return;
        }
        pendingList.innerHTML = "";
        pendingList.hidden = !pending.length;
        pendingList.setAttribute("aria-live", "polite");
        form.classList.toggle("has-pending", !!pending.length);
        let p;
        for (p = 0; p < pending.length; p++) {
          (function(item) {
            const uploading = item.state === "uploading";
            const isImage = pendingIsImage(item) && !!item.previewUrl;
            const li = document.createElement("li");
            li.className = "cp-conv-reply__pending-item" + (uploading ? " cp-conv-reply__pending-item--uploading" : "") + (isImage ? " cp-conv-reply__pending-item--image" : "");
            if (uploading) {
              li.setAttribute(
                "data-upload-id",
                String(item.localId || "")
              );
              li.setAttribute("role", "progressbar");
              li.setAttribute("aria-valuemin", "0");
              li.setAttribute("aria-valuemax", "100");
              if (item.indeterminate) {
                li.classList.add("is-indeterminate");
              } else {
                li.setAttribute(
                  "aria-valuenow",
                  String(item.progress || 0)
                );
              }
              li.setAttribute(
                "aria-label",
                "Uploading " + String(item.filename || "file")
              );
            }
            if (isImage) {
              const shot = document.createElement("img");
              shot.className = "cp-conv-reply__pending-shot";
              shot.src = String(item.previewUrl);
              shot.alt = "";
              li.appendChild(shot);
            }
            const name = document.createElement("span");
            name.className = "cp-conv-reply__pending-name";
            name.textContent = item.filename;
            li.appendChild(name);
            if (uploading) {
              const pct = document.createElement("span");
              pct.className = "cp-conv-reply__pending-pct";
              pct.textContent = item.indeterminate ? cw("uploading", "Uploading\u2026") : (item.progress || 0) >= 100 ? cw("finishing", "Finishing\u2026") : String(item.progress || 0) + "%";
              li.appendChild(pct);
              const track = document.createElement("span");
              track.className = "cp-conv-reply__pending-bar";
              track.setAttribute("aria-hidden", "true");
              const fill = document.createElement("span");
              fill.className = "cp-conv-reply__pending-fill";
              fill.style.width = item.indeterminate ? "" : String(item.progress || 0) + "%";
              track.appendChild(fill);
              li.appendChild(track);
            } else {
              const meta = attachmentMeta(item);
              if (meta && !isImage) {
                const info = document.createElement("span");
                info.className = "cp-conv-reply__pending-meta";
                info.textContent = meta;
                li.appendChild(info);
              }
              const rm = document.createElement("button");
              rm.type = "button";
              rm.className = "cp-conv-reply__pending-remove";
              rm.textContent = isImage ? "\xD7" : cw("remove", "Remove");
              if (isImage) {
                rm.setAttribute(
                  "aria-label",
                  cw("remove", "Remove")
                );
              }
              rm.addEventListener("click", function() {
                showErr("");
                revokePendingPreview(item);
                pending = pending.filter(function(row) {
                  return row !== item && row.id !== item.id;
                });
                renderPending();
              });
              li.appendChild(rm);
            }
            pendingList.appendChild(li);
          })(pending[p]);
        }
        syncUploadChrome();
        if (persistKey) {
          persistMerge(persistKey, {
            pending: persistablePending()
          });
        }
      }, queueFiles = function(files) {
        const uploader = form.cpConvPoller || poller;
        if (!files || !files.length || !uploader.uploadFile) {
          return;
        }
        const list = Array.from(files);
        showErr("");
        list.forEach(function(file) {
          const localId = "up-" + String(++uploadSeq);
          let previewUrl = "";
          if (file && /^image\//.test(String(file.type || "")) && window.URL && URL.createObjectURL) {
            previewUrl = URL.createObjectURL(file);
          }
          const row = {
            localId,
            state: "uploading",
            filename: String(file && file.name || "file"),
            type: String(file && file.type || ""),
            previewUrl,
            progress: 0,
            indeterminate: false,
            id: 0
          };
          pending.push(row);
          renderPending();
          if (persistKey && file && file.size && file.size <= 15e5 && typeof FileReader !== "undefined") {
            const reader = new FileReader();
            reader.onload = function() {
              const locals = persistRead(persistKey).localFiles || [];
              locals.push({
                name: file.name,
                type: file.type,
                size: file.size,
                dataUrl: String(reader.result || "")
              });
              persistMerge(persistKey, { localFiles: locals });
            };
            reader.readAsDataURL(file);
          }
          uploader.uploadFile(file, function(pct) {
            updateUploadProgress(localId, pct);
          }).then(
            function(got) {
              const data = got && got.data;
              const res = got && got.res;
              let keptPreview = "";
              pending = pending.filter(function(item) {
                if (item.localId === localId) {
                  keptPreview = item.previewUrl || "";
                  return false;
                }
                return true;
              });
              if (!res || !res.ok || !data || !data.id) {
                revokePendingPreview({
                  previewUrl: keptPreview
                });
                showErr(
                  restMessage(
                    data,
                    cw(
                      "attachFail",
                      "That file could not be attached."
                    )
                  )
                );
                renderPending();
                return;
              }
              pending.push({
                id: toInt(data.id, 0),
                state: "ready",
                filename: String(
                  data.filename || file.name || "file"
                ),
                type: String(
                  data.type || file && file.type || ""
                ),
                size: toInt(data.size, 0),
                size_label: String(data.size_label || ""),
                previewUrl: keptPreview
              });
              renderPending();
            },
            function() {
              pending = pending.filter(function(item) {
                if (item.localId === localId) {
                  revokePendingPreview(item);
                  return false;
                }
                return true;
              });
              renderPending();
              showErr(
                cw(
                  "attachFail",
                  "That file could not be attached."
                )
              );
            }
          );
        });
      };
      let pending = persistKey && persistData.pending && persistData.pending.length ? persistData.pending.slice() : [];
      if (persistData.draft) {
        input.value = String(persistData.draft);
      }
      input.addEventListener("input", function() {
        showErr("");
        if (persistKey) {
          persistMerge(persistKey, { draft: input.value });
        }
      });
      const drop = form.querySelector("[data-cp-conv-drop]");
      const fileInput = document.getElementById("cp-conv-reply-files");
      const pendingList = form.querySelector("[data-cp-conv-pending]");
      let uploadSeq = 0;
      if (pending.length) {
        renderPending();
      }
      if (fileInput) {
        fileInput.disabled = input.disabled;
        fileInput.addEventListener("change", function() {
          queueFiles(fileInput.files);
          fileInput.value = "";
        });
      }
      if (drop) {
        drop.addEventListener("dragover", function(ev) {
          ev.preventDefault();
          drop.classList.add("is-over");
        });
        drop.addEventListener("dragleave", function() {
          drop.classList.remove("is-over");
        });
        drop.addEventListener("drop", function(ev) {
          ev.preventDefault();
          drop.classList.remove("is-over");
          if (ev.dataTransfer && ev.dataTransfer.files) {
            queueFiles(ev.dataTransfer.files);
          }
        });
      }
      if (persistKey && persistData.localFiles && persistData.localFiles.length && poller.uploadFile) {
        const restored = [];
        let li;
        for (li = 0; li < persistData.localFiles.length; li++) {
          const row = persistData.localFiles[li];
          if (!row || !row.dataUrl) {
            continue;
          }
          try {
            const parts = String(row.dataUrl).split(",");
            const meta = parts[0] || "";
            const b64 = parts[1] || "";
            let mime = "application/octet-stream";
            const mm = meta.match(/data:([^;]+)/);
            if (mm) {
              mime = mm[1];
            }
            const bin = atob(b64);
            const arr = new Uint8Array(bin.length);
            var bi;
            for (bi = 0; bi < bin.length; bi++) {
              arr[bi] = bin.charCodeAt(bi);
            }
            restored.push(
              new File([arr], row.name || "file", {
                type: row.type || mime
              })
            );
          } catch (ignore) {
          }
        }
        persistMerge(persistKey, { localFiles: [] });
        if (restored.length) {
          queueFiles(restored);
        }
      }
      form.addEventListener("submit", function(ev) {
        const active = form.cpConvPoller || poller;
        if (!active || typeof active.send !== "function") {
          return;
        }
        ev.preventDefault();
        if (form.getAttribute("data-cp-conv-sending") === "1") {
          return;
        }
        const submitter = ev.submitter || form.ownerDocument.activeElement;
        let kind = "message";
        if (form.getAttribute && form.getAttribute("data-composer-mode") === "note") {
          kind = "note";
        } else if (submitter && submitter.getAttribute) {
          kind = submitter.getAttribute("data-cp-conv-kind") || "message";
        }
        const text = String(input.value || "").replace(
          /^\s+|\s+$/g,
          ""
        );
        const ids = pending.map(function(row) {
          return row.id;
        }).filter(function(id) {
          return id > 0;
        });
        if (!text && !ids.length) {
          return;
        }
        if (uploadingCount()) {
          showErr(
            cw(
              "waitUploads",
              "Please wait for the files to finish uploading."
            )
          );
          return;
        }
        showErr("");
        const buttons = form.querySelectorAll(
          'button[type="submit"]'
        );
        let b;
        for (b = 0; b < buttons.length; b++) {
          buttons[b].disabled = true;
        }
        if (!retryUuid) {
          retryUuid = uuid();
        }
        const fields = {
          body_text: text,
          client_msg_uuid: retryUuid,
          kind
        };
        if (persistKey) {
          persistMerge(persistKey, {
            clientMsgUuid: retryUuid,
            draft: text
          });
        }
        if (ids.length) {
          fields.attachments = ids.join(",");
        }
        form.setAttribute("data-cp-conv-sending", "1");
        active.send(fields).then(
          function(got) {
            form.removeAttribute("data-cp-conv-sending");
            for (b = 0; b < buttons.length; b++) {
              buttons[b].disabled = false;
            }
            const data = got && got.data;
            const res = got && got.res;
            if (!res || !res.ok || !data || !data.message || typeof data.message !== "object") {
              showErr(
                restMessage(
                  data,
                  cw(
                    "sendFail",
                    "Could not send that message. Please try again."
                  )
                )
              );
              return;
            }
            input.value = "";
            pending.forEach(revokePendingPreview);
            pending = [];
            retryUuid = "";
            renderPending();
            if (persistKey) {
              persistMerge(persistKey, {
                draft: "",
                pending: [],
                localFiles: [],
                clientMsgUuid: ""
              });
            }
            addMessages([data.message], active);
            if (typeof active.poke === "function") {
              active.poke();
            }
          },
          function() {
            form.removeAttribute("data-cp-conv-sending");
            for (b = 0; b < buttons.length; b++) {
              buttons[b].disabled = false;
            }
            showErr(
              cw(
                "sendFail",
                "Could not send that message. Please try again."
              )
            );
          }
        );
      });
    }
    if (log) {
      log.addEventListener("click", function(ev) {
        const active = log.cpConvPoller || poller;
        const nudgeBtn = ev.target && ev.target.closest ? ev.target.closest("[data-cp-conv-card-nudge]") : null;
        if (nudgeBtn && active && active.nudgeCard) {
          ev.preventDefault();
          const nudgeId = toInt(
            nudgeBtn.getAttribute("data-cp-conv-card-nudge"),
            0
          );
          if (!nudgeId) {
            return;
          }
          nudgeBtn.disabled = true;
          active.nudgeCard(nudgeId).then(
            function(got) {
              nudgeBtn.disabled = false;
              if (typeof active.poke === "function") {
                active.poke();
              }
              if (!got || !got.data || !got.data.ok) {
                nudgeBtn.disabled = true;
                const why = got && got.data && (got.data.message || got.data.reason) ? String(
                  got.data.message || got.data.reason
                ) : "A reminder was sent recently. Try again later.";
                nudgeBtn.title = why;
                return;
              }
              refreshCardCopies(log, got.data);
            },
            function() {
              nudgeBtn.disabled = false;
            }
          );
          return;
        }
        const lifeBtn = ev.target && ev.target.closest ? ev.target.closest(
          "[data-cp-conv-card-complete], [data-cp-conv-card-cancel]"
        ) : null;
        if (lifeBtn && active) {
          ev.preventDefault();
          ev.stopPropagation();
          const lifeAction = lifeBtn.getAttribute(
            "data-cp-conv-card-cancel"
          ) ? "cancel" : "complete";
          const lifeId = toInt(
            lifeBtn.getAttribute(
              lifeAction === "cancel" ? "data-cp-conv-card-cancel" : "data-cp-conv-card-complete"
            ),
            0
          );
          const lifeFn = lifeAction === "cancel" ? active.cancelCard : active.completeCard;
          if (!lifeId || typeof lifeFn !== "function") {
            return;
          }
          lifeBtn.disabled = true;
          lifeFn(lifeId).then(
            function(got) {
              lifeBtn.disabled = false;
              if (typeof active.poke === "function") {
                active.poke();
              }
              if (!got || !got.data || !got.data.ok) {
                lifeBtn.title = got && got.data && (got.data.message || got.data.reason) ? String(
                  got.data.message || got.data.reason
                ) : cw(
                  "taskFail",
                  "Could not update that task."
                );
                return;
              }
              refreshCardCopies(log, got.data);
            },
            function() {
              lifeBtn.disabled = false;
            }
          );
          return;
        }
        const btn = ev.target && ev.target.closest ? ev.target.closest("[data-cp-conv-card-act]") : null;
        if (!btn || !active || !active.actCard) {
          return;
        }
        ev.preventDefault();
        const cardId = toInt(
          btn.getAttribute("data-cp-conv-card-act"),
          0
        );
        if (!cardId) {
          return;
        }
        btn.disabled = true;
        active.actCard(cardId).then(
          function(got) {
            btn.disabled = false;
            const data = got && got.data;
            if (data && data.redirect) {
              window.location.href = String(data.redirect);
              return;
            }
            refreshCardCopies(log, data);
            if (typeof active.poke === "function") {
              active.poke();
            }
          },
          function() {
            btn.disabled = false;
          }
        );
      });
      if (persistKey && typeof persistData.scroll === "number") {
        log.scrollTop = persistData.scroll;
      } else {
        log.scrollTop = log.scrollHeight;
      }
      log.addEventListener("scroll", function() {
        if (persistKey) {
          persistMerge(persistKey, { scroll: log.scrollTop });
        }
      });
    }
    return poller;
  }
  function autoBind() {
    const root = document.querySelector("[data-cp-conv-thread]");
    if (!root) {
      return;
    }
    if (root.getAttribute("data-cp-conv-poll") === "manual") {
      return;
    }
    bindStaffThread(root);
  }
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", autoBind);
  } else {
    autoBind();
  }
  function delayForState(state) {
    state = state || {};
    if (state.errorBackoff) {
      return state.errorBackoff;
    }
    if (state.hidden) {
      return HIDDEN_MS;
    }
    const calm = window.mankaiConvCalm ? window.mankaiConvCalm.ms() : 0;
    return calm || (state.active ? FAST_MS : IDLE_MS);
  }
  function presenceFromClient(state) {
    state = state || {};
    if (state.hidden) {
      return "";
    }
    if (state.active) {
      return "active";
    }
    return "visible";
  }
  function releaseGlobals() {
    if (window.MankaiConvThreadPops) {
      window.MankaiConvThreadPops.release();
    }
  }
  window.mankaiConversationPoller = {
    init,
    bindStaffThread,
    releaseGlobals,
    refreshTokens(tokens) {
      Object.keys(running).forEach(function(id) {
        running[id].refresh(tokens);
      });
    },
    // The staff change file moved (guided-chat-staff.js): every open thread asks now.
    pokeAll() {
      Object.keys(running).forEach((id) => running[id].poke());
    },
    persist: { key: persistKeyFor, read: persistRead, merge: persistMerge },
    intervals: { FAST_MS, IDLE_MS, HIDDEN_MS, ACTIVITY_MS, HEARTBEAT_MS },
    delayForState,
    presenceFromClient
  };
})();
