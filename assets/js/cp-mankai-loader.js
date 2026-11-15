(function() {
  "use strict";
  const BOOT_MIN_VISIBLE_MS = 0;
  const WAIT_MIN_VISIBLE_MS = 300;
  const WAIT_SHOW_AFTER_MS = 200;
  const FADE_MS = 280;
  const MAX_VISIBLE_MS = 12e3;
  const WARM_KEY = "cp_mankai_staff_boot_warm";
  const SMALL_SWAP = [
    ["begin='1.1s'", "begin='0.35s'"],
    ["begin='1.85s'", "begin='1.1s'"]
  ];
  let overlay = null;
  let reasons = /* @__PURE__ */ Object.create(null);
  let waitShowTimer = null;
  let waitShownAt = 0;
  let fading = false;
  let bootDone = false;
  let maxTimer = null;
  let logoMarkup = "";
  let paneMarks = 0;
  function reducedMotion() {
    return !!(window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches);
  }
  function timing() {
    if (reducedMotion()) {
      return { boot: 0, wait: 0, fade: 120 };
    }
    return {
      boot: BOOT_MIN_VISIBLE_MS,
      wait: WAIT_MIN_VISIBLE_MS,
      fade: FADE_MS
    };
  }
  function node() {
    if (!overlay) {
      overlay = document.getElementById("cp-mankai-loader");
    }
    return overlay;
  }
  function shellRoot() {
    return document.querySelector(".cp-admin-portal-shell");
  }
  function reasonCount() {
    let n = 0;
    for (const k in reasons) {
      if (Object.prototype.hasOwnProperty.call(reasons, k) && reasons[k] > 0) {
        n += reasons[k];
      }
    }
    return n;
  }
  function isWarmStaffNav() {
    try {
      if (sessionStorage.getItem(WARM_KEY) !== "1") {
        return false;
      }
      const nav = performance.getEntriesByType && performance.getEntriesByType("navigation")[0];
      if (nav && nav.type === "reload") {
        return false;
      }
      const ref = document.referrer || "";
      if (!ref) {
        return false;
      }
      const refUrl = new URL(ref, window.location.href);
      if (refUrl.origin !== window.location.origin) {
        return false;
      }
      if ((refUrl.searchParams.get("page") || "") === "mankai") {
        return true;
      }
      return refUrl.pathname.indexOf("/mkportal") !== -1;
    } catch {
      return false;
    }
  }
  function markWarmStaffNav() {
    try {
      sessionStorage.setItem(WARM_KEY, "1");
    } catch {
    }
  }
  function mountRoot() {
    if (document.body) {
      return document.body;
    }
    return shellRoot();
  }
  function introAnimations(el) {
    if (!el.getAnimations) {
      return [];
    }
    return el.getAnimations({ subtree: true }).filter(function(animation) {
      return animation.animationName;
    });
  }
  function readClocks(el) {
    try {
      return introAnimations(el).map(function(animation) {
        return animation.currentTime;
      });
    } catch {
      return [];
    }
  }
  function restoreClocks(el, clocks) {
    try {
      const animations = introAnimations(el);
      if (animations.length !== clocks.length) {
        return;
      }
      animations.forEach(function(animation, i) {
        if (typeof clocks[i] === "number") {
          animation.currentTime = clocks[i];
        }
      });
    } catch {
    }
  }
  function ensureInShell() {
    const el = node();
    const root = mountRoot();
    if (!el || !root) {
      return;
    }
    if (el.parentNode !== root) {
      const clocks = readClocks(el);
      root.insertBefore(el, root.firstChild);
      restoreClocks(el, clocks);
    }
  }
  function setMainInert(on) {
    const main = document.getElementById("cp-admin-main");
    if (!main) {
      return;
    }
    if (on) {
      main.setAttribute("inert", "");
    } else {
      main.removeAttribute("inert");
    }
  }
  function logo() {
    const mark = logoMarkup ? null : node() && node().querySelector(".cp-mankai-spin");
    if (mark) {
      logoMarkup = mark.outerHTML;
    }
    if (!logoMarkup) {
      return "";
    }
    paneMarks += 1;
    let out = logoMarkup.replace(
      "cp-mankai-spin--lg",
      "cp-mankai-spin--sm"
    );
    SMALL_SWAP.forEach(function(pair) {
      out = out.split(pair[0]).join(pair[1]);
    });
    return out.replace(
      "%3C/svg%3E",
      "%3C!--p" + paneMarks + "--%3E%3C/svg%3E"
    );
  }
  function paintVisible() {
    const el = node();
    if (!el) {
      return;
    }
    ensureInShell();
    fading = false;
    el.hidden = false;
    el.removeAttribute("hidden");
    el.classList.remove("cp-mankai-loader--pane");
    el.classList.add("is-visible");
    el.classList.remove("is-fading");
    el.setAttribute("aria-hidden", "false");
    setMainInert(true);
  }
  function pauseLoaderAnimations(el) {
    const turn = el && el.querySelector(".cp-mankai-spin__turn");
    if (turn) {
      turn.style.animationPlayState = "paused";
    }
  }
  function detachLoader(el) {
    if (!el || !el.parentNode) {
      return;
    }
    pauseLoaderAnimations(el);
    el.parentNode.removeChild(el);
    overlay = null;
  }
  function paintHidden() {
    const el = node();
    if (!el || fading) {
      return;
    }
    fading = true;
    el.classList.add("is-fading");
    setMainInert(false);
    window.setTimeout(function() {
      el.classList.remove("is-visible", "is-fading");
      el.hidden = true;
      el.setAttribute("hidden", "");
      el.setAttribute("aria-hidden", "true");
      setMainInert(false);
      fading = false;
      waitShownAt = 0;
      markWarmStaffNav();
      detachLoader(el);
    }, timing().fade);
  }
  function mainPainted() {
    const main = document.getElementById("cp-admin-main");
    if (!main) {
      return false;
    }
    return main.textContent.replace(/\s+/g, "").length > 0;
  }
  function bootStartedAt() {
    if (typeof window.cpMankaiLoaderBootAt === "number") {
      return window.cpMankaiLoaderBootAt;
    }
    return Date.now();
  }
  function tryBootHide() {
    if (bootDone) {
      return;
    }
    if (!mainPainted()) {
      return;
    }
    const need = timing().boot;
    const wait = need - (Date.now() - bootStartedAt());
    if (wait > 0) {
      window.setTimeout(tryBootHide, wait);
      return;
    }
    bootDone = true;
    if (reasonCount() > 0) {
      waitShownAt = Date.now();
      return;
    }
    paintHidden();
  }
  function show(reason) {
    reason = String(reason || "app");
    reasons[reason] = (reasons[reason] || 0) + 1;
    const el = node();
    if (el && !el.hidden && el.classList.contains("is-visible") && !el.classList.contains("is-fading")) {
      if (!waitShownAt) {
        waitShownAt = Date.now();
      }
      return;
    }
    if (waitShowTimer) {
      return;
    }
    waitShowTimer = window.setTimeout(function() {
      waitShowTimer = null;
      if (reasonCount() < 1) {
        return;
      }
      waitShownAt = Date.now();
      paintVisible();
    }, WAIT_SHOW_AFTER_MS);
  }
  function hide(reason) {
    reason = String(reason || "app");
    if (reasons[reason]) {
      reasons[reason] -= 1;
      if (reasons[reason] <= 0) {
        delete reasons[reason];
      }
    }
    if (reasonCount() > 0) {
      return;
    }
    if (waitShowTimer) {
      window.clearTimeout(waitShowTimer);
      waitShowTimer = null;
      return;
    }
    if (!bootDone) {
      return;
    }
    if (!waitShownAt) {
      paintHidden();
      return;
    }
    const remain = timing().wait - (Date.now() - waitShownAt);
    if (remain > 0) {
      window.setTimeout(paintHidden, remain);
    } else {
      paintHidden();
    }
  }
  window.cpMankaiLoader = {
    show,
    hide,
    logo
  };
  function armMaxTimer() {
    window.clearTimeout(maxTimer);
    maxTimer = window.setTimeout(function() {
      bootDone = true;
      reasons = /* @__PURE__ */ Object.create(null);
      if (waitShowTimer) {
        window.clearTimeout(waitShowTimer);
        waitShowTimer = null;
      }
      paintHidden();
    }, MAX_VISIBLE_MS);
  }
  function armBoot() {
    const el = node();
    if (!el) {
      bootDone = true;
      return;
    }
    armMaxTimer();
    ensureInShell();
    logo();
    if (isWarmStaffNav()) {
      window.clearTimeout(maxTimer);
      bootDone = true;
      el.hidden = true;
      el.setAttribute("hidden", "");
      el.classList.remove("is-visible", "is-fading");
      el.setAttribute("aria-hidden", "true");
      setMainInert(false);
      detachLoader(el);
      return;
    }
    paintVisible();
    tryBootHide();
    if (document.readyState === "loading") {
      document.addEventListener("DOMContentLoaded", tryBootHide);
    }
    window.addEventListener("load", tryBootHide);
  }
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", armBoot);
  } else {
    armBoot();
  }
})();
