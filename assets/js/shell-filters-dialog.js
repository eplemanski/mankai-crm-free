(function() {
  function bind(fBtn, fPanel) {
    const scrim = fPanel.querySelector(
      ".cp-ap-shell-filters-dialog__scrim"
    );
    const fClose = fPanel.querySelector(
      ".cp-ap-shell-filters-dialog__close"
    );
    function isNarrow() {
      try {
        return window.matchMedia && window.matchMedia("(max-width:900px)").matches;
      } catch {
        return false;
      }
    }
    function closeFilters() {
      fPanel.setAttribute("hidden", "");
      fBtn.setAttribute("aria-expanded", "false");
      document.body.style.overflow = "";
      if (typeof fBtn.focus === "function") {
        window.setTimeout(function() {
          try {
            fBtn.focus();
          } catch {
          }
        }, 0);
      }
    }
    function openFilters() {
      fPanel.removeAttribute("hidden");
      fBtn.setAttribute("aria-expanded", "true");
      if (isNarrow()) {
        document.body.style.overflow = "hidden";
      }
    }
    fBtn.addEventListener("click", function(e) {
      e.stopPropagation();
      if (fPanel.hasAttribute("hidden")) {
        openFilters();
      } else {
        closeFilters();
      }
    });
    if (scrim) {
      scrim.addEventListener("click", closeFilters);
    }
    if (fClose) {
      fClose.addEventListener("click", closeFilters);
    }
    document.addEventListener("click", function(e) {
      if (fPanel.hasAttribute("hidden") || isNarrow()) {
        return;
      }
      if (!fPanel.contains(e.target) && !fBtn.contains(e.target)) {
        closeFilters();
      }
    });
    document.addEventListener("keydown", function(e) {
      if (e.key === "Escape" && !fPanel.hasAttribute("hidden")) {
        closeFilters();
      }
    });
  }
  if (window.mankaiShellFiltersDialogBooted) {
    return;
  }
  window.mankaiShellFiltersDialogBooted = true;
  document.addEventListener("DOMContentLoaded", function() {
    document.querySelectorAll(".cp-ap-shell-filters-dialog[id]").forEach(function(fPanel) {
      const fBtn = document.querySelector(
        '[aria-controls="' + fPanel.id + '"]'
      );
      if (fBtn) {
        bind(fBtn, fPanel);
      }
    });
  });
})();
