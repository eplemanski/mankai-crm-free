(function() {
  "use strict";
  let cpVvSyncFrame = 0;
  const cpVvLast = { top: "", left: "", width: "", height: "" };
  function cpMobileSurfaceNeedsViewportSync() {
    const body = document.body;
    if (!body || !body.classList || !body.classList.contains("cp-admin-portal--mobile-surface")) {
      return true;
    }
    return !!document.querySelector(
      ".cpm-sheet--visible, .cp-admin-portal-sidebar--open, .cp-sv-side-panel.is-open"
    );
  }
  function cpSyncVisualViewport() {
    if (!cpMobileSurfaceNeedsViewportSync()) {
      return;
    }
    const root = document.documentElement;
    const vv = window.visualViewport;
    let top;
    let left;
    let width;
    let height;
    if (vv) {
      top = vv.offsetTop + "px";
      left = vv.offsetLeft + "px";
      width = Math.max(0, Math.ceil(vv.width)) + "px";
      height = Math.max(0, Math.ceil(vv.height)) + "px";
    } else {
      top = "0px";
      left = "0px";
      width = window.innerWidth + "px";
      height = window.innerHeight + "px";
    }
    if (cpVvLast.top === top && cpVvLast.left === left && cpVvLast.width === width && cpVvLast.height === height) {
      return;
    }
    cpVvLast.top = top;
    cpVvLast.left = left;
    cpVvLast.width = width;
    cpVvLast.height = height;
    root.style.setProperty("--cp-vv-top", top);
    root.style.setProperty("--cp-vv-left", left);
    root.style.setProperty("--cp-vv-width", width);
    root.style.setProperty("--cp-vv-height", height);
  }
  function cpScheduleVisualViewportSync() {
    if (cpVvSyncFrame) {
      return;
    }
    cpVvSyncFrame = window.requestAnimationFrame(function() {
      cpVvSyncFrame = 0;
      cpSyncVisualViewport();
    });
  }
  if (window.visualViewport) {
    window.visualViewport.addEventListener(
      "resize",
      cpScheduleVisualViewportSync
    );
    window.visualViewport.addEventListener(
      "scroll",
      cpScheduleVisualViewportSync
    );
  }
  window.addEventListener("resize", cpScheduleVisualViewportSync);
  window.addEventListener("orientationchange", function() {
    window.setTimeout(cpScheduleVisualViewportSync, 300);
  });
  cpSyncVisualViewport();
  document.addEventListener("click", function(e) {
    if (!window.matchMedia || !window.matchMedia("(max-width: 1024px)").matches) {
      return;
    }
    const t = e.target;
    if (!t || !t.classList || t.closest && t.closest("[data-mankai-app]") || !t.classList.contains("cp-sv-side-panel-backdrop") || !t.classList.contains("is-visible")) {
      return;
    }
    let el = t.nextElementSibling;
    while (el) {
      if (el.classList && el.classList.contains("cp-sv-side-panel") && el.classList.contains("is-open")) {
        const closeBtn = el.querySelector(".cp-sv-side-panel__close");
        if (closeBtn) {
          closeBtn.click();
        }
        break;
      }
      el = el.nextElementSibling;
    }
  });
  function refreshBodyScrollLock() {
    if (document.body.hasAttribute("data-mankai-app-lock")) {
      return;
    }
    document.body.style.overflow = "";
  }
  function run() {
    refreshBodyScrollLock();
    window.addEventListener("resize", refreshBodyScrollLock);
  }
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", run);
  } else {
    run();
  }
})();
