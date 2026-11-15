(function() {
  "use strict";
  const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';
  const stack = [];
  function focusables(overlay) {
    const nodes = overlay.querySelectorAll(FOCUSABLE);
    const out = [];
    for (let i = 0; i < nodes.length; i++) {
      const el = nodes[i];
      if (el.offsetParent !== null || el === document.activeElement || el.getClientRects().length) {
        out.push(el);
      }
    }
    return out;
  }
  function setBackgroundInert(overlay, on) {
    const inerted = [];
    const kids = document.body.children;
    for (let i = 0; i < kids.length; i++) {
      const el = kids[i];
      if (el === overlay || el.contains(overlay) || el.id === "cp-portal-dialog-host" || el.tagName === "SCRIPT" || el.tagName === "STYLE" || el.tagName === "LINK") {
        continue;
      }
      if (on) {
        if (!el.inert) {
          el.inert = true;
          inerted.push(el);
        }
      }
    }
    return inerted;
  }
  function activate(overlay, opts) {
    if (!overlay) {
      return;
    }
    opts = opts || {};
    for (let i = 0; i < stack.length; i++) {
      if (stack[i].overlay === overlay) {
        return;
      }
    }
    const entry = {
      overlay,
      opener: opts.opener || (document.activeElement instanceof Element ? document.activeElement : null),
      inerted: setBackgroundInert(overlay, true),
      keydown(e) {
        if (e.key === "Escape" && typeof opts.onEscape === "function") {
          e.preventDefault();
          e.stopPropagation();
          opts.onEscape();
          return;
        }
        if (e.key !== "Tab") {
          return;
        }
        const items = focusables(overlay);
        if (!items.length) {
          e.preventDefault();
          return;
        }
        const first = items[0];
        const last = items[items.length - 1];
        var active = document.activeElement;
        if (e.shiftKey && (active === first || !overlay.contains(active))) {
          e.preventDefault();
          last.focus();
        } else if (!e.shiftKey && (active === last || !overlay.contains(active))) {
          e.preventDefault();
          first.focus();
        }
      }
    };
    stack.push(entry);
    document.addEventListener("keydown", entry.keydown, true);
    const target = overlay.querySelector("[data-a11y-autofocus], [autofocus]") || focusables(overlay)[0] || overlay;
    if (target && typeof target.focus === "function") {
      if (target === overlay && !overlay.hasAttribute("tabindex")) {
        overlay.setAttribute("tabindex", "-1");
      }
      window.requestAnimationFrame(function() {
        target.focus();
      });
    }
  }
  function deactivate(overlay) {
    for (let i = stack.length - 1; i >= 0; i--) {
      if (stack[i].overlay !== overlay) {
        continue;
      }
      const entry = stack.splice(i, 1)[0];
      document.removeEventListener("keydown", entry.keydown, true);
      for (let k = 0; k < entry.inerted.length; k++) {
        entry.inerted[k].inert = false;
      }
      if (entry.opener && document.contains(entry.opener) && typeof entry.opener.focus === "function") {
        entry.opener.focus();
      }
      return;
    }
  }
  document.addEventListener("keydown", function(e) {
    const handle = e.target instanceof Element ? e.target.closest("[data-cp-reorder-handle]") : null;
    if (!handle) {
      return;
    }
    let dir = 0;
    if (e.key === "ArrowUp" || e.key === "ArrowLeft") {
      dir = -1;
    }
    if (e.key === "ArrowDown" || e.key === "ArrowRight") {
      dir = 1;
    }
    if (!dir) {
      return;
    }
    const item = handle.closest("[data-cp-reorder-item]");
    if (!item || !item.parentElement) {
      return;
    }
    e.preventDefault();
    const sibling = dir < 0 ? item.previousElementSibling : item.nextElementSibling;
    if (!sibling || !sibling.hasAttribute("data-cp-reorder-item")) {
      return;
    }
    if (dir < 0) {
      item.parentElement.insertBefore(item, sibling);
    } else {
      item.parentElement.insertBefore(sibling, item);
    }
    handle.focus();
    item.dispatchEvent(
      new CustomEvent("cp:reorder", {
        bubbles: true,
        detail: { direction: dir }
      })
    );
  });
  window.mankaiShellA11y = { activate, deactivate };
})();
