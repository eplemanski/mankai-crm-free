(function() {
  "use strict";
  function bookingLang() {
    return window.MANKAI_BF && window.MANKAI_BF.lang || void 0;
  }
  if (window.mankaiBookingApp && window.mankaiBookingApp.__mkba) {
    return;
  }
  const FOCUSABLE = 'a[href],area[href],button:not([disabled]),input:not([disabled]):not([type="hidden"]),select:not([disabled]),textarea:not([disabled]),summary,iframe,object,embed,[tabindex]:not([tabindex="-1"]),[contenteditable="true"]';
  const DRAWER_MS = 300;
  function reducedMotion() {
    if (!window.matchMedia) {
      return false;
    }
    try {
      return !!window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    } catch (e) {
      return false;
    }
  }
  function txt(el) {
    return el ? String(el.textContent || "").replace(/\s+/g, " ").trim() : "";
  }
  function val(id) {
    const el = document.getElementById(id);
    return el ? String(el.value || "").trim() : "";
  }
  function attr(el, name, fallback) {
    const v = el ? el.getAttribute(name) : null;
    return v === null || v === "" ? fallback : v;
  }
  function fill(tpl, map) {
    return String(tpl).replace(/\{(\w+)\}/g, function(m, k) {
      return Object.prototype.hasOwnProperty.call(map, k) ? String(map[k]) : m;
    });
  }
  function setText(el, s) {
    if (el && el.textContent !== s) {
      el.textContent = s;
    }
  }
  function fmtDate(ymd) {
    const p = /^(\d{4})-(\d{2})-(\d{2})$/.exec(ymd);
    if (!p) {
      return ymd;
    }
    const d = new Date(
      parseInt(p[1], 10),
      parseInt(p[2], 10) - 1,
      parseInt(p[3], 10)
    );
    if (isNaN(d.getTime())) {
      return ymd;
    }
    try {
      return d.toLocaleDateString(bookingLang(), {
        weekday: "short",
        month: "short",
        day: "numeric"
      });
    } catch (e) {
      return ymd;
    }
  }
  function fmtTime(hhmm) {
    const p = /^(\d{1,2}):(\d{2})/.exec(hhmm);
    if (!p) {
      return hhmm;
    }
    const d = new Date(
      2e3,
      0,
      1,
      parseInt(p[1], 10),
      parseInt(p[2], 10)
    );
    if (isNaN(d.getTime())) {
      return hhmm;
    }
    try {
      const fmt = (window.MANKAI_BF || {}).timeFormat || "";
      return d.toLocaleTimeString(bookingLang(), {
        hour: /H/.test(fmt) ? "2-digit" : "numeric",
        minute: "2-digit",
        hour12: "" === fmt || /a/i.test(fmt)
      });
    } catch (e) {
      return hhmm;
    }
  }
  function fmtClock(secs) {
    const s = Math.max(0, Math.round(secs));
    const m = Math.floor(s / 60);
    const r = s % 60;
    return m + ":" + (r < 10 ? "0" : "") + r;
  }
  function init(root) {
    if (!root || root.getAttribute("data-mk-ba-ready") === "1") {
      return null;
    }
    root.setAttribute("data-mk-ba-ready", "1");
    const stage = root.querySelector("[data-mk-ba-stage]");
    const rail = root.querySelector("[data-mk-ba-rail]");
    const stepN = root.querySelector(".mk-ba__step-n");
    const stepLabel = root.querySelector(".mk-ba__step-label");
    const hold = root.querySelector("[data-mk-ba-hold]");
    const faq = root.querySelector("#mk-ba-faq") || root.querySelector(".mk-ba__faq");
    const faqBtn = root.querySelector("[data-mk-ba-faq]");
    const scrim = root.querySelector("[data-mk-ba-scrim]");
    const receipt = root.querySelector("[data-mk-ba-receipt]");
    const saved = root.querySelector("[data-mk-ba-saved]");
    const savedText = root.querySelector("[data-mk-ba-saved-text]");
    const savedBtn = root.querySelector("[data-mk-ba-startover]");
    const pills = document.getElementById("cp-bf-step-pills");
    const bfRoot = document.getElementById("cp-bf-root");
    const stepTpl = attr(
      root,
      "data-mk-ba-step-tpl",
      "Step {n} of {total}"
    );
    const doneText = attr(root, "data-mk-ba-done-text", "Complete");
    const doneLabel = attr(root, "data-mk-ba-done-label", "All set");
    const holdTpl = attr(root, "data-mk-ba-hold-tpl", "Slot held {time}");
    const leaveMsg = attr(
      root,
      "data-mk-ba-leave-confirm",
      "Leave booking? Your place in this form will not be held."
    );
    const savedTpl = attr(root, "data-mk-ba-saved-tpl", "Saved {when}");
    const savedFallback = attr(
      root,
      "data-mk-ba-saved-fallback",
      "Answers restored"
    );
    let lastIndex = null;
    let faqOpen = false;
    let faqCloseTimer = null;
    let holdTimer = null;
    let summaryTimer = null;
    if (!rail) {
      root.classList.add("mk-ba--no-rail");
    }
    function nodes() {
      return pills ? Array.prototype.slice.call(
        pills.querySelectorAll(".cp-bf-stepper__node")
      ) : [];
    }
    function syncStep() {
      const list = nodes();
      if (!list.length) {
        return;
      }
      let index = -1;
      let allDone = true;
      for (let i = 0; i < list.length; i++) {
        if (list[i].classList.contains("is-active")) {
          index = i;
        }
        if (!list[i].classList.contains("is-done")) {
          allDone = false;
        }
      }
      const complete = index < 0 && allDone;
      if (index < 0 && !complete) {
        index = 0;
      }
      if (complete) {
        setText(stepN, doneText);
        setText(stepLabel, doneLabel);
      } else {
        setText(
          stepN,
          fill(stepTpl, { n: index + 1, total: list.length })
        );
        setText(
          stepLabel,
          txt(
            list[index].querySelector(".cp-bf-stepper__label")
          )
        );
      }
      setDone(complete);
      const key = complete ? "done" : index;
      if (lastIndex !== null && lastIndex !== key && stage) {
        stage.scrollTop = 0;
      }
      lastIndex = key;
    }
    function setDone(on) {
      if (!receipt) {
        return;
      }
      if (root.classList.contains("mk-ba--done") === !!on) {
        return;
      }
      root.classList.toggle("mk-ba--done", !!on);
      receipt.hidden = !on;
      if (!on) {
        return;
      }
      const msg = txt(document.getElementById("cp-bf-done-msg"));
      const lede = receipt.querySelector("[data-mk-ba-receipt-lede]");
      if (lede) {
        setText(lede, msg);
        lede.hidden = "" === msg;
      }
      const paid = txt(document.getElementById("cp-bf-final-amount"));
      const dueRow = document.getElementById("cp-bf-row-remaining");
      const due = dueRow && "none" !== dueRow.style.display ? txt(document.getElementById("cp-bf-remaining-amount")) : "";
      fillReceiptMoney("paid", paid);
      fillReceiptMoney("due", due);
      const money = receipt.querySelector("[data-mk-ba-receipt-money]");
      const hint = receipt.querySelector("[data-mk-ba-receipt-hint]");
      if (money) {
        money.hidden = "" === paid && "" === due;
      }
      if (hint) {
        hint.hidden = "" === due;
      }
      refreshSummary();
      if (stage) {
        stage.scrollTop = 0;
      }
      const heading = receipt.querySelector(".mk-ba__receipt-title");
      if (heading) {
        if (!heading.hasAttribute("tabindex")) {
          heading.setAttribute("tabindex", "-1");
        }
        heading.focus();
      }
    }
    function fillReceiptMoney(name, value) {
      if (!receipt) {
        return;
      }
      const cell = receipt.querySelector(
        "[data-mk-ba-receipt-" + name + "]"
      );
      const row = receipt.querySelector(
        "[data-mk-ba-receipt-" + name + "-row]"
      );
      if (cell) {
        setText(cell, value || "");
      }
      if (row) {
        row.hidden = !value;
      }
    }
    function isPastFirstStep() {
      const list = nodes();
      for (let i = 1; i < list.length; i++) {
        if (list[i].classList.contains("is-active")) {
          return true;
        }
      }
      return false;
    }
    function isComplete() {
      const list = nodes();
      if (!list.length) {
        return false;
      }
      for (let i = 0; i < list.length; i++) {
        if (list[i].classList.contains("is-active")) {
          return false;
        }
        if (!list[i].classList.contains("is-done")) {
          return false;
        }
      }
      return true;
    }
    function each(sel, fn) {
      Array.prototype.forEach.call(root.querySelectorAll(sel), fn);
    }
    function setRow(name, value) {
      each("[data-mk-ba-" + name + "]", function(slot) {
        setText(slot, value || "");
      });
      each('[data-mk-ba-row="' + name + '"]', function(row) {
        row.hidden = !value;
      });
    }
    function addonsText() {
      const amt = document.getElementById("cp-bf-addon-summary-amount");
      const box = document.getElementById("cp-bf-addon-summary");
      if (!amt || box && box.hidden) {
        return "";
      }
      return txt(amt);
    }
    const durDd = root.querySelector("[data-mk-ba-duration]");
    const durBase = durDd ? txt(durDd) : "";
    function refreshDuration() {
      if (!durDd || !bfRoot) {
        return;
      }
      const published = bfRoot.getAttribute("data-bf-duration-mins");
      const text = published && window.mankaiDurationWords && window.mankaiDurationWords(published) || durBase;
      each("[data-mk-ba-duration]", function(el) {
        setText(el, text);
      });
    }
    function refreshGolden() {
      if (!bfRoot) {
        return;
      }
      const on = bfRoot.getAttribute("data-bf-slot-golden") === "1";
      each("[data-mk-ba-golden]", function(el) {
        el.hidden = !on;
      });
    }
    const baseEl = root.querySelector("[data-mk-ba-base]");
    function moneyEnds(str) {
      const m = /^([^\d]*)[\d.,\s]*([^\d]*)$/.exec(String(str || ""));
      return m ? { prefix: m[1], suffix: m[2] } : { prefix: "", suffix: "" };
    }
    function parseAmount(str) {
      const n = parseFloat(
        String(str || "").replace(/[^0-9.\-]/g, "")
      );
      return isNaN(n) ? 0 : n;
    }
    function refreshSubtotal() {
      if (!baseEl) {
        return;
      }
      const base = parseFloat(baseEl.getAttribute("data-mk-ba-base")) || 0;
      const total = (base + parseAmount(addonsText())).toFixed(2);
      const grouped = total.replace(/\B(?=(\d{3})+(?!\d))/g, ",");
      const ends = moneyEnds(txt(baseEl));
      each("[data-mk-ba-subtotal]", function(el) {
        setText(el, ends.prefix + grouped + ends.suffix);
      });
    }
    function refreshSummary() {
      const date = val("cp-bf-book-date") || val("cp-bf-appt-date");
      const time = val("cp-bf-book-time") || val("cp-bf-appt-slot");
      setRow("date", date ? fmtDate(date) : "");
      setRow("time", time ? fmtTime(time) : "");
      setRow("addons", addonsText());
      refreshDuration();
      refreshGolden();
      refreshSubtotal();
    }
    function syncDraftNote() {
      if (!saved) {
        return;
      }
      const note = bfRoot ? bfRoot.querySelector(".cp-bf-draft-note") : null;
      if (!note) {
        saved.hidden = true;
        return;
      }
      const body = note.querySelector("span");
      const whole = txt(body || note);
      const when = /\(([^()]+)\)\s*$/.exec(whole);
      setText(
        savedText,
        when ? fill(savedTpl, { when: when[1] }) : savedFallback
      );
      const origin = note.querySelector("button");
      if (savedBtn) {
        const label = txt(origin);
        if (label) {
          setText(savedBtn, label);
        }
        savedBtn.hidden = !origin;
      }
      saved.hidden = false;
    }
    function queueSummary() {
      if (summaryTimer) {
        window.clearTimeout(summaryTimer);
      }
      summaryTimer = window.setTimeout(function() {
        summaryTimer = null;
        refreshSummary();
      }, 0);
    }
    function drawerFocusables() {
      if (!faq) {
        return [];
      }
      return Array.prototype.slice.call(faq.querySelectorAll(FOCUSABLE)).filter(function(el) {
        return !el.disabled && el.offsetParent !== null;
      });
    }
    function openFaq() {
      if (!faq || faqOpen) {
        return;
      }
      faqOpen = true;
      if (faqCloseTimer) {
        window.clearTimeout(faqCloseTimer);
        faqCloseTimer = null;
      }
      faq.hidden = false;
      if (scrim) {
        scrim.hidden = false;
      }
      document.body.classList.add("mk-ba-locked");
      void faq.offsetWidth;
      faq.classList.add("is-open");
      if (scrim) {
        scrim.classList.add("is-open");
      }
      if (faqBtn) {
        faqBtn.setAttribute("aria-expanded", "true");
      }
      const heading = faq.querySelector("#mk-ba-faq-h") || faq.querySelector(".mk-ba__faq-title");
      if (heading) {
        if (!heading.hasAttribute("tabindex")) {
          heading.setAttribute("tabindex", "-1");
        }
        heading.focus();
      } else {
        const first = drawerFocusables()[0];
        if (first) {
          first.focus();
        }
      }
    }
    function closeFaq(restoreFocus) {
      if (!faq || !faqOpen) {
        return;
      }
      faqOpen = false;
      faq.classList.remove("is-open");
      if (scrim) {
        scrim.classList.remove("is-open");
      }
      if (faqBtn) {
        faqBtn.setAttribute("aria-expanded", "false");
      }
      document.body.classList.remove("mk-ba-locked");
      if (faqCloseTimer) {
        window.clearTimeout(faqCloseTimer);
      }
      faqCloseTimer = window.setTimeout(
        function() {
          faqCloseTimer = null;
          if (faqOpen) {
            return;
          }
          faq.hidden = true;
          if (scrim) {
            scrim.hidden = true;
          }
        },
        reducedMotion() ? 0 : DRAWER_MS
      );
      if (restoreFocus !== false && faqBtn) {
        faqBtn.focus();
      }
    }
    function trapFocus(e) {
      if (!faqOpen || e.key !== "Tab") {
        return;
      }
      const items = drawerFocusables();
      if (!items.length) {
        e.preventDefault();
        return;
      }
      const first = items[0];
      const last = items[items.length - 1];
      var active = document.activeElement;
      if (!faq.contains(active)) {
        e.preventDefault();
        (e.shiftKey ? last : first).focus();
        return;
      }
      if (e.shiftKey && active === first) {
        e.preventDefault();
        last.focus();
      } else if (!e.shiftKey && active === last) {
        e.preventDefault();
        first.focus();
      }
    }
    function referrerIsUsable() {
      if (!(window.history && window.history.length > 1)) {
        return false;
      }
      const ref = document.referrer;
      if (!ref) {
        return false;
      }
      try {
        const u = new URL(ref, window.location.href);
        return u.origin === window.location.origin && u.pathname !== window.location.pathname;
      } catch (e) {
        return false;
      }
    }
    function hasStarted() {
      if (isComplete()) {
        return false;
      }
      if (val("cp-bf-fname") || val("cp-bf-lname") || val("cp-bf-email")) {
        return true;
      }
      return isPastFirstStep();
    }
    function doClose() {
      if (hasStarted() && !window.confirm(leaveMsg)) {
        return;
      }
      if (referrerIsUsable()) {
        window.history.back();
        return;
      }
      window.location.href = attr(root, "data-mk-ba-close-url", "/");
    }
    function stopHoldCountdown() {
      if (holdTimer) {
        window.clearInterval(holdTimer);
        holdTimer = null;
      }
      if (hold) {
        hold.hidden = true;
        hold.classList.remove("is-urgent");
        hold.textContent = "";
      }
    }
    function startHoldCountdown(seconds) {
      const total = parseInt(seconds, 10);
      if (!hold || !(total > 0)) {
        stopHoldCountdown();
        return;
      }
      const endsAt = Date.now() + total * 1e3;
      if (holdTimer) {
        window.clearInterval(holdTimer);
        holdTimer = null;
      }
      hold.hidden = false;
      function tick() {
        const left = (endsAt - Date.now()) / 1e3;
        if (left <= 0) {
          stopHoldCountdown();
          return;
        }
        hold.textContent = fill(holdTpl, { time: fmtClock(left) });
        hold.classList.toggle("is-urgent", left <= 120);
      }
      tick();
      holdTimer = window.setInterval(tick, 1e3);
    }
    if (pills && window.MutationObserver) {
      new MutationObserver(function() {
        syncStep();
      }).observe(pills, {
        attributes: true,
        attributeFilter: ["class"],
        childList: true,
        subtree: true
      });
    }
    if (bfRoot) {
      bfRoot.addEventListener("click", queueSummary);
      bfRoot.addEventListener("input", queueSummary);
      bfRoot.addEventListener("change", queueSummary);
      if (window.MutationObserver) {
        new MutationObserver(function() {
          syncDraftNote();
          refreshDuration();
          refreshGolden();
        }).observe(bfRoot, {
          childList: true,
          attributes: true,
          attributeFilter: [
            "data-bf-duration-mins",
            "data-bf-slot-golden"
          ]
        });
      }
    }
    if (savedBtn) {
      savedBtn.addEventListener("click", function() {
        const note = bfRoot ? bfRoot.querySelector(".cp-bf-draft-note") : null;
        const origin = note ? note.querySelector("button") : null;
        if (origin) {
          origin.click();
        }
      });
    }
    Array.prototype.forEach.call(
      root.querySelectorAll("[data-mk-ba-chat-open]"),
      function(btn) {
        btn.addEventListener("click", function(e) {
          e.preventDefault();
          if (typeof window.mankaiConvWidgetOpen === "function") {
            window.mankaiConvWidgetOpen();
            return;
          }
          window.mankaiConvWidgetPendingOpen = true;
          window.dispatchEvent(new Event("cp-conv-widget-open"));
        });
      }
    );
    if (faqBtn && !faq) {
      faqBtn.hidden = true;
    } else if (faqBtn) {
      faqBtn.addEventListener("click", function() {
        if (faqOpen) {
          closeFaq();
        } else {
          openFaq();
        }
      });
    }
    Array.prototype.forEach.call(
      root.querySelectorAll("[data-mk-ba-faq-close]"),
      function(btn) {
        btn.addEventListener("click", function() {
          closeFaq();
        });
      }
    );
    if (scrim) {
      scrim.addEventListener("click", function() {
        closeFaq();
      });
    }
    Array.prototype.forEach.call(
      root.querySelectorAll("[data-mk-ba-close]"),
      function(btn) {
        btn.addEventListener("click", function(e) {
          e.preventDefault();
          doClose();
        });
      }
    );
    document.addEventListener("keydown", function(e) {
      if (!faqOpen) {
        return;
      }
      if (e.key === "Escape" || e.key === "Esc") {
        e.preventDefault();
        closeFaq();
        return;
      }
      trapFocus(e);
    });
    syncStep();
    refreshSummary();
    syncDraftNote();
    return {
      __mkba: true,
      startHoldCountdown,
      stopHoldCountdown,
      refreshSummary,
      syncStep,
      openFaq,
      closeFaq
    };
  }
  function boot() {
    const api = init(document.querySelector("[data-mk-ba]"));
    if (api) {
      window.mankaiBookingApp = api;
    }
  }
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", boot);
  } else {
    boot();
  }
})();
