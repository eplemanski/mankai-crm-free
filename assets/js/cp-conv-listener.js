(function() {
  "use strict";
  const VISIBLE_MS = 3e4;
  const HIDDEN_MS = 12e4;
  const BACKOFF_MAX_MS = 3e5;
  const FAST_MS = 3e4;
  const FED_MS = 4e4;
  const MAX_TOASTS = 3;
  const TOAST_MS = 5e3;
  const TOAST_STATIC_MS = 8e3;
  function bootCfg() {
    return window.mankaiConvListener || {};
  }
  function hiddenNow() {
    return typeof document.hidden !== "undefined" && !!document.hidden;
  }
  function trimSlash(s) {
    return String(s || "").replace(/\/+$/, "");
  }
  function joinUrl(root, path, query) {
    let url = trimSlash(root) + "/" + String(path || "").replace(/^\/+/, "");
    if (query) {
      url += (url.indexOf("?") === -1 ? "?" : "&") + query;
    }
    return url;
  }
  function delayForState(state) {
    state = state || {};
    if (state.errorBackoff) {
      return state.errorBackoff;
    }
    if (state.hidden) {
      return HIDDEN_MS;
    }
    return VISIBLE_MS;
  }
  function prefersReducedMotion() {
    return typeof window.matchMedia === "function" && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  }
  function threadUrl(id, boot) {
    const tpl = String(boot.threadUrl || "");
    if (tpl && id) {
      return tpl.replace("%d", String(id));
    }
    return String(boot.listUrl || "");
  }
  function badgeEl() {
    return document.querySelector(".cp-conv-unread-badge");
  }
  function updateBadge(data) {
    const el = badgeEl();
    if (!el) {
      return;
    }
    const count = parseInt(data && data.needs_reply, 10) || 0;
    el.textContent = String(count);
    el.style.display = count > 0 ? "" : "none";
  }
  function openThreadId() {
    const thread = document.querySelector(
      "[data-cp-conv-thread][data-conversation-id]"
    );
    return thread ? parseInt(thread.getAttribute("data-conversation-id"), 10) || 0 : 0;
  }
  function freshRows(rows, since, openId) {
    return (rows || []).filter(function(row) {
      return row && row.id && parseInt(row.id, 10) !== openId && (parseInt(row.newest_message_id, 10) || 0) > since;
    }).sort(function(a, b) {
      return b.newest_message_id - a.newest_message_id;
    });
  }
  function toastHost() {
    let host = document.getElementById("cp-conv-listener-toasts");
    if (!host) {
      host = document.createElement("div");
      host.id = "cp-conv-listener-toasts";
      host.className = "cp-conv-listener-toasts";
      host.setAttribute("aria-live", "polite");
      document.body.appendChild(host);
    }
    return host;
  }
  function dropToast(toast) {
    if (toast.parentNode) {
      toast.parentNode.removeChild(toast);
    }
  }
  function buildToast(href) {
    const toast = document.createElement("a");
    toast.className = "cp-conv-listener-toast" + (prefersReducedMotion() ? " is-static" : "");
    toast.href = href;
    return toast;
  }
  function toastLine(toast, part, text) {
    if (!text) {
      return;
    }
    const line = document.createElement("span");
    line.className = "cp-conv-listener-toast__" + part;
    line.textContent = String(text);
    toast.appendChild(line);
  }
  function pushToast(toast) {
    const host = toastHost();
    const more = host.querySelector(".cp-conv-listener-toast--more");
    toast.addEventListener("click", function() {
      dropToast(toast);
    });
    host.insertBefore(
      toast,
      toast.classList.contains("cp-conv-listener-toast--more") ? null : more
    );
    const cards = host.querySelectorAll(
      ".cp-conv-listener-toast:not(.cp-conv-listener-toast--more)"
    );
    for (let i = 0; i < cards.length - MAX_TOASTS; i++) {
      dropToast(cards[i]);
    }
    window.setTimeout(
      function() {
        dropToast(toast);
      },
      prefersReducedMotion() ? TOAST_STATIC_MS : TOAST_MS
    );
  }
  function showToast(row, boot) {
    if (!row || !row.id) {
      return;
    }
    const text = boot.text || {};
    const toast = buildToast(threadUrl(row.id, boot));
    toastLine(toast, "kicker", text.newMessage);
    toastLine(toast, "name", row.label);
    toastLine(toast, "preview", row.preview);
    pushToast(toast);
  }
  function showMoreToast(count, boot) {
    const text = boot.text || {};
    let label = text.moreOne;
    if (count !== 1) {
      label = String(text.moreMany || "").replace(
        /%(?:\d+\$)?d/,
        String(count)
      );
    }
    const old = toastHost().querySelector(
      ".cp-conv-listener-toast--more"
    );
    if (old) {
      dropToast(old);
    }
    const toast = buildToast(String(boot.listUrl || ""));
    toast.classList.add("cp-conv-listener-toast--more");
    toastLine(toast, "name", label);
    pushToast(toast);
  }
  function announce(rows, boot, blocked) {
    if (!rows.length) {
      return;
    }
    rows.slice(0, MAX_TOASTS).forEach(function(row) {
      showToast(row, boot);
    });
    if (rows.length > MAX_TOASTS) {
      showMoreToast(rows.length - MAX_TOASTS, boot);
    }
    playSound(boot, blocked);
  }
  function playSound(boot, blocked) {
    if (!boot.sound || blocked.current) {
      return;
    }
    try {
      const Ctx = window.AudioContext || window.webkitAudioContext;
      if (!Ctx) {
        blocked.current = true;
        return;
      }
      const ctx = new Ctx();
      const osc = ctx.createOscillator();
      const gain = ctx.createGain();
      osc.type = "sine";
      osc.frequency.value = 880;
      gain.gain.value = 0.04;
      osc.connect(gain);
      gain.connect(ctx.destination);
      const resumed = ctx.resume ? ctx.resume() : Promise.resolve();
      Promise.resolve(resumed).then(
        function() {
          osc.start();
          window.setTimeout(function() {
            try {
              osc.stop();
              if (ctx.close) {
                ctx.close();
              }
            } catch (e2) {
            }
          }, 120);
        },
        function() {
          blocked.current = true;
        }
      );
    } catch (e) {
      blocked.current = true;
    }
  }
  const SUMMARY_KEY = "mankaiConvUnreadSummary";
  function recentSummary() {
    try {
      const saved = JSON.parse(
        window.sessionStorage.getItem(SUMMARY_KEY) || "null"
      );
      const age = saved ? Date.now() - saved.at : VISIBLE_MS;
      return age >= 0 && age < VISIBLE_MS ? { data: saved.data, age } : null;
    } catch {
      return null;
    }
  }
  function saveSummary(data) {
    try {
      window.sessionStorage.setItem(
        SUMMARY_KEY,
        JSON.stringify({
          at: Date.now(),
          data: {
            needs_reply: data.needs_reply,
            cursor: data.cursor
          }
        })
      );
    } catch {
    }
  }
  let started = false;
  let always = false;
  function mayStart() {
    const pollBoot = window.mankaiConversationPoll || {};
    const thread = document.querySelector("[data-cp-conv-thread]") || pollBoot.conversationId;
    return !started && (always || !thread);
  }
  function takeSummary(data, primed, lastCursor, boot, soundBlocked) {
    updateBadge(data);
    if (primed) {
      announce(
        freshRows(data.conversations, lastCursor, openThreadId()),
        boot,
        soundBlocked
      );
    }
    return Math.max(lastCursor, parseInt(data.cursor, 10) || 0);
  }
  function start() {
    if (!mayStart()) {
      return;
    }
    const boot = bootCfg();
    if (!boot.restRoot) {
      return;
    }
    started = true;
    let primed = false;
    let lastCursor = 0;
    let errorBackoff = 0;
    let timer = null;
    let inFlight = false;
    let fedAt = 0;
    const soundBlocked = { current: false };
    window.mankaiConvListenerApi = {
      primed() {
        return primed;
      },
      cursor() {
        return lastCursor;
      },
      feed(data) {
        if (!data || typeof data !== "object") {
          return;
        }
        errorBackoff = 0;
        fedAt = Date.now();
        lastCursor = takeSummary(
          data,
          primed,
          lastCursor,
          boot,
          soundBlocked
        );
        primed = true;
        saveSummary(data);
      }
    };
    function nextDelay() {
      return delayForState({
        errorBackoff,
        hidden: hiddenNow()
      });
    }
    function schedule() {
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
    function tick() {
      timer = null;
      if (inFlight || fedAt && Date.now() - fedAt < FED_MS) {
        schedule();
        return;
      }
      inFlight = true;
      let q = hiddenNow() ? "" : "visible=1";
      if (primed) {
        q += (q ? "&" : "") + "since=" + lastCursor;
      }
      const headers = { Accept: "application/json" };
      if (boot.nonce) {
        headers["X-WP-Nonce"] = boot.nonce;
      }
      fetch(
        joinUrl(boot.restRoot, "conversations/unread-summary", q),
        {
          method: "GET",
          credentials: "same-origin",
          headers
        }
      ).then(function(res) {
        if (!res || !res.ok) {
          failBackoff();
          return;
        }
        return res.json().then(function(data) {
          errorBackoff = 0;
          if (!data || typeof data !== "object") {
            return;
          }
          lastCursor = takeSummary(
            data,
            primed,
            lastCursor,
            boot,
            soundBlocked
          );
          primed = true;
          saveSummary(data);
        });
      }).then(
        function() {
          inFlight = false;
          schedule();
        },
        function() {
          failBackoff();
          inFlight = false;
          schedule();
        }
      );
    }
    document.addEventListener("visibilitychange", function() {
      if (hiddenNow() || inFlight) {
        return;
      }
      if (timer) {
        clearTimeout(timer);
        timer = null;
      }
      tick();
    });
    if (boot.initialSummary && typeof boot.initialSummary === "object") {
      lastCursor = takeSummary(
        boot.initialSummary,
        false,
        0,
        boot,
        soundBlocked
      );
      primed = true;
      saveSummary(boot.initialSummary);
      if (window.mankaiGchatStaff) {
        fedAt = Date.now();
      }
      schedule();
      return;
    }
    const recent = recentSummary();
    if (recent) {
      lastCursor = takeSummary(
        recent.data,
        false,
        0,
        boot,
        soundBlocked
      );
      primed = true;
      timer = setTimeout(
        tick,
        Math.max(1e3, VISIBLE_MS - recent.age)
      );
      return;
    }
    tick();
  }
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", function() {
      start();
    });
  } else {
    start();
  }
  window.mankaiConvListenerHelpers = {
    // The browser-drawn app starts it on every screen, whether or not a thread was in the page at load.
    ensure() {
      always = true;
      start();
    },
    intervals: {
      VISIBLE_MS,
      HIDDEN_MS,
      BACKOFF_MAX_MS
    },
    delayForState
  };
})();
