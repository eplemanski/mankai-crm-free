(function() {
  "use strict";
  const panel = document.getElementById("cp-account-panel");
  if (!panel || panel.dataset.cpAcctBound === "1") {
    return;
  }
  panel.dataset.cpAcctBound = "1";
  function setMode(mode) {
    panel.dataset.cpAcctMode = mode;
    if (mode === "view") {
      panel.querySelectorAll("details.cp-account-acc[open]").forEach(function(section) {
        section.open = false;
      });
    }
    const body = panel.querySelector(".cp-account-panel__body");
    if (body) {
      body.scrollTop = 0;
    }
  }
  function focusFirst(selector) {
    const target = panel.querySelector(selector);
    if (target) {
      target.focus();
    }
  }
  panel.addEventListener("click", function(event) {
    const from = event.target instanceof Element ? event.target : null;
    if (!from) {
      return;
    }
    if (from.closest("[data-cp-acct-edit]")) {
      setMode("edit");
      focusFirst(".cp-account-acc__head");
    } else if (from.closest("[data-cp-acct-cancel]")) {
      setMode("view");
      focusFirst("[data-cp-acct-edit]");
    }
  });
  new window.MutationObserver(function() {
    if (!panel.classList.contains("is-open")) {
      window.setTimeout(function() {
        if (!panel.classList.contains("is-open")) {
          setMode("view");
        }
      }, 320);
    }
  }).observe(panel, { attributes: true, attributeFilter: ["class"] });
})();
