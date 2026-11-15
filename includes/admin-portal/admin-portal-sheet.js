(function() {
  const BODY_OPEN = "cp-admin-portal--cpm-sheet-open";
  function getSheet(id) {
    if (!id) {
      return null;
    }
    return document.getElementById(id);
  }
  function getScrim(id) {
    if (!id) {
      return null;
    }
    const nodes = document.querySelectorAll("[data-sheet-scrim]");
    for (let s = 0; s < nodes.length; s++) {
      if (nodes[s].getAttribute("data-sheet-scrim") === id) {
        return nodes[s];
      }
    }
    return document.getElementById(id + "-scrim");
  }
  function updateBodyScrollLock() {
    const sheets = document.querySelectorAll(".cpm-sheet");
    let any = false;
    for (let i = 0; i < sheets.length; i++) {
      if (!sheets[i].hidden) {
        any = true;
        break;
      }
    }
    document.body.classList.toggle(BODY_OPEN, any);
  }
  function setTriggersExpanded(sheetId, expanded) {
    if (!sheetId) {
      return;
    }
    const triggers = document.querySelectorAll("[data-sheet-target]");
    for (let j = 0; j < triggers.length; j++) {
      if (triggers[j].getAttribute("data-sheet-target") === sheetId) {
        triggers[j].setAttribute(
          "aria-expanded",
          expanded ? "true" : "false"
        );
      }
    }
  }
  function openSheet(id) {
    const sheet = getSheet(id);
    if (!sheet || !sheet.classList.contains("cpm-sheet")) {
      return;
    }
    const open = document.querySelectorAll(".cpm-sheet:not([hidden])");
    for (let k = 0; k < open.length; k++) {
      if (open[k].id && open[k].id !== id) {
        closeSheet(open[k].id);
      }
    }
    const scrim = getScrim(id);
    readySwipe(sheet);
    sheet.hidden = false;
    sheet.offsetHeight;
    sheet.classList.add("cpm-sheet--visible");
    if (scrim) {
      scrim.hidden = false;
    }
    if (scrim) {
      scrim.offsetHeight;
      scrim.classList.add("cpm-sheet-scrim--visible");
    }
    setTriggersExpanded(id, true);
    updateBodyScrollLock();
    if (window.mankaiShellA11y) {
      window.mankaiShellA11y.activate(sheet, {
        onEscape() {
          closeSheet(id);
        }
      });
      return;
    }
    try {
      const closeBtn = sheet.querySelector("[data-sheet-close]");
      if (closeBtn && typeof closeBtn.focus === "function") {
        closeBtn.focus();
      }
    } catch (e) {
    }
  }
  function closeSheet(id) {
    const sheet = getSheet(id);
    if (!sheet) {
      return;
    }
    if (window.mankaiShellA11y) {
      window.mankaiShellA11y.deactivate(sheet);
    }
    const scrim = getScrim(id);
    sheet.classList.remove("cpm-sheet--visible");
    sheet.hidden = true;
    if (scrim) {
      scrim.hidden = true;
    }
    if (scrim) {
      scrim.classList.remove("cpm-sheet-scrim--visible");
    }
    setTriggersExpanded(id, false);
    updateBodyScrollLock();
    const swipeOf = swipeParts.get(sheet);
    if (drag && drag.parts === swipeOf) {
      drag = null;
    }
    settleSwipe(swipeOf);
  }
  function closeAllSheets() {
    const sheets = document.querySelectorAll(".cpm-sheet");
    for (let i = 0; i < sheets.length; i++) {
      if (!sheets[i].hidden && sheets[i].id) {
        closeSheet(sheets[i].id);
      }
    }
  }
  const SWIPE_SLOP_PX = 10;
  const SWIPE_AXIS_RATIO = 1.5;
  const SWIPE_CLOSE_FRACTION = 1 / 3;
  const SWIPE_FLICK_SPEED = 0.5;
  const SWIPE_FLICK_MIN_PX = 24;
  const SWIPE_CLICK_QUIET_MS = 400;
  const SWIPE_EASING = "cubic-bezier(0.32, 0.72, 0, 1)";
  const SWIPE_NO_DRAG = 'a[href], button, input, select, textarea, label, summary, [role="button"], [role="link"], [role="tab"], [role="slider"], [contenteditable]:not([contenteditable="false"]), [data-sheet-nodrag]';
  const SWIPE_BUSY = '[aria-busy="true"], .is-busy, .is-saving, .cpm-sheet-form__actions button:disabled, button[type="submit"]:disabled';
  const swipeParts = new window.WeakMap();
  let drag = null;
  let dragClickQuietUntil = 0;
  function prefersReducedMotion() {
    return typeof window.matchMedia === "function" && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  }
  function sheetSwipeParts(sheet) {
    return {
      panel: sheet,
      header: sheet.querySelector(".cpm-sheet__header"),
      scrim: getScrim(sheet.id),
      closer: sheet.querySelector(
        ".cpm-sheet__header [data-sheet-close]"
      ),
      isOpen() {
        return !sheet.hidden && sheet.classList.contains("cpm-sheet--visible");
      }
    };
  }
  function wireSwipe(parts) {
    const panel = parts && parts.panel;
    if (!panel || swipeParts.has(panel)) {
      return;
    }
    if ("function" !== typeof parts.isOpen) {
      parts.isOpen = function() {
        return panel.getClientRects().length > 0;
      };
    }
    swipeParts.set(panel, parts);
    panel.addEventListener("touchstart", onSwipeStart, { passive: true });
    panel.addEventListener("touchmove", onSwipeMove, { passive: false });
    panel.addEventListener("touchend", onSwipeEnd, { passive: true });
    panel.addEventListener("touchcancel", onSwipeEnd, { passive: true });
    panel.addEventListener("click", onSwipeClick, true);
  }
  function readySwipe(sheet) {
    if (!swipeParts.has(sheet)) {
      wireSwipe(sheetSwipeParts(sheet));
    }
    settleSwipe(swipeParts.get(sheet));
  }
  function settleSwipe(parts) {
    if (!parts) {
      return;
    }
    parts.leaving = false;
    parts.panel.style.transition = "";
    parts.panel.style.transform = "";
    parts.panel.style.willChange = "";
    if (parts.scrim) {
      parts.scrim.style.transition = "";
      parts.scrim.style.opacity = "";
    }
  }
  function swipeBlocked(parts) {
    return !parts.isOpen() || !!parts.leaving || !!parts.panel.querySelector(SWIPE_BUSY) || !!document.querySelector(".cp-portal-dialog-overlay");
  }
  function canScrollUp(target, panel) {
    for (let el = target; el && el !== panel; el = el.parentElement) {
      if (el.scrollTop > 0) {
        const overflow = window.getComputedStyle(el).overflowY;
        if ("auto" === overflow || "scroll" === overflow) {
          return true;
        }
      }
    }
    return false;
  }
  function restingOffset(panel) {
    const matrix = /^matrix(3d)?\((.+)\)$/.exec(
      window.getComputedStyle(panel).transform
    );
    const y = matrix ? parseFloat(matrix[2].split(",")[matrix[1] ? 13 : 5]) : 0;
    return Math.max(0, y || 0);
  }
  function findTouch(list, id) {
    for (let i = 0; i < list.length; i++) {
      if (list[i].identifier === id) {
        return list[i];
      }
    }
    return null;
  }
  function onSwipeStart(e) {
    const parts = swipeParts.get(e.currentTarget);
    if (!parts) {
      return;
    }
    if (drag && "drag" === drag.mode) {
      settleSwipe(drag.parts);
    }
    const touch = e.changedTouches[0];
    const target = e.target;
    const control = target.closest ? target.closest(SWIPE_NO_DRAG) : null;
    const inHeader = !!parts.header && parts.header.contains(target);
    const free = 1 === e.touches.length && !swipeBlocked(parts) && !(control && parts.panel.contains(control)) && (inHeader || !canScrollUp(target, parts.panel));
    drag = {
      parts,
      mode: free ? "wait" : "ignore",
      id: touch.identifier,
      x0: touch.clientX,
      y0: touch.clientY,
      samples: [{ y: touch.clientY, t: e.timeStamp }],
      offset: 0,
      base: 0,
      height: 0,
      moves: false
    };
  }
  function onSwipeMove(e) {
    const g = drag;
    if (!g || "ignore" === g.mode) {
      return;
    }
    if (e.touches.length > 1) {
      g.mode = "ignore";
      settleSwipe(g.parts);
      return;
    }
    const touch = findTouch(e.changedTouches, g.id);
    if (!touch) {
      return;
    }
    if ("wait" === g.mode) {
      decideSwipe(g, touch, e);
    }
    if ("drag" === g.mode) {
      followSwipe(g, touch, e);
    }
  }
  function decideSwipe(g, touch, e) {
    const dx = touch.clientX - g.x0;
    const dy = touch.clientY - g.y0;
    if (Math.max(Math.abs(dx), Math.abs(dy)) < SWIPE_SLOP_PX) {
      return;
    }
    if (dy <= 0 || dy < SWIPE_AXIS_RATIO * Math.abs(dx) || !e.cancelable) {
      g.mode = "ignore";
      return;
    }
    g.mode = "drag";
    g.y0 = touch.clientY;
    g.height = g.parts.panel.getBoundingClientRect().height;
    g.base = restingOffset(g.parts.panel);
    g.moves = !prefersReducedMotion();
    if (g.moves) {
      g.parts.panel.style.transition = "none";
      g.parts.panel.style.willChange = "transform";
      if (g.parts.scrim) {
        g.parts.scrim.style.transition = "none";
      }
    }
  }
  function followSwipe(g, touch, e) {
    if (e.cancelable) {
      e.preventDefault();
    }
    g.offset = Math.min(
      g.height,
      Math.max(0, g.base + touch.clientY - g.y0)
    );
    g.samples.push({ y: touch.clientY, t: e.timeStamp });
    while (g.samples.length > 2 && e.timeStamp - g.samples[0].t > 120) {
      g.samples.shift();
    }
    if (g.moves) {
      g.parts.panel.style.transform = "translate3d(0," + g.offset + "px,0)";
      if (g.parts.scrim) {
        g.parts.scrim.style.opacity = String(1 - g.offset / g.height);
      }
    }
  }
  function onSwipeEnd(e) {
    const g = drag;
    if (!g || !findTouch(e.changedTouches, g.id)) {
      return;
    }
    drag = null;
    if ("drag" !== g.mode) {
      return;
    }
    dragClickQuietUntil = window.performance.now() + SWIPE_CLICK_QUIET_MS;
    if ("touchcancel" === e.type) {
      settleSwipe(g.parts);
      return;
    }
    releaseSwipe(g, e);
  }
  function releaseSwipe(g, e) {
    const last = g.samples[g.samples.length - 1];
    const first = g.samples[0];
    const speed = e.timeStamp - last.t > 80 ? 0 : (last.y - first.y) / Math.max(last.t - first.t, 16);
    const far = g.offset >= g.height * SWIPE_CLOSE_FRACTION;
    const flick = speed >= SWIPE_FLICK_SPEED && g.offset >= SWIPE_FLICK_MIN_PX;
    if ((far || flick) && speed > -SWIPE_FLICK_SPEED && !swipeBlocked(g.parts)) {
      closeBySwipe(g, speed);
      return;
    }
    settleSwipe(g.parts);
  }
  function closeBySwipe(g, speed) {
    const parts = g.parts;
    if (!g.moves) {
      pressClose(parts);
      return;
    }
    const leaving = {};
    parts.leaving = leaving;
    const ms = Math.round(
      Math.min(
        240,
        Math.max(
          110,
          (g.height - g.offset) / Math.max(speed, 1.2)
        )
      )
    );
    parts.panel.style.transition = "transform " + ms + "ms " + SWIPE_EASING;
    parts.panel.style.transform = "translate3d(0," + (g.height + 32) + "px,0)";
    if (parts.scrim) {
      parts.scrim.style.transition = "opacity " + ms + "ms ease";
      parts.scrim.style.opacity = "0";
    }
    window.setTimeout(function() {
      if (parts.leaving === leaving) {
        pressClose(parts);
      }
    }, ms + 30);
  }
  function pressClose(parts) {
    parts.leaving = false;
    if (parts.isOpen()) {
      if (parts.closer) {
        parts.closer.click();
      } else if (parts.panel.id) {
        closeSheet(parts.panel.id);
      }
    }
    settleSwipe(parts);
  }
  function onSwipeClick(e) {
    if (e.isTrusted && window.performance.now() < dragClickQuietUntil) {
      e.stopPropagation();
      e.preventDefault();
    }
  }
  function syncInitialAria() {
    const triggers = document.querySelectorAll("[data-sheet-target]");
    for (let i = 0; i < triggers.length; i++) {
      const sid = triggers[i].getAttribute("data-sheet-target");
      if (!sid) {
        continue;
      }
      const sh = getSheet(sid);
      if (!sh) {
        continue;
      }
      if (!triggers[i].hasAttribute("aria-expanded")) {
        triggers[i].setAttribute(
          "aria-expanded",
          sh.hidden ? "false" : "true"
        );
      }
    }
  }
  function initSheetUi() {
    syncInitialAria();
    const frames = document.querySelectorAll(".cpm-sheet");
    for (let f = 0; f < frames.length; f++) {
      wireSwipe(sheetSwipeParts(frames[f]));
    }
    document.addEventListener(
      "click",
      function(e) {
        const openEl = e.target.closest ? e.target.closest("[data-sheet-target]") : null;
        if (openEl) {
          e.preventDefault();
          const sid = openEl.getAttribute("data-sheet-target");
          if (sid) {
            openSheet(sid);
          }
          return;
        }
        const closeEl = e.target.closest ? e.target.closest("[data-sheet-close]") : null;
        if (closeEl) {
          e.preventDefault();
          const cid = closeEl.getAttribute("data-sheet-close");
          if (cid) {
            closeSheet(cid);
          }
          return;
        }
        const scrimEl = e.target.closest ? e.target.closest("[data-sheet-scrim]") : null;
        if (scrimEl && e.target === scrimEl) {
          const scrimId = scrimEl.getAttribute("data-sheet-scrim");
          if (scrimId) {
            closeSheet(scrimId);
          }
        }
      },
      false
    );
    document.addEventListener(
      "keydown",
      function(e) {
        if (e.key !== "Escape") {
          return;
        }
        const open = document.querySelector(
          ".cpm-sheet:not([hidden])"
        );
        if (!open) {
          return;
        }
        closeAllSheets();
        e.stopPropagation();
      },
      true
    );
  }
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", initSheetUi);
  } else {
    initSheetUi();
  }
  window.mankaiAdminPortalSheet = {
    open: openSheet,
    close: closeSheet,
    closeAll: closeAllSheets,
    swipe: wireSwipe
  };
})();
