(function() {
  "use strict";
  const cfg = window.mankaiBookingChatLink || {};
  const DATE = /^\d{4}-\d{2}-\d{2}$/.test(String(cfg.date || "")) ? String(cfg.date) : "";
  const TIME = /^\d{2}:\d{2}$/.test(String(cfg.time || "")) ? String(cfg.time) : "";
  const OWNER = /^[A-Za-z0-9]{24,64}$/.test(String(cfg.holdOwner || "")) ? String(cfg.holdOwner) : "";
  if (!DATE && !OWNER) {
    return;
  }
  const GIVE_UP_MS = 3e4;
  const POLL_MS = 250;
  const MAX_CLICKS = 3;
  const MAX_ATTEMPTS = 40;
  const MONTHS = [
    "january",
    "february",
    "march",
    "april",
    "may",
    "june",
    "july",
    "august",
    "september",
    "october",
    "november",
    "december"
  ];
  let stopped = false;
  let observer = null;
  let clicks = 0;
  let attempts = 0;
  let ownerSet = false;
  function byId(id) {
    return document.getElementById(id);
  }
  function shownMonth() {
    const label = byId("cp-bf-book-month");
    const m = label && /^([A-Za-z]+)\s+(\d{4})$/.exec(label.textContent.trim());
    const idx = m ? MONTHS.indexOf(m[1].toLowerCase()) : -1;
    return idx < 0 ? "" : m[2] + "-" + String(idx + 1).padStart(2, "0");
  }
  function applyOwner(force) {
    const wizard = window.MANKAI_BF;
    if (!OWNER || !wizard || typeof wizard !== "object") {
      return;
    }
    if (force || !ownerSet) {
      wizard._holdOwner = OWNER;
      ownerSet = true;
    }
  }
  function dateSelected(grid) {
    const field = byId("cp-bf-book-date");
    return !!(grid.querySelector(".cp-bf-cal-day.selected") || field && field.value);
  }
  function stepTo(target) {
    for (let i = 0; i < 36; i++) {
      const shown = shownMonth();
      if (!shown) {
        return false;
      }
      if (shown === target) {
        return true;
      }
      const btn = byId(
        shown < target ? "cp-bf-book-next" : "cp-bf-book-prev"
      );
      if (!btn || btn.disabled) {
        return false;
      }
      btn.click();
      if (shownMonth() === shown) {
        return false;
      }
    }
    return false;
  }
  function gotoMonth(target) {
    const origin = shownMonth();
    const reached = stepTo(target);
    if (!reached && origin) {
      stepTo(origin);
    }
    return reached;
  }
  function pickTime() {
    if (!TIME) {
      return;
    }
    const slot = document.querySelector(
      '#cp-bf-book-slot-list .cp-bf-slot[data-time="' + TIME + '"]'
    );
    if (slot) {
      slot.click();
    }
  }
  function attempt() {
    const grid = byId("cp-bf-book-grid");
    if (stopped || !DATE || !grid || !grid.querySelector(".cp-bf-cal-day")) {
      return;
    }
    if (dateSelected(grid) || clicks >= MAX_CLICKS) {
      return;
    }
    if (attempts++ >= MAX_ATTEMPTS || !gotoMonth(DATE.slice(0, 7))) {
      stop();
      return;
    }
    const day = grid.querySelector(
      '.cp-bf-cal-day[data-date="' + DATE + '"]'
    );
    if (!day) {
      return;
    }
    applyOwner(true);
    clicks++;
    day.click();
    pickTime();
  }
  function safely(fn) {
    return function() {
      try {
        fn.apply(null, arguments);
      } catch {
      }
    };
  }
  function stop() {
    stopped = true;
    if (observer) {
      observer.disconnect();
      observer = null;
    }
  }
  function onUserClick(ev) {
    const cal = document.querySelector(".cp-bf-booking-calendar");
    if (ev.isTrusted && cal && cal.contains(ev.target)) {
      stop();
    }
  }
  function watch() {
    const grid = byId("cp-bf-book-grid");
    if (!grid || observer || stopped) {
      return;
    }
    observer = new window.MutationObserver(safely(attempt));
    observer.observe(grid, { childList: true });
    attempt();
  }
  function tick() {
    applyOwner();
    watch();
  }
  function start() {
    document.addEventListener("click", safely(onUserClick), true);
    const timer = window.setInterval(safely(tick), POLL_MS);
    window.setTimeout(function() {
      window.clearInterval(timer);
      stop();
    }, GIVE_UP_MS);
    safely(tick)();
  }
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", safely(start));
  } else {
    safely(start)();
  }
})();
