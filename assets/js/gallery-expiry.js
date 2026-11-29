(function() {
  const HANDLE = "mankai-gallery-expiry";
  const parts = window.MankaiGalleryEditorParts = window.MankaiGalleryEditorParts || {};
  if (parts[HANDLE]) {
    return;
  }
  let running = false;
  let cfg = {};
  let i18n = {};
  const offs = [];
  const on = (target, type, handler) => {
    target.addEventListener(type, handler);
    offs.push(() => target.removeEventListener(type, handler));
  };
  function post(data) {
    const body = new FormData();
    Object.keys(data).forEach(
      (key) => body.append(key, data[key])
    );
    body.append("nonce", cfg.nonce || "");
    return fetch(cfg.ajaxUrl, {
      method: "POST",
      body,
      credentials: "same-origin"
    }).then((response) => response.json());
  }
  function toast(variant, title, message) {
    if (window.mankaiPortalToast && window.mankaiPortalToast.show) {
      window.mankaiPortalToast.show({ variant, title, message });
    }
  }
  function failure(resp) {
    return resp && resp.data && resp.data.message || i18n.failed || "";
  }
  function applyState(box, data) {
    const input = box.querySelector('input[name="expiry_date"]');
    const status = box.querySelector("[data-cp-gexp-status]");
    const warn = box.querySelector("[data-cp-gexp-warn]");
    if (input) {
      input.value = data.expiry || "";
    }
    if (status) {
      status.textContent = data.status || "";
    }
    if (warn) {
      warn.textContent = data.warn || "";
      warn.hidden = !data.warn;
    }
    document.querySelectorAll("[data-cp-gexp-summary]").forEach((line) => {
      line.textContent = data.summary || "";
    });
  }
  function clearNote(note) {
    if (note) {
      note.value = "";
      note.dispatchEvent(
        new window.Event("input", { bubbles: true })
      );
    }
  }
  function setExpiry(pill) {
    const box = pill.closest("[data-cp-gexp]");
    if (!box || box.classList.contains("is-saving")) {
      return;
    }
    const notify = box.querySelector("[data-cp-gexp-notify]");
    const note = box.querySelector("[data-cp-gexp-note] textarea");
    const emails = !!(notify && notify.checked);
    box.classList.add("is-saving");
    post({
      action: "mankai_gallery_set_expiry",
      gallery_id: box.getAttribute("data-gallery") || "0",
      op: pill.getAttribute("data-cp-gexp-op") || "",
      days: pill.getAttribute("data-cp-gexp-days") || "0",
      notify: emails ? "1" : "0",
      note: emails && note ? note.value : ""
    }).then((resp) => {
      if (resp && resp.success && resp.data) {
        applyState(box, resp.data);
        if (resp.data.emailed) {
          clearNote(note);
        }
        toast("success", i18n.saved, resp.data.message);
        return;
      }
      toast("error", i18n.error, failure(resp));
    }).catch(() => toast("error", i18n.error, i18n.failed)).finally(() => box.classList.remove("is-saving"));
  }
  function confirmFirst(button) {
    const message = button.getAttribute("data-cp-gexp-confirm") || "";
    if (!message) {
      return Promise.resolve(true);
    }
    if (window.mankaiPortalDialog && window.mankaiPortalDialog.confirm) {
      return window.mankaiPortalDialog.confirm({
        title: button.getAttribute("data-cp-gexp-confirm-title") || "",
        message,
        confirmLabel: button.getAttribute("data-cp-gexp-confirm-label") || "",
        cancelLabel: i18n.cancel || ""
      });
    }
    return Promise.resolve(window.confirm(message));
  }
  function backfill(button) {
    const note = document.getElementById("cps-gal-expiry-backfill-msg");
    const say = (text) => {
      if (note) {
        note.textContent = text || "";
      }
    };
    const step = () => post({ action: "mankai_gallery_expiry_backfill" }).then(
      (resp) => {
        if (!resp || !resp.success || !resp.data) {
          throw new Error(failure(resp));
        }
        say(resp.data.message);
        if (resp.data.left > 0 && resp.data.done > 0) {
          return step();
        }
        button.hidden = !resp.data.left;
        button.disabled = false;
        return null;
      }
    );
    button.disabled = true;
    say(i18n.applying);
    step().catch((error) => {
      say(error.message || i18n.failed);
      button.disabled = false;
    });
  }
  function onChange(event) {
    const notify = event.target;
    if (!(notify instanceof Element) || !notify.matches("[data-cp-gexp-notify]")) {
      return;
    }
    const box = notify.closest("[data-cp-gexp]");
    const note = box ? box.querySelector("[data-cp-gexp-note]") : null;
    if (note) {
      note.hidden = !notify.checked;
    }
  }
  function onClick(event) {
    const pill = event.target.closest("[data-cp-gexp-op]");
    if (pill) {
      event.preventDefault();
      setExpiry(pill);
      return;
    }
    const apply = event.target.closest("[data-cp-gexp-backfill]");
    if (apply && !apply.disabled) {
      event.preventDefault();
      confirmFirst(apply).then((ok) => {
        if (ok) {
          backfill(apply);
        }
      });
    }
  }
  function start() {
    if (running) {
      return;
    }
    running = true;
    cfg = window.mankaiGalleryExpiry || {};
    i18n = cfg.i18n || {};
    on(document, "change", onChange);
    on(document, "click", onClick);
  }
  function stop() {
    running = false;
    offs.splice(0).forEach((off) => off());
  }
  parts[HANDLE] = { start, stop, running: () => running };
  start();
})();
