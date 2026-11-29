(function() {
  if (window.mankaiSettingsDrawersBooted) {
    return;
  }
  window.mankaiSettingsDrawersBooted = true;
  let open = null;
  let opener = null;
  function backdrop() {
    return document.querySelector("[data-cps-drawer-backdrop]");
  }
  function close() {
    if (!open) {
      return;
    }
    const panel = open;
    const shade = backdrop();
    open = null;
    panel.classList.remove("is-open");
    if (shade) {
      shade.classList.remove("is-open");
    }
    document.body.classList.remove("cps-drawer-open");
    panel.dispatchEvent(
      new CustomEvent("cps:drawer-closed", { bubbles: true })
    );
    window.setTimeout(function() {
      if (open !== panel) {
        panel.hidden = true;
      }
      if (!open && shade) {
        shade.hidden = true;
      }
    }, 220);
    if (opener && typeof opener.focus === "function") {
      opener.focus({ preventScroll: true });
    }
    opener = null;
  }
  function show(id, from) {
    const panel = document.getElementById(id);
    if (!panel || !panel.classList.contains("cps-drawer")) {
      return;
    }
    if (open && open !== panel) {
      open.classList.remove("is-open");
      open.hidden = true;
    }
    const shade = backdrop();
    open = panel;
    opener = from || null;
    panel.hidden = false;
    if (shade) {
      shade.hidden = false;
    }
    document.body.classList.add("cps-drawer-open");
    window.requestAnimationFrame(function() {
      panel.classList.add("is-open");
      if (shade) {
        shade.classList.add("is-open");
      }
      const first = panel.querySelector(
        '.cps-drawer__body input:not([type="hidden"]):not([readonly]):not(:disabled), .cps-drawer__body select, .cps-drawer__body textarea'
      );
      const target = first || panel.querySelector(".cps-drawer__close");
      if (target) {
        target.focus({ preventScroll: true });
      }
    });
  }
  document.addEventListener("click", function(e) {
    const trigger = e.target.closest("[data-cps-drawer-open]");
    if (trigger) {
      e.preventDefault();
      show(trigger.getAttribute("data-cps-drawer-open"), trigger);
      return;
    }
    if (open && (e.target.closest("[data-cps-drawer-close]") || e.target.closest("[data-cps-drawer-backdrop]"))) {
      e.preventDefault();
      close();
    }
  });
  document.addEventListener("keydown", function(e) {
    if (e.key === "Escape" && open) {
      e.preventDefault();
      close();
    }
  });
  function fromHash() {
    const id = String(window.location.hash || "").replace(/^#/, "");
    if (id) {
      show(id, null);
    }
  }
  window.addEventListener("hashchange", fromHash);
  function start() {
    fromHash();
    return function stop() {
      open = null;
      opener = null;
      document.body.classList.remove("cps-drawer-open");
    };
  }
  (window.mankaiPageScripts = window.mankaiPageScripts || {}).settingsDrawers = start;
  start();
})();
