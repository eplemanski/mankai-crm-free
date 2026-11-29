(function() {
  "use strict";
  const TIGHT = "cpm-mobile-header--tight";
  function fit(bar) {
    const title = bar.querySelector(".cpm-mobile-header__title");
    const action = bar.querySelector(
      ".cpm-mobile-header__actions .cpm-action-primary"
    );
    const label = action && action.querySelector(".cpm-action__label");
    if (!title || !label || !action.querySelector("svg")) {
      return;
    }
    bar.classList.remove(TIGHT);
    if (title.scrollWidth <= title.clientWidth + 1) {
      return;
    }
    const words = label.textContent.trim();
    if (words && !action.hasAttribute("aria-label")) {
      action.setAttribute("aria-label", words);
    }
    if (words && !action.hasAttribute("title")) {
      action.setAttribute("title", words);
    }
    bar.classList.add(TIGHT);
  }
  function fitAll() {
    document.querySelectorAll(".cpm-mobile-header--has-action").forEach(fit);
  }
  let queued = false;
  function fitSoon() {
    if (queued) {
      return;
    }
    queued = true;
    window.requestAnimationFrame(function() {
      queued = false;
      fitAll();
    });
  }
  function start() {
    fitAll();
    if (document.fonts && document.fonts.ready) {
      document.fonts.ready.then(fitSoon);
    }
    window.addEventListener("resize", fitSoon);
    if ("MutationObserver" in window) {
      const watch = new window.MutationObserver(fitSoon);
      document.querySelectorAll(".cpm-mobile-header__title").forEach(function(title) {
        watch.observe(title, {
          childList: true,
          subtree: true,
          characterData: true
        });
      });
    }
  }
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", start);
  } else {
    start();
  }
})();
