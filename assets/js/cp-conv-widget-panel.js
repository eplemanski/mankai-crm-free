(function() {
  "use strict";
  const FAST_MS = 3e3;
  const IDLE_MS = 1e4;
  const HIDDEN_MS = 6e4;
  const BACKOFF_MAX_MS = 3e5;
  const ACTIVITY_MS = 6e4;
  let api = null;
  let root = null;
  let state = "closed";
  let conversationId = 0;
  let lastSeq = 0;
  let csrf = "";
  let visitorState = "anonymous";
  let pendingEmail = "";
  let convStatus = "open";
  let csatState = "none";
  let csatScore = 0;
  let csatComment = "";
  let csatSending = false;
  let csatDone = false;
  let awayActive = false;
  let awayMessage = "";
  let unread = 0;
  const identity = { dismissed: false, submitted: false, open: false };
  let idLoading = false;
  let sending = false;
  let lastUuid = "";
  let lastBody = "";
  let pollTimer = null;
  let errorBackoff = 0;
  let lastActivity = 0;
  let messages = [];
  let opening = false;
  let liveText = "";
  let cssReady = Promise.resolve();
  let wanted = false;
  const MARK = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 2.5c.5 4.6 2.9 7 7.5 7.5-4.6.5-7 2.9-7.5 7.5-.5-4.6-2.9-7-7.5-7.5 4.6-.5 7-2.9 7.5-7.5Z"/><path fill="currentColor" d="M18.5 15.5c.2 1.8 1.2 2.8 3 3-1.8.2-2.8 1.2-3 3-.2-1.8-1.2-2.8-3-3 1.8-.2 2.8-1.2 3-3Z"/></svg>';
  function cfg() {
    return api && api.cfg || window.mankaiConvWidget || {};
  }
  function S(key) {
    const strings = cfg().strings || {};
    return strings[key] || key;
  }
  function prefersReduced() {
    return typeof window.matchMedia === "function" && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  }
  function hiddenNow() {
    return typeof document.hidden !== "undefined" && !!document.hidden;
  }
  function onlineNow() {
    return typeof navigator.onLine === "undefined" || navigator.onLine;
  }
  function uuid() {
    if (window.crypto && crypto.randomUUID) {
      return crypto.randomUUID();
    }
    return "xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx".replace(
      /[xy]/g,
      function(c) {
        const r = Math.floor(Math.random() * 16);
        return (c === "x" ? r : 8 + r % 4).toString(16);
      }
    );
  }
  function joinUrl(path, query) {
    const rootUrl = String(cfg().restRoot || "").replace(/\/+$/, "");
    let url = rootUrl + "/" + String(path || "").replace(/^\/+/, "");
    if (query) {
      url += (url.indexOf("?") === -1 ? "?" : "&") + query;
    }
    return url;
  }
  function storeGet(key) {
    try {
      return sessionStorage.getItem("mankai_conv_" + key);
    } catch (e) {
      return null;
    }
  }
  function storeSet(key, val) {
    try {
      if (val === null) {
        sessionStorage.removeItem("mankai_conv_" + key);
      } else {
        sessionStorage.setItem("mankai_conv_" + key, val);
      }
    } catch (e) {
    }
  }
  function panelStyles() {
    const shared = (window.mankaiConvWidget || {}).componentCss || "";
    const href = String(cfg().panelCss || "");
    return "<style>" + shared + "</style>" + (href ? '<link rel="stylesheet" data-cp-panel-css href="' + escapeHtml(href) + '">' : "");
  }
  function watchStyles() {
    const link = api.shadow.querySelector("[data-cp-panel-css]");
    cssReady = link ? new Promise(function(resolve) {
      link.addEventListener("load", resolve);
      link.addEventListener("error", resolve);
      window.setTimeout(resolve, 4e3);
    }) : Promise.resolve();
  }
  function el(sel) {
    return root ? root.querySelector(sel) : null;
  }
  function announce(text) {
    const live = el("[data-cp-live]");
    if (!live || text === liveText) {
      return;
    }
    liveText = text;
    live.textContent = text;
  }
  function setState(next) {
    state = next;
    if (root) {
      root.setAttribute("data-state", next);
    }
  }
  function applyKeyboardInset() {
    const panel = el(".cp-conv-panel");
    if (!panel || !window.visualViewport) {
      return;
    }
    const vv = window.visualViewport;
    panel.style.setProperty(
      "--cp-conv-vvh",
      Math.round(vv.height) + "px"
    );
    if (window.innerWidth <= 640) {
      panel.style.bottom = Math.max(0, window.innerHeight - vv.height - vv.offsetTop) + "px";
    } else {
      panel.style.bottom = "";
    }
  }
  function renderMessages() {
    const body = el("[data-cp-messages]");
    if (!body) {
      return;
    }
    paintStatus();
    if (!messages.length && !conversationId) {
      body.innerHTML = '<div class="empty-state">' + escapeHtml(S("empty")) + "</div>";
      return;
    }
    api.paintPerson?.(root, messages, studioName());
    let prevAuthor = "";
    body.innerHTML = messages.map(function(m) {
      const who = ["client", "assistant", "system"].indexOf(
        m.author_type
      ) === -1 ? "staff" : m.author_type;
      if (who === "system") {
        prevAuthor = "";
        return '<p class="msg-event">' + escapeHtml(m.body_text) + "</p>";
      }
      let head = "";
      if (who !== "client") {
        const authorName = m.author_name || studioName();
        const authorKey = who + "|" + authorName + "|" + (m.author_avatar || "");
        if (authorKey !== prevAuthor) {
          head = who === "assistant" ? assistantHeadHtml(authorName) : staffHeadHtml(authorName, m.author_avatar);
        }
        prevAuthor = authorKey;
      } else {
        prevAuthor = "";
      }
      const files = attachmentsHtml(m.attachments);
      const text = m.body_text ? '<span class="message-text">' + escapeHtml(m.body_text) + "</span>" : "";
      return head + '<div class="message-human' + (files ? " has-files" : "") + '" data-author="' + who + '">' + text + files + "</div>";
    }).join("");
    const pane = el(".cp-conv-panel__body");
    pane.scrollTop = pane.scrollHeight;
    el("[data-cp-greeting]").hidden = true;
  }
  function escapeHtml(s) {
    return String(s || "").replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");
  }
  function idPart() {
    const part = (window.mankaiConvWidgetParts || {}).identity;
    if (!part && !idLoading && cfg().identityUrl) {
      idLoading = true;
      const s = document.createElement("script");
      s.src = String(cfg().identityUrl);
      s.async = true;
      s.onload = paintChrome;
      document.head.appendChild(s);
    }
    return part || null;
  }
  function idHost() {
    return {
      S,
      esc: escapeHtml,
      el,
      request,
      announce,
      applyMeta,
      setState,
      storeSet,
      focusComposer,
      identity,
      paint: paintChrome,
      reload() {
        stopPoll();
        messages = [];
        lastSeq = 0;
        bootstrapOnce();
      },
      state: () => ({
        visitorState,
        pendingEmail,
        conversationId,
        convStatus,
        csrf,
        hasMessages: messages.length > 0
      })
    };
  }
  function identityHtml() {
    const part = conversationId && messages.length ? idPart() : null;
    return part ? part.html(idHost()) : "";
  }
  function awayHtml() {
    if (!awayActive || !awayMessage || convStatus && convStatus !== "open") {
      return "";
    }
    return '<div class="cp-conv-banner" data-kind="away">' + escapeHtml(awayMessage) + "</div>";
  }
  function csatHtml() {
    if (csatDone) {
      return '<div class="message-system" data-cp-csat-done>' + escapeHtml(S("csatThanks")) + "</div>";
    }
    if (csatState !== "needed") {
      return "";
    }
    let html = '<div class="cp-conv-csat" data-cp-csat><h3>' + escapeHtml(S("csatTitle")) + "</h3><p>" + escapeHtml(S("csatHint")) + '</p><div class="cp-conv-csat__scores">';
    for (let n = 1; n <= 5; n++) {
      html += '<button type="button" class="cp-conv-csat__score" data-cp-csat-score="' + n + '" aria-pressed="' + (csatScore === n ? "true" : "false") + '" aria-label="' + escapeHtml(
        String(S("csatScore")).replace("%d", String(n))
      ) + '">' + n + "</button>";
    }
    html += '</div><textarea class="cp-conv-csat__note" data-cp-csat-note rows="2" placeholder="' + escapeHtml(S("csatComment")) + '"></textarea><button type="button" class="cp-conv-id__btn" data-cp-csat-send' + (csatScore && !csatSending ? "" : " disabled") + ">" + escapeHtml(S(csatSending ? "sending" : "csatSubmit")) + "</button></div>";
    return html;
  }
  function bannerHtml() {
    if (state === "opening" || state === "sending") {
      return '<div class="loading-state">' + escapeHtml(S("sending")) + "</div>";
    }
    if (!onlineNow() && sending) {
      return '<div class="cp-conv-banner" data-kind="offline">' + escapeHtml(S("reconnecting")) + "</div>";
    }
    if (!onlineNow()) {
      return '<div class="offline-state">' + escapeHtml(S("offline")) + "</div>";
    }
    if (state === "rate-limited") {
      return '<div class="cp-conv-banner" data-kind="error">' + escapeHtml(S("rateLimited")) + "</div>";
    }
    if (state === "chat-limit") {
      return '<div class="cp-conv-banner" data-kind="error">' + escapeHtml(S("chatLimit")) + "</div>";
    }
    if (state === "expired-link") {
      return '<div class="expired-link" data-kind="error">' + escapeHtml(S("expired")) + "</div>";
    }
    if (convStatus && convStatus !== "open") {
      return '<div class="cp-conv-banner closed-conversation">' + escapeHtml(
        S(convStatus === "archived" ? "chatEnded" : "closed")
      ) + "</div>";
    }
    if (state === "failed-send") {
      return '<div class="cp-conv-banner failed-send-retry" data-kind="error">' + escapeHtml(S("failed")) + ' <button type="button" class="cp-conv-id__btn" data-cp-retry>' + escapeHtml(S("retry")) + "</button></div>";
    }
    if (visitorState === "verified") {
      return '<div class="message-system">' + escapeHtml(S("verified")) + "</div>";
    }
    if (state === "staff-typing") {
      return '<div class="message-system" data-cp-typing>' + escapeHtml(S("staffTyping")) + "</div>";
    }
    return "";
  }
  function paintChrome() {
    const slot = el("[data-cp-chrome]");
    if (!slot) {
      return;
    }
    slot.innerHTML = bannerHtml() + awayHtml() + csatHtml();
    el("[data-cp-chrome-after]").innerHTML = identityHtml();
    bindChrome();
    paintStatus();
  }
  function bindChrome() {
    const retry = el("[data-cp-retry]");
    const part = (window.mankaiConvWidgetParts || {}).identity;
    if (part) {
      part.bind(idHost());
    }
    if (retry) {
      retry.addEventListener("click", function() {
        sendBody(lastBody, lastUuid);
      });
    }
    const note = el("[data-cp-csat-note]");
    if (note) {
      note.value = csatComment;
      note.addEventListener("input", function() {
        csatComment = note.value;
      });
    }
    const scores = root ? root.querySelectorAll("[data-cp-csat-score]") : [];
    for (let i = 0; i < scores.length; i++) {
      scores[i].addEventListener("click", function(ev) {
        csatScore = parseInt(
          ev.currentTarget.getAttribute("data-cp-csat-score"),
          10
        ) || 0;
        paintChrome();
      });
    }
    const send = el("[data-cp-csat-send]");
    if (send) {
      send.addEventListener("click", submitCsat);
    }
  }
  function submitCsat() {
    if (csatSending || !csatScore) {
      return;
    }
    csatSending = true;
    paintChrome();
    request("POST", "public/conversation/csat", {
      score: csatScore,
      comment: csatComment,
      csrf
    }).then(function(res) {
      csatSending = false;
      if (res.ok && res.data && res.data.ok) {
        csatDone = true;
        csatState = "done";
        applyMeta(res.data);
        announce(S("csatThanks"));
      } else {
        announce(S("csatFailed"));
      }
      paintChrome();
    });
  }
  function request(method, path, body) {
    const opts = {
      method,
      credentials: "same-origin",
      headers: cfg().restNonce ? { Accept: "application/json", "X-WP-Nonce": cfg().restNonce } : { Accept: "application/json" }
    };
    if (body) {
      opts.headers["Content-Type"] = "application/json";
      opts.body = JSON.stringify(body);
    }
    const url = joinUrl(...String(path).split("?"));
    return fetch(url, opts).then(function(res) {
      return res.json().then(function(data) {
        return { ok: res.ok, status: res.status, data: data || {} };
      });
    });
  }
  function applyMeta(data) {
    if (!data) {
      return;
    }
    if (data.conversation_id) {
      conversationId = parseInt(data.conversation_id, 10) || conversationId;
    }
    if (typeof data.last_seq !== "undefined") {
      lastSeq = parseInt(data.last_seq, 10) || lastSeq;
    }
    if (data.csrf) {
      csrf = String(data.csrf);
    }
    if (data.visitor_state) {
      visitorState = String(data.visitor_state);
      pendingEmail = data.pending_email ? String(data.pending_email) : "";
    }
    if (data.status) {
      convStatus = String(data.status);
    }
    if (data.csat_state) {
      csatState = String(data.csat_state);
      if (csatState === "done") {
        csatScore = 0;
      }
    }
  }
  function ingestRows(rows) {
    if (!rows || !rows.length) {
      return 0;
    }
    let added = 0;
    const seen = {};
    messages.forEach(function(m) {
      seen[String(m.id || m.client_msg_uuid)] = true;
    });
    rows.forEach(function(row) {
      const key = String(row.id || row.client_msg_uuid);
      if (seen[key]) {
        return;
      }
      messages.push(row);
      seen[key] = true;
      added += 1;
      if (parseInt(row.seq, 10) > lastSeq) {
        lastSeq = parseInt(row.seq, 10);
      }
      if (row.author_type !== "client") {
        unread += 1;
        announce(row.body_text || S("launcher"));
      }
    });
    if (api && api.setUnread) {
      api.setUnread(unread);
    }
    return added;
  }
  function attachmentsHtml(list) {
    if (!list || !list.length) {
      return "";
    }
    return '<div class="msg-files">' + list.map(function(a) {
      if (a.unavailable || !a.url && !a.preview_url) {
        return '<span class="msg-file is-gone">' + escapeHtml(S("fileUnavailable")) + "</span>";
      }
      const name = escapeHtml(a.filename || "file");
      if (a.is_image && a.preview_url) {
        return '<a class="msg-shot" href="' + escapeHtml(a.preview_url) + '" target="_blank" rel="noopener"><img src="' + escapeHtml(a.preview_url) + '" alt="' + name + '" loading="lazy"></a>';
      }
      const badge = String(a.type || "file").toUpperCase().slice(0, 4);
      return '<a class="msg-file" href="' + escapeHtml(a.url) + '" download><span class="msg-file__badge">' + escapeHtml(badge) + '</span><span class="msg-file__meta"><b>' + name + "</b>" + (a.size_label ? "<small>" + escapeHtml(a.size_label) + "</small>" : "") + "</span></a>";
    }).join("") + "</div>";
  }
  function staffHeadHtml(name, avatar) {
    const label = String(name || "").trim();
    const face = avatar ? '<img class="msg-author__img" src="' + escapeHtml(avatar) + '" alt="">' : '<span class="msg-author__initial">' + escapeHtml((label.charAt(0) || "?").toUpperCase()) + "</span>";
    return '<div class="msg-author"><span class="msg-author__av" aria-hidden="true">' + face + '</span><span class="msg-author__name">' + escapeHtml(label) + "</span></div>";
  }
  function assistantHeadHtml(name) {
    const me = api && api.assistant || {};
    const face = me.photo ? '<img class="msg-author__img" src="' + escapeHtml(me.photo) + '" alt="">' : MARK;
    return '<div class="msg-author is-assistant"><span class="msg-author__av" aria-hidden="true">' + face + '</span><span class="msg-author__name">' + escapeHtml(me.name || name) + "</span></div>";
  }
  let attsFetchedAt = 0;
  function refreshAttachments() {
    attsFetchedAt = Date.now();
    if (!conversationId) {
      return;
    }
    request("GET", "public/conversation/messages?since_seq=0").then(
      function(res) {
        if (!res.ok || !res.data || !res.data.messages) {
          return;
        }
        const fresh = {};
        res.data.messages.forEach(function(row) {
          if (row && row.attachments) {
            fresh[String(row.id)] = row.attachments;
          }
        });
        let changed = false;
        messages.forEach(function(m) {
          if (fresh[String(m.id)]) {
            m.attachments = fresh[String(m.id)];
            changed = true;
          }
        });
        if (changed) {
          renderMessages();
        }
      }
    );
  }
  function maybeRefreshAttachments() {
    if (!attsFetchedAt) {
      attsFetchedAt = Date.now();
      return;
    }
    if (Date.now() - attsFetchedAt < 10 * 60 * 1e3) {
      return;
    }
    const hasFiles = messages.some(function(m) {
      return m.attachments && m.attachments.length;
    });
    if (hasFiles) {
      refreshAttachments();
    } else {
      attsFetchedAt = Date.now();
    }
  }
  function delayMs() {
    if (errorBackoff) {
      return errorBackoff;
    }
    if (hiddenNow()) {
      return HIDDEN_MS;
    }
    if (Date.now() - lastActivity < ACTIVITY_MS) {
      return FAST_MS;
    }
    return IDLE_MS;
  }
  function stopPoll() {
    if (pollTimer) {
      clearTimeout(pollTimer);
      pollTimer = null;
    }
  }
  function schedulePoll() {
    stopPoll();
    if (!conversationId) {
      return;
    }
    maybeRefreshAttachments();
    pollTimer = setTimeout(tick, delayMs());
  }
  function tick() {
    if (!conversationId) {
      return;
    }
    request("GET", "public/conversation/messages?since_seq=" + lastSeq).then(function(res) {
      errorBackoff = 0;
      if (res.status === 429) {
        setState("rate-limited");
        errorBackoff = Math.min(
          BACKOFF_MAX_MS,
          (errorBackoff || IDLE_MS) * 2 || 2e4
        );
        paintChrome();
        schedulePoll();
        return;
      }
      if (!res.ok) {
        throw new Error("poll");
      }
      applyMeta(res.data);
      if (ingestRows(res.data.messages)) {
        renderMessages();
        paintChrome();
      }
      if (convStatus && convStatus !== "open") {
        setState("closed-by-staff");
        paintChrome();
      }
      schedulePoll();
    }).catch(function() {
      errorBackoff = Math.min(
        BACKOFF_MAX_MS,
        errorBackoff ? errorBackoff * 2 : IDLE_MS
      );
      schedulePoll();
    });
  }
  function bootstrapOnce() {
    opening = true;
    setState("opening");
    return request("GET", "public/conversation/bootstrap").then(function(res) {
      opening = false;
      if (!res.ok) {
        if (res.status === 403) {
          setState("expired-link");
        }
        paintChrome();
        return;
      }
      applyMeta(res.data);
      awayActive = !!res.data.away;
      awayMessage = res.data.away_message ? String(res.data.away_message) : "";
      if (res.data.greeting && !messages.length) {
        const greet = el("[data-cp-greeting]");
        if (greet) {
          greet.textContent = res.data.greeting;
          greet.hidden = false;
        }
      }
      if (!conversationId) {
        setState("empty");
        renderMessages();
        paintChrome();
        return;
      }
      return request(
        "GET",
        "public/conversation/messages?since_seq=0"
      ).then(function(poll) {
        if (poll.ok) {
          applyMeta(poll.data);
          ingestRows(poll.data.messages);
        }
        unread = 0;
        if (api && api.setUnread) {
          api.setUnread(0);
        }
        setState(
          messages.length ? "anonymous-composing" : "empty"
        );
        renderMessages();
        paintChrome();
        schedulePoll();
      });
    }).catch(function() {
      opening = false;
      setState(onlineNow() ? "empty" : "offline");
      paintChrome();
    });
  }
  function sendBody(body, reuseUuid) {
    body = String(body || "").trim();
    if (!body || sending) {
      return;
    }
    if (convStatus && convStatus !== "open") {
      setState("closed-by-staff");
      paintChrome();
      const closedSend = el(".cp-conv-composer__send");
      const closedIn = el("[data-cp-input]");
      if (closedSend) {
        closedSend.disabled = true;
      }
      if (closedIn) {
        closedIn.disabled = true;
      }
      return;
    }
    lastBody = body;
    lastUuid = reuseUuid || lastUuid || uuid();
    storeSet("draft", "");
    storeSet("pending", JSON.stringify({ body, uuid: lastUuid }));
    if (!onlineNow()) {
      setState("offline");
      paintChrome();
      return;
    }
    sending = true;
    setState("sending");
    const input = el("[data-cp-input]");
    if (input) {
      input.value = "";
    }
    const honey = el('[name="cp_conv_hp"]') || el('[name="website"]');
    request("POST", "public/conversation/message", {
      body_text: body,
      client_msg_uuid: lastUuid,
      cp_conv_hp: honey ? honey.value : "",
      website: honey && honey.getAttribute("name") === "website" ? honey.value : "",
      csrf,
      ctx: {
        object_type: "page",
        title: document.title || "",
        path: typeof location !== "undefined" && location.pathname ? location.pathname : "",
        route: "page",
        surface: "widget"
      }
    }).then(function(res) {
      sending = false;
      if (res.status === 429) {
        setState(
          res.data && res.data.code === "cp_conv_rest_chat_limit" ? "chat-limit" : "rate-limited"
        );
        const keep = el("[data-cp-input]");
        if (keep && !keep.value) {
          keep.value = body;
        }
        paintChrome();
        return;
      }
      if (res.status === 409 && res.data) {
        storeSet("pending", null);
        applyMeta(res.data);
        setState("closed-by-staff");
        paintChrome();
        return;
      }
      if (!res.ok || !res.data || !res.data.ok) {
        setState("failed-send");
        const keepFail = el("[data-cp-input]");
        if (keepFail && !keepFail.value) {
          keepFail.value = body;
        }
        paintChrome();
        return;
      }
      applyMeta(res.data);
      const storedId = parseInt(res.data.conversation_id, 10) || conversationId;
      const storedMid = res.data.message && (res.data.message.id || res.data.message.message_id);
      if (!storedId || !storedMid) {
        setState("failed-send");
        const keepDecoy = el("[data-cp-input]");
        if (keepDecoy && !keepDecoy.value) {
          keepDecoy.value = body;
        }
        paintChrome();
        return;
      }
      if (res.data.message) {
        ingestRows([res.data.message]);
      }
      storeSet("pending", null);
      setState("sent");
      renderMessages();
      if (!identity.dismissed && visitorState === "anonymous") {
        setState("identity-prompt");
      } else {
        setState("anonymous-composing");
      }
      paintChrome();
      schedulePoll();
      setTimeout(function() {
        if (state === "sent") {
          setState("anonymous-composing");
        }
      }, 400);
    }).catch(function() {
      sending = false;
      setState("failed-send");
      paintChrome();
    });
  }
  function flushPending() {
    const raw = storeGet("pending");
    if (!raw) {
      return;
    }
    let pending;
    try {
      pending = JSON.parse(raw);
    } catch (e) {
      return;
    }
    if (pending && pending.body && pending.uuid) {
      setState("reconnecting");
      paintChrome();
      sendBody(pending.body, pending.uuid);
    }
  }
  function focusComposer() {
    const input = el("[data-cp-input]");
    if (input) {
      input.focus();
    }
  }
  function trapFocus(ev) {
    if (!root || root.hasAttribute("hidden")) {
      return;
    }
    if (ev.key === "Escape") {
      ev.preventDefault();
      close();
      return;
    }
    if (ev.key !== "Tab") {
      return;
    }
    const nodes = root.querySelectorAll(
      'button,input,textarea,a,[tabindex]:not([tabindex="-1"])'
    );
    const list = [];
    let i;
    for (i = 0; i < nodes.length; i++) {
      if (!nodes[i].disabled && nodes[i].offsetParent !== null) {
        list.push(nodes[i]);
      }
    }
    if (!list.length) {
      return;
    }
    const first = list[0];
    const last = list[list.length - 1];
    const active = api.shadow.activeElement;
    if (ev.shiftKey && active === first) {
      ev.preventDefault();
      last.focus();
    } else if (!ev.shiftKey && active === last) {
      ev.preventDefault();
      first.focus();
    }
  }
  function onDocKey(ev) {
    if (ev.key === "Escape" && root && !root.hasAttribute("hidden")) {
      ev.preventDefault();
      close();
    }
  }
  function onVisibility() {
    if (!conversationId) {
      return;
    }
    if (!hiddenNow()) {
      lastActivity = Date.now();
      schedulePoll();
    } else {
      schedulePoll();
    }
  }
  function onOnline() {
    if (onlineNow()) {
      setState("reconnecting");
      paintChrome();
      flushPending();
      if (conversationId) {
        schedulePoll();
      }
    } else {
      setState("offline");
      paintChrome();
      stopPoll();
    }
  }
  function bindComposer() {
    const form = el("[data-cp-composer]");
    const input = el("[data-cp-input]");
    if (!form || !input) {
      return;
    }
    input.value = storeGet("draft") || "";
    input.addEventListener("input", function() {
      storeSet("draft", input.value);
      lastActivity = Date.now();
      if (conversationId) {
        setState("anonymous-composing");
      }
    });
    form.addEventListener("submit", function(ev) {
      ev.preventDefault();
      sendBody(
        input.value,
        lastUuid && state === "failed-send" ? lastUuid : uuid()
      );
    });
  }
  function icon(d) {
    return '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + d + '"/></svg>';
  }
  function studioName() {
    return String(cfg().siteName || S("launcher") || "Messages");
  }
  function paintStatus() {
    const txt = el("[data-cp-status-text]");
    if (!txt) {
      return;
    }
    const dot = el("[data-cp-dot]");
    txt.textContent = awayActive ? S("statusAway") : S("statusOnline");
    if (dot) {
      dot.setAttribute("data-away", awayActive ? "1" : "0");
    }
    const mbtn = el("[data-cp-menubtn]");
    const hasChat = !!conversationId && messages.length > 0;
    if (mbtn) {
      mbtn.hidden = !hasChat;
      if (!hasChat) {
        toggleMenu(false);
      }
    }
    const dl = el("[data-cp-download]");
    const end = el("[data-cp-endchat]");
    if (dl) {
      dl.disabled = !conversationId;
    }
    if (end) {
      end.disabled = !conversationId || convStatus && convStatus !== "open";
    }
    const ended = !!conversationId && !!convStatus && convStatus !== "open";
    const form = el("[data-cp-composer]");
    const restart = el("[data-cp-restart]");
    if (form) {
      form.hidden = ended;
    }
    if (restart) {
      restart.hidden = !ended;
    }
  }
  function toggleMenu(force) {
    const menu = el("[data-cp-menu]");
    const mbtn = el("[data-cp-menubtn]");
    if (!menu || !mbtn) {
      return;
    }
    const show = typeof force === "boolean" ? force : menu.hidden;
    menu.hidden = !show;
    mbtn.setAttribute("aria-expanded", show ? "true" : "false");
  }
  function saveTextFile(name, text) {
    try {
      const blob = new Blob([text], {
        type: "text/plain;charset=utf-8"
      });
      const url = URL.createObjectURL(blob);
      const a = document.createElement("a");
      a.href = url;
      a.download = name;
      document.body.appendChild(a);
      a.click();
      document.body.removeChild(a);
      window.setTimeout(function() {
        URL.revokeObjectURL(url);
      }, 1e3);
      return true;
    } catch (e) {
      return false;
    }
  }
  let flashTimer = 0;
  function flash(text) {
    announce(text);
    const toast = el("[data-cp-toast]");
    if (!toast || !text) {
      return;
    }
    toast.textContent = text;
    toast.hidden = false;
    window.clearTimeout(flashTimer);
    flashTimer = window.setTimeout(function() {
      toast.hidden = true;
    }, 3200);
  }
  function downloadTranscript() {
    toggleMenu(false);
    if (!conversationId) {
      flash(S("transcriptEmpty"));
      return;
    }
    request("GET", "public/conversation/transcript").then(function(res) {
      if (!res.ok || !res.data || !res.data.ok) {
        flash(
          res.data && res.data.message || S("transcriptFailed")
        );
        return;
      }
      const ok = saveTextFile(
        String(res.data.filename || "conversation.txt"),
        String(res.data.body || "")
      );
      flash(ok ? S("transcriptReady") : S("transcriptFailed"));
    }).catch(function() {
      flash(S("transcriptFailed"));
    });
  }
  function endChat() {
    toggleMenu(false);
    if (!conversationId || convStatus && convStatus !== "open") {
      return;
    }
    request("POST", "public/conversation/close", { csrf }).then(
      function(res) {
        if (res.ok && res.data && res.data.ok) {
          applyMeta(res.data);
          setState("closed-by-staff");
          paintChrome();
        }
      }
    );
  }
  function startNewChat() {
    const btn = el("[data-cp-restart-btn]");
    if (btn) {
      btn.disabled = true;
    }
    request("POST", "public/conversation/new", { csrf }).then(function(res) {
      if (btn) {
        btn.disabled = false;
      }
      if (!res.ok || !res.data || !res.data.ok) {
        announce(S("failed"));
        return;
      }
      csatState = "none";
      csatScore = 0;
      csatComment = "";
      csatDone = false;
      if (!res.data.conversation_id) {
        conversationId = 0;
        lastSeq = 0;
        messages = [];
        convStatus = "open";
        csrf = "";
        identity.submitted = false;
        const greet = el("[data-cp-greeting]");
        if (greet) {
          greet.textContent = greet.textContent || String(cfg().greeting || "");
          greet.hidden = !greet.textContent;
        }
        setState("empty");
      } else {
        applyMeta(res.data);
        setState("anonymous-composing");
      }
      renderMessages();
      paintChrome();
      if (api && typeof api.resumeGuided === "function") {
        close(true);
        api.resumeGuided();
        return;
      }
      focusComposer();
    }).catch(function() {
      if (btn) {
        btn.disabled = false;
      }
      announce(S("failed"));
    });
  }
  function bindHeader() {
    const restartBtn = el("[data-cp-restart-btn]");
    if (restartBtn) {
      restartBtn.addEventListener("click", startNewChat);
    }
    const mbtn = el("[data-cp-menubtn]");
    const dl = el("[data-cp-download]");
    const end = el("[data-cp-endchat]");
    if (mbtn) {
      mbtn.addEventListener("click", function() {
        toggleMenu();
      });
    }
    if (dl) {
      dl.addEventListener("click", downloadTranscript);
    }
    if (end) {
      end.addEventListener("click", endChat);
    }
    const cancel = el("[data-cp-menuclose]");
    if (cancel) {
      cancel.addEventListener("click", function() {
        toggleMenu(false);
      });
    }
    const sheet = el("[data-cp-menu]");
    if (sheet) {
      sheet.addEventListener("click", function(ev) {
        if (ev.target === sheet) {
          toggleMenu(false);
        }
      });
    }
  }
  function mount(nextApi) {
    api = nextApi;
    if (!api || !api.shadow) {
      return;
    }
    identity.dismissed = storeGet("id_skip") === "1";
    const existing = api.shadow.querySelector(".cp-conv-panel");
    if (existing) {
      root = existing;
      return;
    }
    const wrap = document.createElement("div");
    wrap.innerHTML = panelStyles() + '<div class="cp-conv-panel" role="dialog" aria-modal="true" aria-labelledby="cp-conv-panel-title" hidden data-state="closed"><div class="cp-conv-panel__header"><span class="cp-conv-panel__av" data-cp-head-av aria-hidden="true" hidden></span><div class="cp-conv-panel__heading"><h2 class="cp-conv-panel__title" id="cp-conv-panel-title">' + escapeHtml(studioName()) + '</h2><p class="cp-conv-panel__sub" data-cp-status><span class="cp-conv-panel__dot" data-cp-dot aria-hidden="true"></span><span data-cp-status-text></span></p></div><button type="button" class="cp-conv-panel__menubtn" data-cp-menubtn aria-expanded="false" aria-haspopup="menu" aria-label="' + escapeHtml(S("menu")) + '">' + icon("M6 12h.01M12 12h.01M18 12h.01") + '</button><button type="button" class="cp-conv-panel__close" data-cp-close aria-label="' + escapeHtml(S("close")) + '">' + icon("M18 6 6 18M6 6l12 12") + '</button></div><div class="cp-conv-sheet" data-cp-menu hidden><div class="cp-conv-sheet__card" role="menu" aria-label="' + escapeHtml(S("menu")) + '"><h3 class="cp-conv-sheet__title">' + escapeHtml(S("menu")) + '</h3><div class="cp-conv-sheet__actions"><button type="button" class="cp-conv-sheet__item" role="menuitem" data-cp-download>' + icon("M12 3v11m0 0 4-4m-4 4-4-4M5 19h14") + escapeHtml(S("downloadTranscript")) + '</button><button type="button" class="cp-conv-sheet__item cp-conv-sheet__item--danger" role="menuitem" data-cp-endchat>' + icon("M18 6 6 18M6 6l12 12") + escapeHtml(S("endChat")) + '</button></div><button type="button" class="cp-conv-sheet__cancel" data-cp-menuclose>' + escapeHtml(S("cancel")) + '</button></div></div><div class="cp-conv-panel__body"><p class="message-system" data-cp-greeting hidden></p><div data-cp-chrome></div><div data-cp-messages></div><div data-cp-chrome-after></div></div><form class="composer" data-cp-composer><label class="sr-live" for="cp-conv-input">' + escapeHtml(S("composer")) + '</label><textarea id="cp-conv-input" class="cp-conv-composer__input" data-cp-input rows="2" required placeholder="' + escapeHtml(S("composerPlaceholder")) + '"></textarea><input class="cp-conv-hp" name="cp_conv_hp" tabindex="-1" autocomplete="off" aria-hidden="true"><button type="submit" class="cp-conv-composer__send" aria-label="' + escapeHtml(S("send")) + '"><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M3.4 20.4 21 12 3.4 3.6 3.39 10.1 15.5 12 3.39 13.9z"/></svg></button></form><div class="cp-conv-restart" data-cp-restart hidden><button type="button" class="cp-conv-restart__btn" data-cp-restart-btn>' + icon("M12 5v14M5 12h14") + escapeHtml(S("startNewChat")) + '</button></div><div class="cp-conv-toast" data-cp-toast hidden aria-hidden="true"></div><div class="sr-live" data-cp-live aria-live="polite"></div></div>';
    while (wrap.firstChild) {
      api.shadow.appendChild(wrap.firstChild);
    }
    watchStyles();
    root = api.shadow.querySelector(".cp-conv-panel");
    api.shadow.querySelector("[data-cp-close]").addEventListener("click", close);
    bindHeader();
    paintStatus();
    bindComposer();
    if (!prefersReduced()) {
      root.classList.add("is-open");
    }
  }
  function open() {
    if (!root) {
      return;
    }
    wanted = true;
    cssReady.then(function() {
      if (wanted) {
        reveal();
      }
    });
  }
  function reveal() {
    root.hidden = false;
    if (api && api.launcher) {
      api.launcher.setAttribute("aria-expanded", "true");
    }
    lastActivity = Date.now();
    document.addEventListener("keydown", onDocKey, true);
    root.addEventListener("keydown", trapFocus);
    window.addEventListener("online", onOnline);
    window.addEventListener("offline", onOnline);
    document.addEventListener("visibilitychange", onVisibility);
    if (window.visualViewport) {
      window.visualViewport.addEventListener(
        "resize",
        applyKeyboardInset
      );
      window.visualViewport.addEventListener(
        "scroll",
        applyKeyboardInset
      );
    }
    applyKeyboardInset();
    if (!opening && state === "closed") {
      bootstrapOnce();
    }
    focusComposer();
  }
  function close(quiet) {
    if (!root) {
      return;
    }
    wanted = false;
    root.hidden = true;
    setState("closed");
    if (quiet !== true && api && api.launcher) {
      api.launcher.setAttribute("aria-expanded", "false");
      api.launcher.focus();
    }
    document.removeEventListener("keydown", onDocKey, true);
    root.removeEventListener("keydown", trapFocus);
    if (window.visualViewport) {
      window.visualViewport.removeEventListener(
        "resize",
        applyKeyboardInset
      );
      window.visualViewport.removeEventListener(
        "scroll",
        applyKeyboardInset
      );
    }
  }
  window.mankaiConvWidgetPanel = {
    mount,
    open,
    close
  };
})();
