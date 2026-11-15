(function() {
  "use strict";
  const bubble = document.getElementById("cp-conv-widget-host");
  if (!bubble || window.mankaiGchatHoldPill) {
    return;
  }
  window.mankaiGchatHoldPill = true;
  const KEY = "cp_gchat_hold";
  const guided = window.mankaiConvGuided || {};
  const strings = guided.strings || {};
  const Z = parseInt((window.mankaiConvWidget || {}).zIndex, 10) || 2147483e3;
  const css = ":host{all:initial;position:fixed;right:16px;bottom:88px;z-index:" + Z + ';--cp-chat-font:"Mankai Chat",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}.cp-conv-hold{appearance:none;display:flex;align-items:center;gap:6px;box-sizing:border-box;height:32px;margin:0;padding:0 12px 0 10px;border:1px solid #e5e7eb;border-radius:999px;background:#fff;color:#0f172a;font:600 13px/1 var(--cp-chat-font);font-variant-numeric:tabular-nums;white-space:nowrap;cursor:pointer;box-shadow:0 6px 18px rgba(15,23,42,.14)}.cp-conv-hold svg{flex:none}.cp-conv-hold:focus-visible{outline:2px solid #2563eb;outline-offset:2px}';
  let held = null;
  let pillHost = null;
  let pill = null;
  let ticker = 0;
  let poll = 0;
  let changes = 0;
  function read() {
    try {
      const saved2 = JSON.parse(
        window.sessionStorage.getItem(KEY) || "null"
      );
      return saved2 && saved2.until > Date.now() + 1e3 ? saved2 : null;
    } catch {
      return null;
    }
  }
  function write(saved2) {
    try {
      if (saved2) {
        window.sessionStorage.setItem(KEY, JSON.stringify(saved2));
      } else {
        window.sessionStorage.removeItem(KEY);
      }
    } catch {
    }
  }
  function tick() {
    if (!held || !pill) {
      return;
    }
    const left = Math.round((held.until - Date.now()) / 1e3);
    if (left <= 0) {
      write(null);
      show(null);
      return;
    }
    const clock = Math.floor(left / 60) + ":" + String(left % 60).padStart(2, "0");
    pill.lastChild.textContent = String(
      strings.heldPill || "Held %s"
    ).replace("%s", clock);
    pill.setAttribute(
      "aria-label",
      String(
        strings.heldPillLabel || "Your time is held for %s more. Open the chat to book it."
      ).replace("%s", clock)
    );
  }
  function openOnHold() {
    window.dispatchEvent(new window.CustomEvent("cp-conv-widget-open"));
    window.setTimeout(function() {
      window.dispatchEvent(
        new window.CustomEvent("cp-gchat-show-hold")
      );
    }, 0);
  }
  function place() {
    if (!pillHost) {
      return;
    }
    const box = bubble.getBoundingClientRect();
    const at = window.getComputedStyle(bubble);
    pillHost.style.display = box.width && box.height ? "" : "none";
    pillHost.style.right = at.right;
    pillHost.style.bottom = (parseFloat(at.bottom) || 0) + box.height + 10 + "px";
  }
  function build() {
    pillHost = document.createElement("div");
    pillHost.id = "cp-conv-hold-host";
    pillHost.setAttribute("data-cp-conv-widget", "1");
    const root = pillHost.attachShadow({ mode: "closed" });
    const style = document.createElement("style");
    style.textContent = css;
    pill = document.createElement("button");
    pill.type = "button";
    pill.className = "cp-conv-hold";
    pill.innerHTML = '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/></svg><span></span>';
    pill.addEventListener("click", openOnHold);
    root.append(style, pill);
    document.body.appendChild(pillHost);
    place();
  }
  function show(saved2) {
    held = saved2;
    changes++;
    window.clearInterval(ticker);
    window.clearInterval(poll);
    if (!saved2) {
      if (pillHost) {
        pillHost.remove();
        pillHost = null;
        pill = null;
      }
      return;
    }
    if (!pill) {
      build();
    }
    ticker = window.setInterval(tick, 1e3);
    poll = window.setInterval(check, 6e4);
    tick();
  }
  function check() {
    const saved2 = read();
    if (!saved2 || !saved2.token || !guided.restRoot || !window.fetch) {
      return;
    }
    const asked = changes;
    window.fetch(guided.restRoot + "hold-status", {
      credentials: "same-origin",
      cache: "no-store",
      // The token goes in a header, never the address (logs, proxies, analytics keep addresses).
      headers: {
        Accept: "application/json",
        "X-Mankai-Gchat-Token": String(saved2.token)
      }
    }).then(function(res) {
      return res.json().then(function(body) {
        return { status: res.status, body: body || {} };
      });
    }).then(function(answer) {
      const body = answer.body;
      const off = answer.status === 404 || body.code === "closed";
      if (asked !== changes || answer.status !== 200 && !off) {
        return;
      }
      const left = parseInt(body.expires_in, 10) || 0;
      const now = !off && body.live && left > 0 ? Object.assign(saved2, {
        until: Date.now() + left * 1e3
      }) : null;
      write(now);
      show(now);
    }).catch(function() {
    });
  }
  window.addEventListener("cp-gchat-hold", function(event) {
    const saved2 = event.detail;
    show(saved2 && saved2.until > Date.now() + 1e3 ? saved2 : null);
  });
  window.addEventListener("cp-conv-widget-resize", place);
  window.addEventListener("resize", place);
  if (window.ResizeObserver) {
    new window.ResizeObserver(place).observe(bubble);
  }
  document.addEventListener("visibilitychange", function() {
    if (!document.hidden && held) {
      check();
    }
  });
  const saved = read();
  if (saved) {
    show(saved);
    check();
  }
})();
