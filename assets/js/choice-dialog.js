(function() {
  if (window.mankaiChoiceDialogReady) {
    return;
  }
  window.mankaiChoiceDialogReady = true;
  const FOCUSABLE = 'input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled]), button:not([disabled]), a[href]';
  let opener = null;
  const panes = (dialog) => Array.prototype.slice.call(
    dialog.querySelectorAll("[data-cp-choice-dialog-pane]")
  );
  const focusables = (root) => Array.prototype.filter.call(
    root.querySelectorAll(FOCUSABLE),
    (el) => el.getClientRects().length > 0
  );
  const showPane = (dialog, name) => {
    let shown = null;
    panes(dialog).forEach((pane) => {
      const on = pane.getAttribute("data-cp-choice-dialog-pane") === name;
      pane.hidden = !on;
      if (on) {
        shown = pane;
      }
    });
    const first = shown ? focusables(shown)[0] : null;
    if (first) {
      first.focus();
    }
  };
  const open = (dialog, from) => {
    opener = from;
    if (dialog.parentElement !== document.body) {
      document.querySelectorAll("body > .cp-choice-dialog").forEach((old) => {
        if (old.id === dialog.id) {
          old.remove();
        }
      });
      document.body.appendChild(dialog);
    }
    const all = panes(dialog);
    dialog.hidden = false;
    dialog.classList.add("is-open");
    document.documentElement.classList.add("cp-choice-dialog-open");
    if (all.length) {
      showPane(
        dialog,
        all[0].getAttribute("data-cp-choice-dialog-pane")
      );
    }
  };
  const close = (dialog) => {
    dialog.classList.remove("is-open");
    dialog.hidden = true;
    document.documentElement.classList.remove("cp-choice-dialog-open");
    if (opener && document.contains(opener)) {
      opener.focus();
    }
    opener = null;
  };
  const keepTabInside = (event, dialog) => {
    const box = dialog.querySelector(".cp-choice-dialog__dialog");
    const all = box ? focusables(box) : [];
    if (!all.length) {
      return;
    }
    const active = dialog.ownerDocument.activeElement;
    const inside = box.contains(active) && active !== box;
    if (event.shiftKey && (!inside || active === all[0])) {
      event.preventDefault();
      all[all.length - 1].focus();
    } else if (!event.shiftKey && (!inside || active === all[all.length - 1])) {
      event.preventDefault();
      all[0].focus();
    }
  };
  document.addEventListener("click", (event) => {
    const target = event.target instanceof Element ? event.target : null;
    if (!target) {
      return;
    }
    const trigger = target.closest("[data-cp-choice-dialog-open]");
    if (trigger) {
      if ("A" === trigger.tagName && (0 !== event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey)) {
        return;
      }
      const dialog = document.getElementById(
        trigger.getAttribute("data-cp-choice-dialog-open")
      );
      if (dialog) {
        event.preventDefault();
        open(dialog, trigger);
      }
      return;
    }
    const go = target.closest("[data-cp-choice-dialog-go]");
    if (go && !go.disabled) {
      const dialog = go.closest(".cp-choice-dialog");
      if (dialog) {
        showPane(
          dialog,
          go.getAttribute("data-cp-choice-dialog-go")
        );
      }
      return;
    }
    const closer = target.closest("[data-cp-choice-dialog-close]");
    if (closer) {
      const dialog = closer.closest(".cp-choice-dialog");
      if (dialog) {
        close(dialog);
      }
    }
  });
  document.addEventListener("keydown", (event) => {
    const dialog = document.querySelector(".cp-choice-dialog.is-open");
    if (!dialog) {
      return;
    }
    if ("Tab" === event.key) {
      keepTabInside(event, dialog);
    } else if ("Escape" === event.key) {
      event.stopPropagation();
      close(dialog);
    }
  });
  window.mankaiChoiceDialog = {
    open: (id, from) => {
      const dialog = document.getElementById(id);
      if (dialog) {
        open(dialog, from || null);
      }
    },
    close: (id) => {
      const dialog = document.getElementById(id);
      if (dialog && dialog.classList.contains("is-open")) {
        close(dialog);
      }
    }
  };
  const autoOpen = () => {
    const dialog = document.querySelector(
      ".cp-choice-dialog[data-cp-choice-dialog-autoopen]"
    );
    if (dialog && !document.querySelector(".cp-choice-dialog.is-open")) {
      dialog.removeAttribute("data-cp-choice-dialog-autoopen");
      open(dialog, null);
    }
  };
  if ("loading" === document.readyState) {
    document.addEventListener("DOMContentLoaded", autoOpen);
  } else {
    autoOpen();
  }
})();
