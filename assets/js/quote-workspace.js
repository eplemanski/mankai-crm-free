(function() {
  if (window.mankaiQuoteWorkspaceBound) {
    return;
  }
  window.mankaiQuoteWorkspaceBound = true;
  const data = window.mankaiQuoteWorkspace || {};
  const i18n = data.i18n || {};
  const busy = /* @__PURE__ */ new Set();
  const ACTIONS = {
    send: {
      ajax: "mankai_quote_send",
      title: "sendTitle",
      message: "sendMsg",
      ok: "sendOk"
    },
    resend: {
      ajax: "mankai_quote_resend",
      title: "resendTitle",
      message: "resendMsg",
      ok: "resendOk"
    },
    extend: {
      ajax: "mankai_quote_extend",
      title: "extendTitle",
      message: "extendMsg",
      ok: "extendOk"
    },
    accept: {
      ajax: "mankai_quote_mark_accepted",
      title: "acceptTitle",
      message: "acceptMsg",
      ok: "acceptOk"
    },
    decline: {
      ajax: "mankai_quote_mark_declined",
      title: "declineTitle",
      message: "declineMsg",
      ok: "declineOk",
      note: true
    },
    delete: {
      ajax: "mankai_quote_delete",
      title: "deleteTitle",
      message: "deleteMsg",
      ok: "deleteOk",
      danger: true
    }
  };
  function toast(variant, title, message) {
    if (window.mankaiPortalToast && window.mankaiPortalToast.show) {
      window.mankaiPortalToast.show({ variant, title, message });
    }
  }
  function errorText(body) {
    const d = body && body.data;
    if (typeof d === "string") {
      return d;
    }
    return d && d.message || i18n.error || "";
  }
  function refresh(quoteId, removed) {
    document.dispatchEvent(
      new window.CustomEvent("cp:ws-refresh", {
        detail: { id: quoteId, removed: !!removed }
      })
    );
  }
  function post(action, quoteId, nonce, extra) {
    const form = new window.FormData();
    form.append("action", action);
    form.append("_ajax_nonce", nonce);
    form.append("quote_id", String(quoteId));
    Object.keys(extra).forEach(
      (key) => form.append(key, extra[key])
    );
    return window.fetch(data.ajaxUrl, {
      method: "POST",
      body: form,
      credentials: "same-origin"
    }).then((response) => response.json());
  }
  function run(key, button, extra) {
    const spec = ACTIONS[key];
    const quoteId = parseInt(
      button.getAttribute("data-cp-quote-id") || "0",
      10
    );
    busy.add(quoteId);
    button.setAttribute("disabled", "disabled");
    post(
      spec.ajax,
      quoteId,
      button.getAttribute("data-cp-nonce") || "",
      extra
    ).then((body) => {
      if (body && body.success) {
        if ("delete" === key && body.data && body.data.undo && window.mankaiUndo) {
          window.mankaiUndo.offer(body.data.undo);
        } else {
          toast(
            "delete" === key ? "destructive" : "success",
            i18n.done || "",
            body.data && body.data.message || ""
          );
        }
        refresh(quoteId, "delete" === key);
        return;
      }
      toast("error", i18n.error || "", errorText(body));
    }).catch(
      () => toast("error", i18n.error || "", i18n.network || "")
    ).finally(() => {
      busy.delete(quoteId);
      button.removeAttribute("disabled");
    });
  }
  function ask(spec, onNote) {
    const dialog = window.mankaiPortalDialog;
    if (!dialog || !dialog.confirm) {
      return Promise.resolve(false);
    }
    const opts = {
      title: i18n[spec.title] || "",
      message: i18n[spec.message] || "",
      confirmLabel: i18n[spec.ok] || "",
      cancelLabel: i18n.cancel || "",
      danger: !!spec.danger
    };
    if (spec.note) {
      opts.notePlaceholder = i18n.declineNote || "";
      opts.noteMaxlength = 500;
      opts.onNote = onNote;
    }
    return dialog.confirm(opts);
  }
  function askSent() {
    return window.mankaiPortalDialog.confirm({
      title: i18n.deleteSentTitle || "",
      message: i18n.deleteSentMsg || "",
      confirmLabel: i18n.deleteOk || "",
      cancelLabel: i18n.cancel || "",
      danger: true
    }).then(
      (again) => again ? { confirm_sent_delete: "1" } : null
    );
  }
  function confirmDelete(status) {
    const sent = ["sent", "changes_requested", "declined"].includes(
      status
    );
    if (i18n.undo) {
      return sent ? askSent() : Promise.resolve({});
    }
    return ask(ACTIONS.delete).then((ok) => {
      if (!ok || !sent) {
        return ok ? {} : null;
      }
      return askSent();
    });
  }
  document.addEventListener("click", (event) => {
    const button = event.target.closest("[data-cp-quote-action]");
    const key = button ? button.getAttribute("data-cp-quote-action") : "";
    if (!button || !ACTIONS[key] || button.closest("[data-mankai-app]")) {
      return;
    }
    event.preventDefault();
    const quoteId = parseInt(
      button.getAttribute("data-cp-quote-id") || "0",
      10
    );
    if (!quoteId || busy.has(quoteId)) {
      return;
    }
    if ("delete" === key) {
      confirmDelete(
        button.getAttribute("data-cp-quote-status") || ""
      ).then((extra) => {
        if (extra) {
          run(key, button, extra);
        }
      });
      return;
    }
    let note = "";
    ask(ACTIONS[key], (value) => {
      note = value;
    }).then((ok) => {
      if (ok) {
        run(key, button, ACTIONS[key].note ? { reason: note } : {});
      }
    });
  });
})();
