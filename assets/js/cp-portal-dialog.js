(function() {
  "use strict";
  const Z_FALLBACK = 100200;
  function t(key, fallback) {
    const L = window.mankaiPortalDialogLabels || window.cpPortalDialogLabels || {};
    return L[key] || fallback;
  }
  function getDialogZ() {
    const raw = window.getComputedStyle(document.documentElement).getPropertyValue("--ds-popup-z-dialog").trim();
    const n = parseInt(raw, 10);
    return isNaN(n) ? Z_FALLBACK : n;
  }
  let overlayEl = null;
  let lastFocus = null;
  let keyTrapHandler = null;
  let escapeHandler = null;
  function getToast() {
    return window.mankaiPortalToast && typeof window.mankaiPortalToast.show === "function" ? window.mankaiPortalToast : null;
  }
  function showToastFallback(opts) {
    var t2 = getToast();
    if (t2) {
      t2.show(opts);
    }
  }
  function ensureHost() {
    let h = document.getElementById("cp-portal-dialog-host");
    if (!h) {
      h = document.createElement("div");
      h.id = "cp-portal-dialog-host";
      h.className = "cp-portal-dialog-host";
      document.body.appendChild(h);
    }
    return h;
  }
  function getFocusable(root) {
    if (!root) {
      return [];
    }
    const sel = 'a[href],button:not([disabled]),textarea,input,select,[tabindex]:not([tabindex="-1"])';
    return Array.prototype.slice.call(root.querySelectorAll(sel)).filter(function(el) {
      return el.offsetParent !== null || el === document.activeElement;
    });
  }
  function teardownOverlay() {
    if (overlayEl && overlayEl.parentNode) {
      overlayEl.parentNode.removeChild(overlayEl);
    }
    overlayEl = null;
    if (keyTrapHandler) {
      document.removeEventListener("keydown", keyTrapHandler, true);
      keyTrapHandler = null;
    }
    if (escapeHandler) {
      window.removeEventListener("keydown", escapeHandler, true);
      escapeHandler = null;
    }
    if (lastFocus && typeof lastFocus.focus === "function") {
      try {
        lastFocus.focus();
      } catch (e) {
      }
    }
    lastFocus = null;
  }
  function mountOverlay(panel, options) {
    options = options || {};
    teardownOverlay();
    lastFocus = document.activeElement;
    const host = ensureHost();
    const ov = document.createElement("div");
    ov.className = "cp-portal-dialog-overlay";
    ov.setAttribute("role", "presentation");
    ov.style.zIndex = String(getDialogZ());
    keyTrapHandler = function(e) {
      if (e.key !== "Tab") {
        return;
      }
      const list = getFocusable(panel);
      if (list.length < 1) {
        return;
      }
      const first = list[0];
      const last = list[list.length - 1];
      if (e.shiftKey) {
        if (document.activeElement === first) {
          e.preventDefault();
          last.focus();
        }
      } else {
        if (document.activeElement === last) {
          e.preventDefault();
          first.focus();
        }
      }
    };
    document.addEventListener("keydown", keyTrapHandler, true);
    const closeOnBackdrop = options.closeOnBackdrop !== false;
    ov.addEventListener("click", function(ev) {
      if (ev.target === ov && closeOnBackdrop && typeof options.onBackdrop === "function") {
        options.onBackdrop();
      }
    });
    escapeHandler = function(e) {
      if (e.key === "Escape" && typeof options.onEscape === "function") {
        e.preventDefault();
        e.stopImmediatePropagation();
        options.onEscape();
      }
    };
    window.addEventListener("keydown", escapeHandler, true);
    ov.appendChild(panel);
    host.appendChild(ov);
    overlayEl = ov;
  }
  function confirm(opts) {
    opts = opts || {};
    return new Promise(function(resolve) {
      const title = opts.title || "";
      const message = opts.message || "";
      const detailHtml = opts.detailHtml || "";
      const danger = !!opts.danger;
      const confirmLabel = opts.confirmLabel && String(opts.confirmLabel).trim() ? String(opts.confirmLabel).trim() : danger ? t("delete", "Delete") : t("confirm", "Confirm");
      const cancelLabel = opts.cancelLabel || t("cancel", "Cancel");
      const closeOnBackdrop = opts.closeOnBackdrop !== false;
      function finish(result) {
        teardownOverlay();
        resolve(result);
      }
      const panel = document.createElement("div");
      panel.className = "cp-portal-dialog-panel" + (danger ? " cp-portal-dialog-panel--danger" : "");
      panel.setAttribute("role", "dialog");
      panel.setAttribute("aria-modal", "true");
      if (title) {
        const h = document.createElement("h2");
        h.className = "cp-portal-dialog__title";
        h.textContent = title;
        panel.appendChild(h);
      }
      if (message) {
        const p = document.createElement("p");
        p.className = "cp-portal-dialog__message";
        p.textContent = message;
        panel.appendChild(p);
      }
      if (detailHtml) {
        const d = document.createElement("div");
        d.className = "cp-portal-dialog__detail";
        d.innerHTML = detailHtml;
        panel.appendChild(d);
      }
      let noteInp = null;
      if (opts.notePlaceholder != null && opts.notePlaceholder !== false) {
        noteInp = document.createElement("input");
        noteInp.type = "text";
        noteInp.className = "cp-portal-dialog__input";
        noteInp.placeholder = String(opts.notePlaceholder);
        const noteMax = parseInt(opts.noteMaxlength, 10);
        if (noteMax > 0) {
          noteInp.maxLength = noteMax;
        }
        panel.appendChild(noteInp);
      }
      const actions = document.createElement("div");
      actions.className = "cp-portal-dialog__actions";
      const cancelBtn = document.createElement("button");
      cancelBtn.type = "button";
      cancelBtn.className = "crm-btn crm-btn--secondary";
      cancelBtn.textContent = cancelLabel;
      cancelBtn.addEventListener("click", function() {
        finish(false);
      });
      const okBtn = document.createElement("button");
      okBtn.type = "button";
      okBtn.className = "crm-btn" + (danger ? " crm-btn--danger" : " crm-btn--primary");
      okBtn.textContent = confirmLabel;
      function accept() {
        if (noteInp && typeof opts.onNote === "function") {
          opts.onNote(String(noteInp.value || ""));
        }
        finish(true);
      }
      okBtn.addEventListener("click", accept);
      if (noteInp) {
        noteInp.addEventListener("keydown", function(e) {
          if (e.key === "Enter") {
            e.preventDefault();
            accept();
          }
        });
      }
      actions.appendChild(cancelBtn);
      actions.appendChild(okBtn);
      panel.appendChild(actions);
      mountOverlay(panel, {
        closeOnBackdrop,
        onBackdrop() {
          finish(false);
        },
        onEscape() {
          finish(false);
        }
      });
      if (noteInp) {
        noteInp.focus();
      } else {
        cancelBtn.focus();
      }
    });
  }
  function alertModal(opts) {
    opts = opts || {};
    return new Promise(function(resolve) {
      const title = opts.title || "";
      const message = opts.message || "";
      const detailHtml = opts.detailHtml || "";
      const okLabel = opts.okLabel || t("ok", "OK");
      const variant = opts.variant || "info";
      function finish() {
        teardownOverlay();
        resolve();
      }
      const panel = document.createElement("div");
      panel.className = "cp-portal-dialog-panel cp-portal-dialog-panel--alert cp-portal-dialog-panel--" + variant;
      panel.setAttribute("role", "alertdialog");
      panel.setAttribute("aria-modal", "true");
      if (title) {
        const h = document.createElement("h2");
        h.className = "cp-portal-dialog__title";
        h.textContent = title;
        panel.appendChild(h);
      }
      if (message) {
        const p = document.createElement("p");
        p.className = "cp-portal-dialog__message";
        p.textContent = message;
        panel.appendChild(p);
      }
      if (detailHtml) {
        const d = document.createElement("div");
        d.className = "cp-portal-dialog__detail";
        d.innerHTML = detailHtml;
        panel.appendChild(d);
      }
      const actions = document.createElement("div");
      actions.className = "cp-portal-dialog__actions cp-portal-dialog__actions--single";
      const okBtn = document.createElement("button");
      okBtn.type = "button";
      okBtn.className = "crm-btn crm-btn--primary";
      okBtn.textContent = okLabel;
      okBtn.addEventListener("click", finish);
      actions.appendChild(okBtn);
      panel.appendChild(actions);
      mountOverlay(panel, {
        closeOnBackdrop: true,
        onBackdrop: finish,
        onEscape: finish
      });
      okBtn.focus();
    });
  }
  function showCopyLinkModal(url, opts) {
    opts = opts || {};
    return new Promise(function(resolve) {
      const title = opts.title || t("copyLink", "Copy link");
      const hint = opts.hint || t("copyHint", "Select the text below or use Copy.");
      function finish() {
        teardownOverlay();
        resolve();
      }
      const panel = document.createElement("div");
      panel.className = "cp-portal-dialog-panel";
      panel.setAttribute("role", "dialog");
      panel.setAttribute("aria-modal", "true");
      const h = document.createElement("h2");
      h.className = "cp-portal-dialog__title";
      h.textContent = title;
      panel.appendChild(h);
      const p = document.createElement("p");
      p.className = "cp-portal-dialog__message";
      p.textContent = hint;
      panel.appendChild(p);
      const row = document.createElement("div");
      row.className = "cp-portal-dialog__copy-row";
      const inp = document.createElement("input");
      inp.type = "text";
      inp.className = "cp-portal-dialog__copy-input";
      inp.readOnly = true;
      inp.value = url || "";
      row.appendChild(inp);
      const copyBtn = document.createElement("button");
      copyBtn.type = "button";
      copyBtn.className = "crm-btn crm-btn--secondary";
      copyBtn.textContent = t("copy", "Copy");
      copyBtn.addEventListener("click", function() {
        inp.select();
        inp.setSelectionRange(0, 99999);
        const doneToast = function() {
          showToastFallback({
            variant: "success",
            title: t("copied", "Copied"),
            message: t("copiedMsg", "Link copied to clipboard.")
          });
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(url).then(doneToast).catch(function() {
            showToastFallback({
              variant: "error",
              title: t("copyManually", "Copy manually"),
              message: t(
                "copyManuallyMsg",
                "Select the link and copy with Ctrl+C / \u2318C."
              )
            });
          });
        } else {
          try {
            if (document.execCommand("copy")) {
              doneToast();
            } else {
              showToastFallback({
                variant: "error",
                title: t("copyManually", "Copy manually"),
                message: t(
                  "copyManuallyMsg",
                  "Select the link and copy with Ctrl+C / \u2318C."
                )
              });
            }
          } catch (e) {
            showToastFallback({
              variant: "error",
              title: t("copyManually", "Copy manually"),
              message: t(
                "copyManuallyMsg",
                "Select the link and copy with Ctrl+C / \u2318C."
              )
            });
          }
        }
      });
      row.appendChild(copyBtn);
      panel.appendChild(row);
      const actions = document.createElement("div");
      actions.className = "cp-portal-dialog__actions cp-portal-dialog__actions--single";
      const closeBtn = document.createElement("button");
      closeBtn.type = "button";
      closeBtn.className = "crm-btn crm-btn--primary";
      closeBtn.textContent = t("close", "Close");
      closeBtn.addEventListener("click", finish);
      actions.appendChild(closeBtn);
      panel.appendChild(actions);
      mountOverlay(panel, {
        closeOnBackdrop: true,
        onBackdrop: finish,
        onEscape: finish
      });
      inp.focus();
      inp.select();
    });
  }
  function promptModal(opts) {
    opts = opts || {};
    return new Promise(function(resolve) {
      const title = opts.title || "";
      const message = opts.message || "";
      const placeholder = opts.placeholder || "";
      const initial = opts.value || "";
      const confirmLabel = opts.confirmLabel && String(opts.confirmLabel).trim() ? String(opts.confirmLabel).trim() : t("save", "Save");
      const cancelLabel = opts.cancelLabel || t("cancel", "Cancel");
      function finish(result) {
        teardownOverlay();
        resolve(result);
      }
      const panel = document.createElement("div");
      panel.className = "cp-portal-dialog-panel";
      panel.setAttribute("role", "dialog");
      panel.setAttribute("aria-modal", "true");
      if (title) {
        const h = document.createElement("h2");
        h.className = "cp-portal-dialog__title";
        h.textContent = title;
        panel.appendChild(h);
      }
      if (message) {
        const p = document.createElement("p");
        p.className = "cp-portal-dialog__message";
        p.textContent = message;
        panel.appendChild(p);
      }
      const inp = document.createElement("input");
      inp.type = "text";
      inp.className = "cp-portal-dialog__input";
      inp.value = initial;
      inp.placeholder = placeholder;
      panel.appendChild(inp);
      const actions = document.createElement("div");
      actions.className = "cp-portal-dialog__actions";
      const cancelBtn = document.createElement("button");
      cancelBtn.type = "button";
      cancelBtn.className = "crm-btn crm-btn--secondary";
      cancelBtn.textContent = cancelLabel;
      cancelBtn.addEventListener("click", function() {
        finish(null);
      });
      const okBtn = document.createElement("button");
      okBtn.type = "button";
      okBtn.className = "crm-btn crm-btn--primary";
      okBtn.textContent = confirmLabel;
      function submit() {
        const v = String(inp.value || "").trim();
        if (!v) {
          inp.focus();
          return;
        }
        finish(v);
      }
      okBtn.addEventListener("click", submit);
      inp.addEventListener("keydown", function(e) {
        if (e.key === "Enter") {
          e.preventDefault();
          submit();
        }
      });
      actions.appendChild(cancelBtn);
      actions.appendChild(okBtn);
      panel.appendChild(actions);
      mountOverlay(panel, {
        closeOnBackdrop: true,
        onBackdrop() {
          finish(null);
        },
        onEscape() {
          finish(null);
        }
      });
      inp.focus();
      inp.select();
    });
  }
  const DETAIL_TAGS = {
    OL: true,
    UL: true,
    LI: true,
    P: true,
    STRONG: true,
    EM: true,
    B: true,
    I: true,
    BR: true,
    SPAN: true
  };
  function attributeDetailHtml(html) {
    const tpl = document.createElement("template");
    tpl.innerHTML = String(html || "");
    function keep(parent) {
      Array.prototype.slice.call(parent.childNodes).forEach(function(node) {
        if (node.nodeType === 3) {
          return;
        }
        if (node.nodeType !== 1 || !DETAIL_TAGS[node.nodeName]) {
          parent.removeChild(node);
          return;
        }
        Array.prototype.slice.call(node.attributes).forEach(function(attr) {
          if (attr.name !== "class") {
            node.removeAttribute(attr.name);
          }
        });
        keep(node);
      });
    }
    keep(tpl.content);
    const holder = document.createElement("div");
    holder.appendChild(tpl.content);
    return holder.innerHTML;
  }
  function bindAuto() {
    if (document.body.getAttribute("data-cp-dialog-bound") === "1") {
      return;
    }
    document.body.setAttribute("data-cp-dialog-bound", "1");
    document.addEventListener("click", function(e) {
      const a = e.target.closest("a[data-cp-confirm]");
      if (!a) {
        return;
      }
      const msg = a.getAttribute("data-cp-confirm");
      if (!msg) {
        return;
      }
      e.preventDefault();
      const href = a.getAttribute("href");
      const ttl = a.getAttribute("data-cp-confirm-title") || "";
      const danger = a.getAttribute("data-cp-confirm-danger") === "1";
      const okAttr = a.getAttribute("data-cp-confirm-ok");
      const detailHtml = attributeDetailHtml(
        a.getAttribute("data-cp-confirm-detail")
      );
      const confirmLabel = okAttr && String(okAttr).trim() ? String(okAttr).trim() : danger ? t("delete", "Delete") : t("continue", "Continue");
      confirm({
        title: ttl,
        message: msg,
        detailHtml,
        danger,
        confirmLabel,
        cancelLabel: t("cancel", "Cancel")
      }).then(function(ok) {
        if (ok && href && href !== "#") {
          window.location.href = href;
        }
      });
    });
    document.addEventListener("submit", function(e) {
      const form = e.target;
      if (!form || form.nodeName !== "FORM") {
        return;
      }
      const msg = form.getAttribute("data-cp-confirm");
      if (!msg) {
        return;
      }
      if (form.getAttribute("data-cp-confirmed") === "1") {
        form.removeAttribute("data-cp-confirmed");
        return;
      }
      e.preventDefault();
      const ttl = form.getAttribute("data-cp-confirm-title") || "";
      const danger = form.getAttribute("data-cp-confirm-danger") === "1";
      const fOk = form.getAttribute("data-cp-confirm-ok");
      const detailHtml = attributeDetailHtml(
        form.getAttribute("data-cp-confirm-detail")
      );
      const fConfirmLabel = fOk && String(fOk).trim() ? String(fOk).trim() : danger ? t("delete", "Delete") : t("continue", "Continue");
      confirm({
        title: ttl,
        message: msg,
        detailHtml,
        danger,
        confirmLabel: fConfirmLabel,
        cancelLabel: t("cancel", "Cancel")
      }).then(function(ok) {
        if (ok) {
          form.setAttribute("data-cp-confirmed", "1");
          if (typeof form.requestSubmit === "function") {
            form.requestSubmit();
          } else {
            form.submit();
          }
        }
      });
    });
  }
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", bindAuto);
  } else {
    bindAuto();
  }
  window.mankaiPortalDialog = {
    confirm,
    alert: alertModal,
    prompt: promptModal,
    showCopyLinkModal
  };
})();
