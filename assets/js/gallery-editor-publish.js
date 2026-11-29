(function() {
  const HANDLE = "mankai-gallery-editor-publish";
  const parts = window.MankaiGalleryEditorParts = window.MankaiGalleryEditorParts || {};
  if (parts[HANDLE]) {
    return;
  }
  let running = false;
  let cfg = {};
  let T = {};
  const offs = [];
  const listen = (target, type, handler, options) => {
    target.addEventListener(type, handler, options);
    offs.push(() => target.removeEventListener(type, handler, options));
  };
  const DIALOG = "cp-g-publish-dialog";
  const TOAST_KEY = "cpGalleryPublishToast";
  let busy = false;
  function post(action, fields, nonce) {
    const body = new window.FormData();
    body.append("action", action);
    body.append("nonce", nonce || cfg.nonce || "");
    body.append("gallery_id", String(cfg.galleryId || 0));
    Object.keys(fields || {}).forEach(
      (name) => body.append(name, String(fields[name]))
    );
    return window.fetch(cfg.ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      body
    }).then((response) => response.json()).then((json) => {
      const data = json && json.data || {};
      if (!json || !json.success) {
        const err = new Error(data.message || T.failed || "");
        err.data = data;
        throw err;
      }
      return data;
    });
  }
  function toast(variant, message) {
    if (message && window.mankaiPortalToast && window.mankaiPortalToast.show) {
      window.mankaiPortalToast.show({
        variant,
        title: "error" === variant ? T.error : T.done,
        message
      });
    }
  }
  function tell(message) {
    const dialog = window.mankaiPortalDialog;
    if (dialog && dialog.alert) {
      dialog.alert({ message, okLabel: T.ok });
      return;
    }
    toast("error", message);
  }
  function openDialog(what, from) {
    if (busy) {
      return;
    }
    busy = true;
    post("mankai_gallery_publish_dialog", { what }).then((data) => {
      busy = false;
      if (data.blocked) {
        tell(data.blocked);
        return;
      }
      const old = document.getElementById(DIALOG);
      if (old) {
        old.remove();
      }
      const holder = document.createElement("div");
      holder.innerHTML = data.html || "";
      const dialog = holder.firstElementChild;
      if (!dialog || !window.mankaiChoiceDialog) {
        return;
      }
      document.body.appendChild(dialog);
      window.mankaiChoiceDialog.open(dialog.id, from || null);
    }).catch((err) => {
      busy = false;
      toast("error", err.message);
    });
  }
  function noteIn(button) {
    const pane = button.closest(".cp-choice-dialog__pane");
    const field = pane ? pane.querySelector("[data-cp-g-send-note]") : null;
    return field ? field.value : "";
  }
  function working(button, on) {
    const label = button.querySelector("span");
    busy = on;
    button.disabled = on;
    if (!label) {
      return;
    }
    if (on) {
      button.setAttribute("data-was", label.textContent);
      label.textContent = button.getAttribute("data-busy") || label.textContent;
    } else {
      label.textContent = button.getAttribute("data-was") || label.textContent;
    }
  }
  function closeDialog() {
    if (window.mankaiChoiceDialog) {
      window.mankaiChoiceDialog.close(DIALOG);
    }
  }
  function showLine(data) {
    const line = "string" === typeof data.line ? data.line : data.html;
    if ("string" === typeof line) {
      document.dispatchEvent(
        new window.CustomEvent("cp-gallery-proofs-line", {
          detail: { html: line }
        })
      );
    }
  }
  function showPublished(now) {
    const toggle = document.getElementById("cp-gs-published-toggle");
    const pill = document.getElementById("cp-g-pub-pill");
    const deliver = document.getElementById("cp-gs-deliver-btn");
    const on = !!now.published;
    if (toggle) {
      toggle.checked = on;
    }
    if (pill) {
      pill.classList.toggle("is-on", on);
      pill.textContent = on ? T.published : T.unpublished;
    }
    if (deliver) {
      deliver.hidden = !now.can_deliver;
    }
  }
  function publishNow(button) {
    working(button, true);
    post("mankai_gallery_publish_now", { note: noteIn(button) }).then((data) => {
      const now = data.visibility || {};
      if ("delivered" === now.status) {
        try {
          window.sessionStorage.setItem(
            TOAST_KEY,
            data.message
          );
        } catch {
        }
        window.location.reload();
        return;
      }
      working(button, false);
      closeDialog();
      showPublished(now);
      showLine(data);
      toast("success", data.message);
    }).catch((err) => {
      working(button, false);
      closeDialog();
      tell(err.message);
    });
  }
  function resendNow(button) {
    const ready = window.mankaiGalleryProofsReady || {};
    working(button, true);
    post(
      "mankai_gallery_proofs_ready_resend",
      { note: noteIn(button) },
      ready.nonce
    ).then((data) => {
      working(button, false);
      closeDialog();
      showLine(data);
      toast("success", data.message);
    }).catch((err) => {
      working(button, false);
      closeDialog();
      showLine(err.data || {});
      tell(err.message);
    });
  }
  function fit(field) {
    const box = field.closest(".cp-g-send-note__box");
    const count = box ? box.querySelector("[data-cp-g-note-count]") : null;
    if (field.getClientRects().length) {
      field.style.height = "auto";
      field.style.height = field.scrollHeight + 2 + "px";
    }
    if (count) {
      const max = count.getAttribute("data-max") || "";
      const used = String(field.value.length);
      count.hidden = "0" === used;
      count.textContent = (used === max.replace(/\D/g, "") ? max : used) + " / " + max;
    }
  }
  function onInput(event) {
    const field = event.target;
    if (!(field instanceof Element) || !field.matches("[data-cp-g-send-note]")) {
      return;
    }
    const dialog = field.closest(".cp-choice-dialog");
    const all = dialog ? dialog.querySelectorAll("[data-cp-g-send-note]") : [];
    fit(field);
    Array.prototype.forEach.call(all, (other) => {
      if (other !== field) {
        other.value = field.value;
        fit(other);
      }
    });
  }
  function onPublishToggle(event) {
    const toggle = event.target;
    if (!toggle || "cp-gs-published-toggle" !== toggle.id || !toggle.checked) {
      return;
    }
    event.preventDefault();
    event.stopImmediatePropagation();
    openDialog("publish", toggle);
  }
  function onClick(event) {
    const target = event.target instanceof Element ? event.target : null;
    const pill = target ? target.closest("[data-cp-proofs-send]") : null;
    const go = target ? target.closest("[data-cp-g-publish-go]") : null;
    if (pill) {
      event.preventDefault();
      openDialog("resend", pill);
    } else if (go && !busy) {
      event.preventDefault();
      if ("resend" === go.getAttribute("data-cp-g-publish-go")) {
        resendNow(go);
      } else {
        publishNow(go);
      }
    }
  }
  function showRemembered() {
    let message = "";
    try {
      message = window.sessionStorage.getItem(TOAST_KEY) || "";
      window.sessionStorage.removeItem(TOAST_KEY);
    } catch {
      return;
    }
    toast("success", message);
  }
  function start() {
    if (running) {
      return;
    }
    running = true;
    cfg = window.mankaiGalleryEditorPublish || {};
    T = cfg.i18n || {};
    busy = false;
    listen(document, "click", onPublishToggle, true);
    listen(document, "click", onClick);
    listen(document, "input", onInput);
    if ("loading" === document.readyState) {
      listen(document, "DOMContentLoaded", showRemembered);
    } else {
      showRemembered();
    }
  }
  function stop() {
    running = false;
    offs.splice(0).forEach((off) => off());
    const dialog = document.getElementById(DIALOG);
    if (dialog) {
      closeDialog();
      dialog.remove();
    }
  }
  parts[HANDLE] = { start, stop, running: () => running };
  start();
})();
