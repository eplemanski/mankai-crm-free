(function() {
  "use strict";
  function historyBackAvailable() {
    try {
      return window.history.length > 1;
    } catch (e) {
      return false;
    }
  }
  document.addEventListener(
    "click",
    function(ev) {
      const el = ev.target && ev.target.closest && ev.target.closest("a.cp-nav-back");
      if (!el) {
        return;
      }
      if (el.getAttribute("data-cp-nav-back") !== "history") {
        return;
      }
      if (ev.defaultPrevented) {
        return;
      }
      if (ev.button !== 0 || ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey) {
        return;
      }
      const href = el.getAttribute("href") || "";
      if (!href || href === "#" || href.slice(0, 11).toLowerCase() === "javascript:") {
        return;
      }
      if (!historyBackAvailable()) {
        return;
      }
      ev.preventDefault();
      window.history.back();
    },
    false
  );
})();
