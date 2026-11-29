(function() {
  const bar = document.getElementById("cp-ap-context-command-bar");
  const sheet = document.getElementById("cp-ap-action-sheet");
  if (!bar || !sheet) {
    return;
  }
  const barCtx = bar.getAttribute("data-cp-shell-context");
  const sheetCtx = sheet.getAttribute("data-cp-shell-context");
  if (!barCtx || !sheetCtx || barCtx !== sheetCtx) {
    return;
  }
  const openBtn = bar.querySelector(".cp-ap-action-sheet__open");
  const panel = document.getElementById("cp-ap-action-sheet-panel");
  const closeBtn = sheet.querySelector(".cp-ap-action-sheet__close");
  const backdrop = sheet.querySelector(".cp-ap-action-sheet__backdrop");
  let lastFocus = null;
  function closeDd() {
    bar.querySelectorAll("details.cp-ap-context-command-bar__dd").forEach(
      function(el) {
        el.removeAttribute("open");
      }
    );
  }
  function openSheet() {
    lastFocus = sheet.ownerDocument.activeElement;
    closeDd();
    sheet.removeAttribute("hidden");
    sheet.setAttribute("aria-hidden", "false");
    if (openBtn) {
      openBtn.setAttribute("aria-expanded", "true");
    }
    requestAnimationFrame(function() {
      sheet.classList.add("is-open");
    });
    document.body.style.overflow = "hidden";
    if (panel && typeof panel.focus === "function") {
      try {
        panel.focus();
      } catch {
      }
    }
  }
  function closeSheet(opts) {
    opts = opts || {};
    sheet.classList.remove("is-open");
    sheet.setAttribute("hidden", "");
    sheet.setAttribute("aria-hidden", "true");
    if (openBtn) {
      openBtn.setAttribute("aria-expanded", "false");
    }
    document.body.style.overflow = "";
    if (opts.restoreFocus !== false && lastFocus && typeof lastFocus.focus === "function") {
      try {
        lastFocus.focus();
      } catch {
      }
    }
    lastFocus = null;
  }
  window.mankaiCloseApActionSheet = function(opts) {
    if (sheet.hasAttribute("hidden")) {
      return;
    }
    closeSheet(opts || { restoreFocus: false });
  };
  if (openBtn) {
    openBtn.addEventListener("click", function(e) {
      e.preventDefault();
      openSheet();
    });
  }
  if (closeBtn) {
    closeBtn.addEventListener("click", function() {
      closeSheet();
    });
  }
  if (backdrop) {
    backdrop.addEventListener("click", function() {
      closeSheet();
    });
  }
  document.addEventListener(
    "keydown",
    function(e) {
      if (e.key !== "Escape" || sheet.hasAttribute("hidden")) {
        return;
      }
      e.preventDefault();
      e.stopImmediatePropagation();
      closeSheet();
    },
    true
  );
  const bodyEl = sheet.querySelector(".cp-ap-action-sheet__body");
  if (bodyEl) {
    bodyEl.addEventListener("click", function(e) {
      const t = e.target.closest(
        "a.cp-ap-action-sheet__row, button.cp-ap-action-sheet__row, a.cp-ap-action-sheet__menu-item, button.cp-ap-action-sheet__menu-item"
      );
      if (!t || t.classList.contains("cp-ap-action-sheet__close")) {
        return;
      }
      if (t.getAttribute("href") === "#" && t.classList.contains("cp-sv-panel-trigger")) {
        e.preventDefault();
      }
      const willPanel = t.classList.contains("cp-sv-panel-trigger") || t.classList.contains("cp-sv-quick-payment");
      const willWf = t.hasAttribute("data-cp-wf-trigger");
      if (willPanel || willWf) {
        closeSheet({ restoreFocus: false });
      } else {
        closeSheet();
      }
    });
  }
})();
