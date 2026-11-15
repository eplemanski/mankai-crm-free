(function() {
  "use strict";
  if (window.mankaiMobileSearchPopOut) {
    return;
  }
  window.mankaiMobileSearchPopOut = true;
  const ROOT = "[data-cpm-searchpop]";
  const CLOSE_MS = 260;
  function parts(root) {
    return {
      form: root.querySelector("form"),
      strip: root.querySelector('[role="tablist"]'),
      toggle: root.querySelector(".cpm-searchpop__toggle"),
      field: root.querySelector(".cpm-searchpop__field"),
      input: root.querySelector(".cpm-searchpop__input")
    };
  }
  function syncText(root) {
    const p = parts(root);
    if (p.field && p.input) {
      p.field.classList.toggle("has-text", "" !== p.input.value);
    }
  }
  function submit(form) {
    if (typeof form.requestSubmit === "function") {
      form.requestSubmit();
      return;
    }
    const ev = document.createEvent("Event");
    ev.initEvent("submit", true, true);
    if (form.dispatchEvent(ev)) {
      form.submit();
    }
  }
  function setOpen(root, open) {
    const p = parts(root);
    root.classList.toggle("is-search-open", open);
    if (p.toggle) {
      p.toggle.setAttribute("aria-expanded", open ? "true" : "false");
    }
    if (!p.input) {
      return;
    }
    if (open) {
      if (p.strip) {
        p.strip.scrollLeft = 0;
      }
      p.input.focus({ preventScroll: true });
      if ("" !== p.input.value) {
        p.input.select();
      }
    } else {
      p.input.blur();
    }
  }
  function cancel(root) {
    const p = parts(root);
    const applied = root.getAttribute("data-applied") || "";
    setOpen(root, false);
    if (!p.input) {
      return;
    }
    if ("" !== applied && p.form) {
      p.input.value = "";
      syncText(root);
      submit(p.form);
      return;
    }
    window.setTimeout(function() {
      if (!root.classList.contains("is-search-open")) {
        p.input.value = "";
        syncText(root);
      }
    }, CLOSE_MS);
  }
  document.addEventListener("click", function(e) {
    const t = e.target;
    if (!t || !t.closest) {
      return;
    }
    const toggle = t.closest(".cpm-searchpop__toggle");
    if (toggle) {
      const root = toggle.closest(ROOT);
      if (root) {
        e.preventDefault();
        setOpen(root, true);
      }
      return;
    }
    const cancelBtn = t.closest(".cpm-searchpop__cancel");
    if (cancelBtn) {
      const root = cancelBtn.closest(ROOT);
      if (root) {
        e.preventDefault();
        cancel(root);
      }
      return;
    }
    const clearBtn = t.closest(".cpm-searchpop__clear");
    if (clearBtn) {
      const root = clearBtn.closest(ROOT);
      const p = root ? parts(root) : null;
      if (p && p.input) {
        e.preventDefault();
        p.input.value = "";
        syncText(root);
        p.input.focus({ preventScroll: true });
      }
      return;
    }
    const field = t.closest(".cpm-searchpop__field");
    if (field) {
      const root = field.closest(ROOT);
      const p = root ? parts(root) : null;
      if (p && p.input && t !== p.input) {
        p.input.focus({ preventScroll: true });
      }
    }
  });
  document.addEventListener("input", function(e) {
    const root = e.target && e.target.closest ? e.target.closest(ROOT) : null;
    if (root && e.target.classList.contains("cpm-searchpop__input")) {
      syncText(root);
    }
  });
  document.addEventListener("keydown", function(e) {
    if ("Escape" !== e.key) {
      return;
    }
    const root = document.querySelector(ROOT + ".is-search-open");
    if (root) {
      e.preventDefault();
      cancel(root);
    }
  });
  document.addEventListener("submit", function(e) {
    const root = e.target && e.target.closest ? e.target.closest(ROOT) : null;
    const p = root ? parts(root) : null;
    if (p && p.input) {
      p.input.blur();
    }
  });
})();
