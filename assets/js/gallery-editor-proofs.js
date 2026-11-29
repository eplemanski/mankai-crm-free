(function() {
  const HANDLE = "mankai-gallery-editor-proofs";
  const parts = window.MankaiGalleryEditorParts = window.MankaiGalleryEditorParts || {};
  if (parts[HANDLE]) {
    return;
  }
  let running = false;
  let generation = 0;
  const STOPPED = new Error("stopped");
  let cfg = {};
  let T = {};
  const offs = [];
  const timers = /* @__PURE__ */ new Set();
  const listen = (target, type, handler, options) => {
    target.addEventListener(type, handler, options);
    offs.push(() => target.removeEventListener(type, handler, options));
  };
  const TOAST_KEY = "cpGalleryProofsToast";
  const ASK_DIALOG = "cp-g-ask-dialog";
  let proofs = /* @__PURE__ */ new Set();
  let tags = false;
  let busy = false;
  let abandon = null;
  function live(run) {
    return running && run === generation;
  }
  function post(action, fields, run = generation) {
    if (!live(run)) {
      return Promise.reject(STOPPED);
    }
    const body = new window.FormData();
    body.append("action", action);
    body.append("nonce", cfg.nonce || "");
    body.append("gallery_id", String(cfg.galleryId || 0));
    Object.keys(fields || {}).forEach((name) => {
      const value = fields[name];
      if (Array.isArray(value)) {
        value.forEach(
          (one) => body.append(name + "[]", String(one))
        );
      } else {
        body.append(name, String(value));
      }
    });
    return window.fetch(cfg.ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      body
    }).then((response) => response.json()).then((json) => {
      if (!live(run)) {
        throw STOPPED;
      }
      if (!json || !json.success) {
        const data = json && json.data || {};
        const err = new Error(data.message || T.failed || "");
        err.said = !!data.message;
        err.code = data.code || "";
        throw err;
      }
      return json.data || {};
    });
  }
  function why(err) {
    return err && err.said ? err.message : T.failed || "";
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
      return dialog.alert({ message, okLabel: T.ok });
    }
    toast("error", message);
    return Promise.resolve();
  }
  function remember(message) {
    try {
      window.sessionStorage.setItem(TOAST_KEY, message);
    } catch {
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
  function keyOf(tile) {
    const blob = parseInt(tile.getAttribute("data-blob-id") || "0", 10);
    if (blob > 0) {
      return "b" + blob;
    }
    const att = parseInt(tile.getAttribute("data-att-id") || "0", 10);
    return att > 0 ? "a" + att : "";
  }
  function tagTiles() {
    document.querySelectorAll("#cp-g-image-grid .cp-g-thumb").forEach((tile) => {
      let tag = tile.querySelector(".cp-g-thumb__tag");
      if (!tags) {
        if (tag) {
          tag.remove();
        }
        return;
      }
      const isProof = proofs.has(keyOf(tile));
      if (!tag) {
        tag = document.createElement("span");
        tile.appendChild(tag);
      }
      tag.className = "cp-g-thumb__tag cp-g-thumb__tag--" + (isProof ? "proof" : "new");
      tag.textContent = (isProof ? T.proof : T.added) || "";
    });
  }
  function applyState(state) {
    if (!state) {
      return;
    }
    proofs = new Set(state.proofs || []);
    tags = !!state.tags;
    ["bar", "held"].forEach((name) => {
      const slot = document.querySelector(
        '[data-cp-g-proofs-slot="' + name + '"]'
      );
      if (!slot) {
        return;
      }
      const list = slot.querySelector("details");
      const wasOpen = !!(list && list.open);
      slot.innerHTML = state[name] || "";
      const now = slot.querySelector("details");
      if (now && wasOpen) {
        now.open = true;
      }
    });
    tagTiles();
  }
  function refresh() {
    return post("mankai_gallery_proofs_state").then((data) => applyState(data.state)).catch(() => {
    });
  }
  function askInDialog(html) {
    const holder = document.createElement("div");
    holder.innerHTML = html || "";
    const dialog = holder.firstElementChild;
    if (!dialog || ASK_DIALOG !== dialog.id || !window.mankaiChoiceDialog) {
      return null;
    }
    const old = document.getElementById(ASK_DIALOG);
    if (old) {
      old.remove();
    }
    const from = holder.ownerDocument.activeElement;
    document.body.appendChild(dialog);
    return new Promise((resolve) => {
      let answer = false;
      const onKey = (event) => {
        if ("Escape" === event.key) {
          event.stopImmediatePropagation();
          event.preventDefault();
          window.mankaiChoiceDialog.close(ASK_DIALOG);
        }
      };
      const closed = new window.MutationObserver(() => {
        if (!dialog.classList.contains("is-open")) {
          closed.disconnect();
          window.removeEventListener("keydown", onKey, true);
          dialog.remove();
          abandon = null;
          resolve(answer);
        }
      });
      abandon = () => {
        closed.disconnect();
        window.removeEventListener("keydown", onKey, true);
        window.mankaiChoiceDialog.close(ASK_DIALOG);
        dialog.remove();
        abandon = null;
        resolve(false);
      };
      window.addEventListener("keydown", onKey, true);
      dialog.addEventListener("click", (event) => {
        const go = event.target instanceof Element && event.target.closest("[data-cp-g-ask-go]");
        if (go) {
          answer = true;
          window.mankaiChoiceDialog.close(ASK_DIALOG);
        }
      });
      window.mankaiChoiceDialog.open(ASK_DIALOG, from);
      closed.observe(dialog, {
        attributes: true,
        attributeFilter: ["class"]
      });
    });
  }
  function ask(what, fields, run) {
    return post(
      "mankai_gallery_ask",
      Object.assign({ what }, fields),
      run
    ).then((words) => {
      if (words.skip) {
        return true;
      }
      if (words.gone) {
        return tell(words.message).then(() => {
          refresh();
          return false;
        });
      }
      const asked = askInDialog(words.dialog);
      if (asked) {
        return asked;
      }
      const dialog = window.mankaiPortalDialog;
      if (!dialog || !dialog.confirm) {
        return window.confirm(words.title + " " + words.message);
      }
      return dialog.confirm({
        title: words.title,
        message: words.message,
        confirmLabel: words.confirm,
        cancelLabel: T.cancel,
        danger: !!words.danger
      });
    });
  }
  function clearCover() {
    ["cp-gs-cover-id", "cp-gs-cover-blob-id"].forEach((id) => {
      const input = document.getElementById(id);
      if (input) {
        input.value = "0";
      }
    });
    const preview = document.getElementById("cp-gs-cover-preview");
    if (!preview) {
      return;
    }
    const hint = document.createElement("p");
    hint.className = "cp-g-featured__empty";
    hint.textContent = T.featureHint || "";
    preview.classList.remove("has-image");
    preview.textContent = "";
    preview.appendChild(hint);
  }
  function removeImage(galleryId, attId, btn, blobId) {
    const tile = btn && btn.closest ? btn.closest(".cp-g-thumb") : null;
    const fields = {
      attachment_id: parseInt(
        tile ? tile.getAttribute("data-att-id") : attId,
        10
      ) || 0,
      blob_id: parseInt(
        tile ? tile.getAttribute("data-blob-id") : blobId,
        10
      ) || 0
    };
    if (busy || !fields.attachment_id && !fields.blob_id) {
      return;
    }
    const run = generation;
    ask("remove", fields, run).then((ok) => {
      if (!ok) {
        return null;
      }
      if (tile) {
        tile.classList.add("is-removing");
      }
      return post(
        "mankai_portal_gallery_remove_image",
        fields,
        run
      );
    }).then((data) => {
      if (!data) {
        return;
      }
      if (tile) {
        if (tile.classList.contains("is-cover")) {
          clearCover();
        }
        tile.remove();
      }
      if (window.mankaiGalleryUploadRecount) {
        window.mankaiGalleryUploadRecount();
      }
      applyState(data.state);
      toast("success", data.message);
    }).catch((err) => {
      if (STOPPED === err) {
        return;
      }
      if (tile) {
        tile.classList.remove("is-removing");
      }
      toast("error", why(err));
    });
  }
  function onRemoveTile(event) {
    const btn = event.target instanceof Element ? event.target.closest("[data-cp-g-remove-tile]") : null;
    const tile = btn ? btn.closest(".cp-g-thumb") : null;
    if (!tile) {
      return;
    }
    event.preventDefault();
    removeImage(
      tile.getAttribute("data-gallery-id"),
      0,
      btn,
      tile.getAttribute("data-blob-id")
    );
  }
  function proofsAction(button) {
    const what = button.getAttribute("data-cp-g-proofs") || "";
    const key = button.getAttribute("data-key") || "";
    const fields = key ? { keys: [key] } : {};
    if (busy) {
      return;
    }
    const run = generation;
    ask(what, fields, run).then((ok) => {
      if (!ok) {
        return null;
      }
      busy = true;
      button.disabled = true;
      return post(
        "mankai_gallery_proofs_do",
        Object.assign({ what }, fields),
        run
      );
    }).then((data) => {
      if (!data) {
        return;
      }
      if ("delete_held" === what) {
        busy = false;
        applyState(data.state);
        toast("success", data.message);
        return;
      }
      remember(data.message || "");
      window.location.reload();
    }).catch((err) => {
      if (STOPPED === err) {
        return;
      }
      busy = false;
      button.disabled = false;
      toast("error", why(err));
      refresh();
    });
  }
  function openDeliver(from) {
    if (busy) {
      return;
    }
    busy = true;
    post("mankai_gallery_deliver_dialog").then((data) => {
      busy = false;
      if (data.blocked) {
        tell(data.blocked);
        return;
      }
      const old = document.getElementById("cp-g-deliver-dialog");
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
      if (STOPPED === err) {
        return;
      }
      busy = false;
      toast("error", why(err));
    });
  }
  function deliverNow(button) {
    if (busy) {
      return;
    }
    const label = button.querySelector("span");
    const was = label ? label.textContent : "";
    busy = true;
    button.disabled = true;
    if (label) {
      label.textContent = button.getAttribute("data-busy") || was;
    }
    const pane = button.closest(".cp-choice-dialog__pane");
    const note = pane ? pane.querySelector("[data-cp-g-send-note]") : null;
    post("mankai_gallery_deliver_now", {
      proofs: button.getAttribute("data-cp-g-deliver") || "",
      note: note ? note.value : ""
    }).then((data) => {
      remember(data.message || "");
      window.location.assign(data.redirect);
    }).catch((err) => {
      if (STOPPED === err) {
        return;
      }
      busy = false;
      button.disabled = false;
      if (label) {
        label.textContent = was;
      }
      if (window.mankaiChoiceDialog) {
        window.mankaiChoiceDialog.close("cp-g-deliver-dialog");
      }
      if ("proofs_question" === err.code) {
        openDeliver(
          document.getElementById("cp-gs-deliver-btn")
        );
        return;
      }
      tell(why(err));
    });
  }
  function deleteGallery(link) {
    if (busy) {
      return;
    }
    const run = generation;
    ask("delete", {}, run).then((ok) => {
      if (ok && live(run)) {
        busy = true;
        window.location.href = link.href;
      }
    }).catch(
      (err) => STOPPED !== err && toast("error", why(err))
    );
  }
  function onClick(event) {
    const target = event.target instanceof Element ? event.target : null;
    if (!target) {
      return;
    }
    const proofsButton = target.closest("[data-cp-g-proofs]");
    const deliverButton = target.closest("#cp-gs-deliver-btn");
    const deliverGo = target.closest("[data-cp-g-deliver]");
    const deleteLink = target.closest("#cp-gs-delete-gallery");
    if (!proofsButton && !deliverButton && !deliverGo && !deleteLink) {
      return;
    }
    event.preventDefault();
    if (proofsButton) {
      proofsAction(proofsButton);
    } else if (deliverButton) {
      openDeliver(deliverButton);
    } else if (deliverGo) {
      deliverNow(deliverGo);
    } else {
      deleteGallery(deleteLink);
    }
  }
  function onUploaded() {
    if (tags) {
      const id = window.setTimeout(() => {
        timers.delete(id);
        tagTiles();
      }, 0);
      timers.add(id);
    }
  }
  function showFirst() {
    tagTiles();
    showRemembered();
    if ("#deliver" === window.location.hash) {
      window.history.replaceState(
        null,
        "",
        window.location.pathname + window.location.search
      );
      openDeliver(document.getElementById("cp-gs-deliver-btn"));
    }
  }
  function start() {
    if (running) {
      return;
    }
    running = true;
    generation++;
    cfg = window.mankaiGalleryEditorProofs || {};
    T = cfg.i18n || {};
    proofs = new Set(cfg.proofs || []);
    tags = !!cfg.tags;
    busy = false;
    window.mankaiGRemoveImage = removeImage;
    listen(document, "click", onClick);
    listen(document, "click", onRemoveTile);
    listen(document, "cp-gallery-uploaded", onUploaded);
    if ("loading" === document.readyState) {
      listen(document, "DOMContentLoaded", showFirst);
    } else {
      showFirst();
    }
  }
  function stop() {
    running = false;
    generation++;
    offs.splice(0).forEach((off) => off());
    timers.forEach((id) => window.clearTimeout(id));
    timers.clear();
    if (abandon) {
      abandon();
    }
    const deliver = document.getElementById("cp-g-deliver-dialog");
    if (deliver) {
      if (window.mankaiChoiceDialog) {
        window.mankaiChoiceDialog.close("cp-g-deliver-dialog");
      }
      deliver.remove();
    }
    if (window.mankaiGRemoveImage === removeImage) {
      delete window.mankaiGRemoveImage;
    }
  }
  parts[HANDLE] = { start, stop, running: () => running };
  start();
})();
