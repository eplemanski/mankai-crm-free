(function() {
  "use strict";
  if (window.mankaiGchatStaffStarted) {
    return;
  }
  window.mankaiGchatStaffStarted = true;
  const FAST_MS = 6e3;
  const IDLE_MS = 3e4;
  const HIDDEN_MS = 12e4;
  const LONG_HIDDEN_MS = 3e5;
  const LONG_HIDDEN_AFTER_MS = 6e5;
  const BACKOFF_START_MS = 12e3;
  const BACKOFF_MAX_MS = 12e4;
  const TAKEN_MS = 4e3;
  const USER_IDLE_AFTER_MS = 3e5;
  const BEACON_MS = 4e3;
  const BEACON_HIDDEN_MS = 1e4;
  const BEACON_FAILS = 3;
  const BEACON_OFF_MS = 6e5;
  const BEACON_MAX_AGE_S = 20;
  const CALM_MS = 2e4;
  const boot = window.mankaiGchatStaff || {};
  const text = boot.strings || {};
  const cards = /* @__PURE__ */ new Map();
  const dismissed = /* @__PURE__ */ new Set();
  let timer = null;
  let ticker = null;
  let inFlight = false;
  let errorBackoff = 0;
  let waiting = false;
  let hiddenSince = 0;
  let lastInputAt = Date.now();
  let beaconSeen = isFinite(parseInt(boot.beaconSeq, 10)) ? parseInt(boot.beaconSeq, 10) : null;
  let beaconFails = 0;
  let beaconOffUntil = 0;
  let beaconTimer = null;
  let pollAgain = false;
  function hiddenNow() {
    return typeof document.hidden !== "undefined" && !!document.hidden;
  }
  function endpoint(path, query) {
    const root = String(boot.restRoot || "").replace(/\/+$/, "");
    const url = root + "/" + path;
    return query ? url + (url.indexOf("?") === -1 ? "?" : "&") + query : url;
  }
  function request(path, query, body) {
    const headers = { Accept: "application/json" };
    if (boot.nonce) {
      headers["X-WP-Nonce"] = boot.nonce;
    }
    const init = { method: "GET", credentials: "same-origin", headers };
    if (body) {
      init.method = "POST";
      init.body = JSON.stringify(body);
      headers["Content-Type"] = "application/json";
    }
    return fetch(endpoint(path, query), init).then(function(res) {
      return res.json().catch(function() {
        return {};
      }).then(function(data) {
        return { ok: res.ok && data && data.ok !== false, data };
      });
    });
  }
  function host() {
    let el = document.getElementById("cp-gchat-requests");
    if (!el) {
      el = document.createElement("div");
      el.id = "cp-gchat-requests";
      el.className = "cp-gchat-requests";
      el.setAttribute("aria-live", "polite");
      document.body.appendChild(el);
    }
    return el;
  }
  function line(card, part, value, always) {
    if (!value && !always) {
      return null;
    }
    const el = document.createElement("span");
    el.className = "cp-gchat-request__" + part;
    el.textContent = String(value || "");
    card.appendChild(el);
    return el;
  }
  function button(label, kind, onClick) {
    const btn = document.createElement("button");
    btn.type = "button";
    btn.className = "cp-gchat-request__btn cp-gchat-request__btn--" + kind;
    btn.textContent = label;
    btn.addEventListener("click", onClick);
    return btn;
  }
  function secondsText(seconds) {
    if (seconds === 1) {
      return text.secondsOne || "1 second left";
    }
    return String(text.secondsMany || "%d seconds left").replace(
      /%(?:\d+\$)?d/,
      String(seconds)
    );
  }
  function removeCard(id) {
    const entry = cards.get(id);
    if (!entry) {
      return;
    }
    cards.delete(id);
    dismissed.add(id);
    if (entry.el.parentNode) {
      entry.el.parentNode.removeChild(entry.el);
    }
    if (!cards.size && ticker) {
      window.clearInterval(ticker);
      ticker = null;
    }
  }
  function say(entry, message) {
    entry.actions.textContent = "";
    const note = document.createElement("span");
    note.className = "cp-gchat-request__note";
    note.textContent = message;
    entry.actions.appendChild(note);
  }
  function sayThenRemove(id, entry, message) {
    say(entry, message);
    window.setTimeout(function() {
      removeCard(id);
    }, TAKEN_MS);
  }
  function setBusy(entry, busy) {
    entry.actions.querySelectorAll("button").forEach(function(btn) {
      btn.disabled = busy;
    });
  }
  function destination(data) {
    if (!boot.threadUrl) {
      return String(data.thread_url || "");
    }
    const found = /conversations(?:\/|%2F)(\d+)/.exec(
      String(data.thread_url || "")
    );
    const conversation = parseInt(data.conversation, 10) || (found ? parseInt(found[1], 10) : 0);
    return conversation ? String(boot.threadUrl).replace("%d", String(conversation)) : "";
  }
  function send(id, action) {
    return request("respond", "", { id, action }).then(
      function(result) {
        const data = result.data || {};
        return {
          ok: result.ok,
          code: String(data.code || ""),
          target: result.ok ? destination(data) : ""
        };
      }
    );
  }
  function look(id, key) {
    const query = "id=" + encodeURIComponent(id) + (key ? "&key=" + encodeURIComponent(key) : "");
    return request("state", query, null).then(function(result) {
      const data = result.data || {};
      return {
        ok: result.ok,
        request: data.request || null,
        linkOk: !!data.link_ok
      };
    });
  }
  window.mankaiGchatStaffApi = { send, look, destination, repace };
  function respond(id, action) {
    const entry = cards.get(id);
    if (!entry || entry.busy) {
      return;
    }
    if (paintTime(entry) <= 0) {
      entry.busy = true;
      sayThenRemove(id, entry, text.ended || "");
      return;
    }
    entry.busy = true;
    setBusy(entry, true);
    send(id, action).then(
      function(answer) {
        if (answer.ok && action === "accept" && answer.target) {
          say(entry, text.opening || "");
          window.location.assign(answer.target);
          return;
        }
        if (answer.ok) {
          removeCard(id);
          return;
        }
        if (answer.code === "taken" || answer.code === "gone") {
          sayThenRemove(
            id,
            entry,
            (answer.code === "taken" ? text.taken : text.ended) || ""
          );
          return;
        }
        entry.busy = false;
        setBusy(entry, false);
        entry.error.textContent = text.error || "";
      },
      function() {
        entry.busy = false;
        setBusy(entry, false);
        entry.error.textContent = text.error || "";
      }
    );
  }
  function piece(parent, cls) {
    const el = document.createElement("span");
    el.className = "cp-gchat-request__" + cls;
    parent.appendChild(el);
    return el;
  }
  function buildCard(row) {
    const el = document.createElement("div");
    el.className = "cp-gchat-request";
    el.setAttribute("role", "group");
    el.setAttribute("aria-label", String(text.title || ""));
    const top = piece(el, "top");
    line(top, "title", text.title);
    const time = line(top, "time", "", true);
    const who = piece(el, "who");
    const name = String(row.name || text.visitor || "");
    piece(who, "avatar").textContent = name.charAt(0).toUpperCase();
    const words = piece(who, "words");
    line(words, "name", name);
    line(words, "summary", row.summary);
    const fill = document.createElement("i");
    piece(el, "bar").appendChild(fill);
    const error = line(el, "error", "", true);
    const actions = document.createElement("div");
    actions.className = "cp-gchat-request__actions";
    actions.appendChild(
      button(text.accept, "accept", function() {
        respond(row.id, "accept");
      })
    );
    actions.appendChild(
      button(text.decline, "decline", function() {
        respond(row.id, "decline");
      })
    );
    el.appendChild(actions);
    return {
      el,
      time,
      fill,
      error,
      actions,
      busy: false,
      endsAt: 0,
      total: 0
    };
  }
  function paintTime(entry) {
    const left = Math.max(
      0,
      Math.ceil((entry.endsAt - Date.now()) / 1e3)
    );
    entry.time.textContent = secondsText(left);
    entry.fill.style.width = Math.min(100, left / (entry.total || 1) * 100) + "%";
    return left;
  }
  function clearListener() {
    const toasts = document.getElementById("cp-conv-listener-toasts");
    const tall = toasts && toasts.children.length ? toasts.offsetHeight : 0;
    host().style.setProperty(
      "--cp-gchat-lift",
      tall ? tall + 10 + "px" : "0px"
    );
  }
  function tickCards() {
    clearListener();
    cards.forEach(function(entry, id) {
      if (paintTime(entry) <= 0) {
        removeCard(id);
      }
    });
  }
  function sync(rows) {
    const view = window.mankaiGchatRequestView;
    if (view && typeof view.sync === "function") {
      view.sync(rows);
      return;
    }
    const listed = /* @__PURE__ */ new Set();
    rows.forEach(function(row) {
      if (!row || !row.id || dismissed.has(row.id)) {
        return;
      }
      listed.add(row.id);
      let entry = cards.get(row.id);
      if (!entry) {
        entry = buildCard(row);
        cards.set(row.id, entry);
        host().appendChild(entry.el);
      }
      const left = parseInt(row.seconds_left, 10) || 0;
      entry.endsAt = Date.now() + left * 1e3;
      entry.total = Math.max(entry.total, left, 1);
      paintTime(entry);
    });
    Array.from(cards.keys()).forEach(function(id) {
      if (!listed.has(id) && !cards.get(id).busy) {
        removeCard(id);
      }
    });
    if (cards.size && !ticker) {
      clearListener();
      ticker = window.setInterval(tickCards, 1e3);
    }
  }
  function noteFromLink() {
    const params = new URLSearchParams(window.location.search);
    const id = params.get("gchat_request");
    if (!id || window.mankaiGchatRequestView) {
      return;
    }
    const accept = params.get("gchat_answer") === "accept" ? String(params.get("gchat_key") || "") : "";
    params.delete("gchat_request");
    params.delete("gchat_answer");
    params.delete("gchat_key");
    const query = params.toString();
    window.history.replaceState(
      window.history.state,
      "",
      window.location.pathname + (query ? "?" + query : "") + window.location.hash
    );
    look(id, accept).then(function(answer) {
      const row = answer.request;
      if (!answer.ok || !row) {
        return;
      }
      if (row.state !== "waiting") {
        showNote(row);
      } else if (answer.linkOk) {
        acceptFromLink(id);
      }
    });
  }
  function acceptFromLink(id) {
    send(id, "accept").then(function(result) {
      if (result.ok && result.target) {
        window.location.assign(result.target);
        return;
      }
      showNote({ state: result.code === "taken" ? "taken" : "ended" });
    });
  }
  function showNote(row) {
    const words = {
      taken: text.taken,
      yours: text.yours
    };
    const el = document.createElement("div");
    el.className = "cp-gchat-request";
    el.setAttribute("role", "status");
    line(piece(el, "top"), "title", text.title);
    line(el, "said", words[row.state] || text.ended);
    const actions = document.createElement("div");
    actions.className = "cp-gchat-request__actions";
    if (row.state === "yours" && row.thread_url) {
      const open = button(text.open, "accept", function() {
        window.location.assign(destination(row));
      });
      actions.appendChild(open);
    }
    actions.appendChild(
      button(text.close, "decline", function() {
        el.remove();
      })
    );
    el.appendChild(actions);
    host().appendChild(el);
  }
  function nextDelay() {
    if (errorBackoff) {
      return errorBackoff;
    }
    if (hiddenNow()) {
      return hiddenSince && Date.now() - hiddenSince > LONG_HIDDEN_AFTER_MS ? LONG_HIDDEN_MS : HIDDEN_MS;
    }
    if (waiting) {
      return FAST_MS;
    }
    return onMessagesPage() && !userIdle() && !beaconTrusted() ? FAST_MS : IDLE_MS;
  }
  function beaconTrusted() {
    return !!boot.beaconUrl && beaconSeen !== null && Date.now() >= beaconOffUntil;
  }
  window.mankaiConvCalm = {
    ms() {
      return beaconTrusted() ? CALM_MS : 0;
    }
  };
  function userIdle() {
    return Date.now() - lastInputAt >= USER_IDLE_AFTER_MS;
  }
  function onMessagesPage() {
    return /[?&]route=(?:communications|conversations)(?:&|$)/.test(
      window.location.search
    );
  }
  function listenerQuery() {
    const api = window.mankaiConvListenerApi;
    if (!api || hiddenNow()) {
      return "";
    }
    return "&unread=1" + (api.primed() ? "&since=" + api.cursor() : "");
  }
  function schedule() {
    if (timer) {
      window.clearTimeout(timer);
    }
    timer = window.setTimeout(poll, nextDelay());
  }
  function repace() {
    if (timer && !inFlight) {
      schedule();
    }
  }
  function failBackoff() {
    errorBackoff = Math.min(
      (errorBackoff || BACKOFF_START_MS / 2) * 2,
      BACKOFF_MAX_MS
    );
  }
  function takeRows(list) {
    const rows = Array.isArray(list) ? list : [];
    waiting = rows.length > 0;
    sync(rows);
  }
  function poll() {
    timer = null;
    if (inFlight) {
      schedule();
      return;
    }
    inFlight = true;
    request("pending", hiddenNow() ? "" : "visible=1" + listenerQuery()).then(function(result) {
      if (!result.ok) {
        failBackoff();
        return;
      }
      errorBackoff = 0;
      takeRows(result.data.requests);
      checkBeacon(result.data.beacon);
      if (result.data.unread && window.mankaiConvListenerApi) {
        window.mankaiConvListenerApi.feed(result.data.unread);
      }
    }).catch(failBackoff).then(function() {
      inFlight = false;
      if (pollAgain) {
        pollAgain = false;
        pollNow();
        return;
      }
      schedule();
    });
  }
  function readBeacon() {
    const url = boot.beaconUrl + (boot.beaconUrl.indexOf("?") === -1 ? "?" : "&") + "b=" + Date.now();
    return fetch(url, { cache: "no-store", credentials: "omit" }).then(function(res) {
      const age = parseInt(
        res.headers && res.headers.get("age"),
        10
      );
      return res.ok && !(age > BEACON_MAX_AGE_S) ? res.text() : Promise.reject(new Error("beacon"));
    }).then(function(body) {
      const n = Number(JSON.parse(body).n);
      return isFinite(n) ? n : Promise.reject(new Error("beacon"));
    });
  }
  function distrustBeacon() {
    beaconOffUntil = Date.now() + BEACON_OFF_MS;
    beaconFails = 0;
    beaconSeen = null;
  }
  function checkBeacon(serverN) {
    if (!boot.beaconUrl || typeof serverN !== "number" || serverN === beaconSeen || Date.now() < beaconOffUntil) {
      return;
    }
    readBeacon().then(
      function(n) {
        if (n < serverN) {
          distrustBeacon();
        } else if (n === serverN) {
          beaconSeen = n;
        }
      },
      function() {
      }
    );
  }
  function pollNow() {
    if (inFlight) {
      pollAgain = true;
      return;
    }
    if (timer) {
      window.clearTimeout(timer);
      timer = null;
    }
    poll();
  }
  function beaconTick() {
    beaconTimer = null;
    if (Date.now() < beaconOffUntil) {
      scheduleBeacon();
      return;
    }
    readBeacon().then(function(n) {
      beaconFails = 0;
      if (beaconSeen !== null && n !== beaconSeen) {
        pollNow();
        const threads = window.mankaiConversationPoller;
        if (threads && "function" === typeof threads.pokeAll) {
          threads.pokeAll();
        }
      }
      beaconSeen = n;
    }).catch(function() {
      beaconFails++;
      if (beaconFails >= BEACON_FAILS) {
        distrustBeacon();
      }
    }).then(scheduleBeacon);
  }
  function scheduleBeacon() {
    if (beaconTimer) {
      window.clearTimeout(beaconTimer);
    }
    beaconTimer = window.setTimeout(
      beaconTick,
      hiddenNow() ? BEACON_HIDDEN_MS : BEACON_MS
    );
  }
  function onInput() {
    const wasIdle = userIdle();
    lastInputAt = Date.now();
    if (!wasIdle || hiddenNow() || inFlight) {
      return;
    }
    if (timer) {
      window.clearTimeout(timer);
      timer = null;
    }
    poll();
  }
  ["pointerdown", "keydown", "wheel", "touchstart"].forEach(
    function(name) {
      document.addEventListener(name, onInput, { passive: true });
    }
  );
  document.addEventListener("visibilitychange", function() {
    hiddenSince = hiddenNow() ? Date.now() : 0;
    if (!hiddenNow()) {
      lastInputAt = Date.now();
    }
    if (!hiddenNow()) {
      tickCards();
    }
    if (hiddenNow() || inFlight) {
      return;
    }
    if (timer) {
      window.clearTimeout(timer);
      timer = null;
    }
    poll();
  });
  function start() {
    noteFromLink();
    if (boot.beaconUrl) {
      scheduleBeacon();
    }
    if (Array.isArray(boot.initialRequests)) {
      takeRows(boot.initialRequests);
      schedule();
      return;
    }
    poll();
  }
  if (boot.restRoot) {
    if (document.readyState === "loading") {
      document.addEventListener("DOMContentLoaded", start);
    } else {
      start();
    }
  }
})();
