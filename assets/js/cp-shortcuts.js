(function() {
  "use strict";
  if (window.mankaiShortcutsReady) {
    return;
  }
  window.mankaiShortcutsReady = true;
  const cfg = window.mankaiShortcuts || {};
  const SAVE = 'button[type="submit"].cp-ap-context-command-bar__save-cta, #cp-doc-editor-save, #psp-save, #cp-wfb-save-btn-shell, .cp-fb-btn-save, [data-cp-save]';
  const LAYER_SAVE = "[data-cp-shortcut-save]";
  const NOT_A_LAYER = ".cp-portal-toast-host, #wpadminbar, header, nav";
  const LAYER_MIN_Z = 1e3;
  const SAVE_GAP_MS = 800;
  let lastSave = 0;
  function dialogOpen() {
    return !!document.querySelector(".cp-portal-dialog-overlay");
  }
  function showing(el) {
    return el.getClientRects().length > 0 && !el.closest('[hidden], [aria-hidden="true"]') && window.getComputedStyle(el).visibility !== "hidden";
  }
  function saveControl() {
    const found = Array.prototype.filter.call(
      document.querySelectorAll(SAVE),
      showing
    );
    return found.find(function(el) {
      return !el.disabled;
    }) || found[0] || null;
  }
  function layerAround(el) {
    while (el && el !== document.body) {
      if (window.getComputedStyle(el).position === "fixed" && (parseInt(window.getComputedStyle(el).zIndex, 10) || 0) >= LAYER_MIN_Z && !el.closest(NOT_A_LAYER)) {
        return el;
      }
      el = el.parentElement;
    }
    return null;
  }
  function currentLayer(focused) {
    const around = layerAround(focused);
    if (around) {
      return around;
    }
    const drawn = [
      [0.5, 0.5],
      [0.9, 0.5],
      [0.5, 0.85]
    ].map(function(at) {
      return layerAround(
        document.elementFromPoint(
          window.innerWidth * at[0],
          window.innerHeight * at[1]
        )
      );
    }).filter(Boolean);
    return drawn.find(function(el) {
      return !!el.querySelector(
        "button, input, select, textarea, a[href]"
      );
    }) || drawn[0] || null;
  }
  function layerControl(layer) {
    return Array.prototype.find.call(
      layer.querySelectorAll(LAYER_SAVE),
      function(el) {
        return !el.disabled && showing(el);
      }
    ) || null;
  }
  function commitField(el) {
    if (el && /^(INPUT|TEXTAREA)$/.test(el.nodeName) && el.value !== el.defaultValue) {
      el.dispatchEvent(new Event("change", { bubbles: true }));
    }
  }
  function onSave(e) {
    const layer = currentLayer(e.target);
    const control = layer ? layerControl(layer) : saveControl();
    if (!control && !layer) {
      return;
    }
    e.preventDefault();
    const now = Date.now();
    if (!control || e.repeat || control.disabled || control.closest("[inert]") || dialogOpen() || now - lastSave < SAVE_GAP_MS) {
      return;
    }
    lastSave = now;
    commitField(e.target);
    control.click();
  }
  function letterOf(e) {
    const typed = String(e.key).toLowerCase();
    const code = /^Key([A-Z])$/.exec(e.code || "");
    return /^[a-z]$/.test(typed) || !code ? typed : code[1].toLowerCase();
  }
  document.addEventListener("keydown", function(e) {
    if ((e.ctrlKey || e.metaKey) && !e.altKey && !e.shiftKey && letterOf(e) === "s") {
      onSave(e);
    }
  });
  function esc(text) {
    const span = document.createElement("span");
    span.textContent = String(text);
    return span.innerHTML.replace(/"/g, "&quot;").replace(/'/g, "&#39;");
  }
  function modKey() {
    return /Mac|iPhone|iPad/.test(window.navigator.platform || "") ? "\u2318" : cfg.ctrl || "Ctrl";
  }
  function keycaps(keys) {
    return keys.map(function(key) {
      return "<kbd>" + esc("mod" === key ? modKey() : key) + "</kbd>";
    }).join("");
  }
  function rowHtml(row) {
    let caps = keycaps(row.keys);
    if (row.chord) {
      caps = "<kbd>" + esc(row.keys[0]) + "</kbd><span>" + esc(cfg.then || "then") + "</span><kbd>" + esc(row.keys[1]) + "</kbd>";
    } else if (row.alt) {
      caps += "<span>" + esc(cfg.or || "or") + "</span>" + keycaps(row.alt);
    }
    return '<li class="cp-portal-dialog__keys-row"><span>' + esc(row.label) + '</span><span class="cp-portal-dialog__keys-keys">' + caps + "</span></li>";
  }
  window.mankaiOpenShortcutSheet = function() {
    const dialog = window.mankaiPortalDialog;
    if (!dialog || typeof dialog.alert !== "function" || document.body.getAttribute("data-cp-dialog-bound") !== "1" || dialogOpen() || !Array.isArray(cfg.rows)) {
      return;
    }
    dialog.alert({
      title: cfg.title,
      okLabel: cfg.close,
      detailHtml: '<ul class="cp-portal-dialog__keys">' + cfg.rows.map(rowHtml).join("") + "</ul>"
    });
  };
})();
