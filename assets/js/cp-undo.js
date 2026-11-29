(function() {
  if (window.mankaiUndoReady) {
    return;
  }
  window.mankaiUndoReady = true;
  const data = window.mankaiUndoData || {};
  const NOTE_KEY = "cpUndoNote";
  const NEXT_KEY = "cpUndoNext";
  function toast(opts) {
    if (window.mankaiPortalToast && window.mankaiPortalToast.show) {
      return window.mankaiPortalToast.show(opts);
    }
    return null;
  }
  function remember(message) {
    try {
      window.sessionStorage.setItem(NOTE_KEY, String(message));
    } catch {
    }
  }
  function showRemembered() {
    let message = "";
    try {
      message = window.sessionStorage.getItem(NOTE_KEY) || "";
      window.sessionStorage.removeItem(NOTE_KEY);
    } catch {
      return;
    }
    if (message) {
      toast({ variant: "success", title: message, durationMs: 4e3 });
    }
  }
  function fail(message) {
    toast({
      variant: "error",
      title: data.cantUndo || "",
      message: message || data.tooLate || ""
    });
  }
  function done(result) {
    remember(result.message || data.restored);
    if (result.url) {
      window.location.assign(result.url);
    } else {
      window.location.reload();
    }
  }
  function restore(undo) {
    const body = new window.FormData();
    body.append("action", "mankai_undo_delete");
    body.append("nonce", data.nonce || "");
    body.append("token", undo.token);
    window.fetch(data.ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      body
    }).then(function(response) {
      return response.json();
    }).then(function(json) {
      if (json && json.success) {
        done(json.data || {});
      } else {
        fail(json && json.data && json.data.message);
      }
    }).catch(function() {
      fail(data.failed);
    });
  }
  function offer(undo) {
    if (!undo || !undo.token) {
      return null;
    }
    return toast({
      variant: "destructive",
      title: undo.label || "",
      actionLabel: data.undo || "Undo",
      durationMs: (undo.seconds || 8) * 1e3,
      onAction() {
        restore(undo);
      }
    });
  }
  function offerAfterReload(undo, address) {
    try {
      window.sessionStorage.setItem(NEXT_KEY, JSON.stringify(undo));
    } catch {
    }
    if (address) {
      window.location.assign(address);
    } else {
      window.location.reload();
    }
  }
  function showNext() {
    try {
      const next = JSON.parse(
        window.sessionStorage.getItem(NEXT_KEY) || "null"
      );
      window.sessionStorage.removeItem(NEXT_KEY);
      offer(next);
    } catch {
    }
  }
  function invoiceAction(button, action) {
    const withoutInvoice = function() {
      const here = new window.URL(window.location.href);
      here.searchParams.delete("cp_invoice_id");
      return here.toString();
    };
    const deleting = "mankai_ws_invoice_delete" === action;
    const body = new window.FormData();
    body.append("action", action);
    body.append("nonce", button.getAttribute("data-cp-nonce") || "");
    body.append(
      "invoice_id",
      button.getAttribute(
        deleting ? "data-cp-ws-invoice-delete" : "data-cp-ws-invoice-cancel"
      ) || ""
    );
    if (!deleting) {
      body.append("mode", "cancel");
    }
    window.fetch(data.ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      body
    }).then(function(response) {
      return response.json();
    }).then(function(json) {
      if (json && json.success && json.data.undo) {
        offerAfterReload(
          json.data.undo,
          deleting ? withoutInvoice() : ""
        );
      } else if (json && json.success) {
        window.location.reload();
      } else {
        fail(json && json.data && json.data.message);
      }
    }).catch(function() {
      fail(data.failed);
    });
  }
  document.addEventListener(
    "click",
    function(event) {
      const button = event.target instanceof Element ? event.target.closest(
        "[data-cp-ws-invoice-cancel], [data-cp-ws-invoice-delete]"
      ) : null;
      if (!button || "1" !== button.getAttribute("data-cp-undo") || button.closest("[data-mankai-app]")) {
        return;
      }
      if (button.hasAttribute("data-cp-ws-invoice-delete")) {
        event.preventDefault();
        event.stopImmediatePropagation();
        invoiceAction(button, "mankai_ws_invoice_delete");
      } else if ("cancel" === button.getAttribute("data-cp-mode")) {
        event.preventDefault();
        event.stopImmediatePropagation();
        invoiceAction(button, "mankai_ws_invoice_cancel");
      }
    },
    true
  );
  window.mankaiUndo = { offer, offerAfterReload };
  function start() {
    showRemembered();
    showNext();
    if (data.pending) {
      offer(data.pending);
    }
    const params = new window.URLSearchParams(window.location.search);
    if (params.has("cp_undo")) {
      params.delete("cp_undo");
      const query = params.toString();
      try {
        window.history.replaceState(
          null,
          "",
          window.location.pathname + (query ? "?" + query : "") + window.location.hash
        );
      } catch {
      }
    }
  }
  if ("loading" === document.readyState) {
    document.addEventListener("DOMContentLoaded", start);
  } else {
    start();
  }
})();
