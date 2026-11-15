(function() {
  const BODY_OPEN = "cp-portal--pwa-sheet-open";
  const SHEET_SEL = ".cp-pwa-sheet";
  const VISIBLE = "cp-pwa-sheet--visible";
  const SCRIM_VISIBLE = "cp-pwa-scrim--visible";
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
    const sheets = document.querySelectorAll(SHEET_SEL);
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
    if (!sheet || !sheet.classList.contains("cp-pwa-sheet")) {
      return;
    }
    const open = document.querySelectorAll(".cp-pwa-sheet:not([hidden])");
    for (let k = 0; k < open.length; k++) {
      if (open[k].id && open[k].id !== id) {
        closeSheet(open[k].id);
      }
    }
    const scrim = getScrim(id);
    sheet.hidden = false;
    sheet.offsetHeight;
    sheet.classList.add(VISIBLE);
    if (scrim) {
      scrim.hidden = false;
      scrim.offsetHeight;
      scrim.classList.add(SCRIM_VISIBLE);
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
    sheet.classList.remove(VISIBLE);
    sheet.hidden = true;
    if (scrim) {
      scrim.hidden = true;
      scrim.classList.remove(SCRIM_VISIBLE);
    }
    setTriggersExpanded(id, false);
    updateBodyScrollLock();
  }
  function closeAllSheets() {
    const sheets = document.querySelectorAll(SHEET_SEL);
    for (let i = 0; i < sheets.length; i++) {
      if (!sheets[i].hidden && sheets[i].id) {
        closeSheet(sheets[i].id);
      }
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
          ".cp-pwa-sheet:not([hidden])"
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
  function paintOffline() {
    const root = document.querySelector(".cp-portal");
    if (!root) {
      return;
    }
    let el = document.getElementById("cp-portal-offline");
    const cfg = window.mankaiPortalIllust || {};
    if (navigator.onLine) {
      if (el) {
        el.hidden = true;
      }
      return;
    }
    if (!el) {
      el = document.createElement("div");
      el.id = "cp-portal-offline";
      el.className = "cp-portal-offline";
      el.setAttribute("role", "status");
      const img = cfg.offline ? '<img class="cp-illust cp-illust--overlay" src="' + cfg.offline + '" alt="" width="200" height="200" decoding="async" />' : "";
      el.innerHTML = img + "<p>" + (cfg.offlineCopy || "") + "</p>";
      root.appendChild(el);
    }
    el.hidden = false;
  }
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", function() {
      initSheetUi();
      paintOffline();
    });
  } else {
    initSheetUi();
    paintOffline();
  }
  window.addEventListener("online", paintOffline);
  window.addEventListener("offline", paintOffline);
  window.mankaiPortalPwaSheets = {
    open: openSheet,
    close: closeSheet,
    closeAll: closeAllSheets
  };
})();
