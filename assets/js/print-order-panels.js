(function() {
  if (window.mankaiPrintOrderPanelsBound) {
    return;
  }
  window.mankaiPrintOrderPanelsBound = true;
  function toast(variant, title, message) {
    if (window.mankaiPortalToast) {
      window.mankaiPortalToast.show({ variant, title, message });
    }
  }
  document.addEventListener("submit", function(e) {
    const form = e.target;
    if (!form || !form.hasAttribute || !form.hasAttribute("data-cp-porder-panel")) {
      return;
    }
    e.preventDefault();
    const data = window.mankaiPrintOrderPanels;
    const btn = form.querySelector("button[type=submit]");
    if (btn) {
      btn.disabled = true;
    }
    const fd = new FormData(form);
    fd.set("action", "mankai_portal_save_print_order_panel");
    fetch(data.ajaxUrl, {
      method: "POST",
      body: fd,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json();
    }).then(function(d) {
      if (d && d.success) {
        toast(
          "success",
          data.i18n.saved,
          d.data && d.data.message || data.i18n.updated
        );
        setTimeout(function() {
          window.location.reload();
        }, 400);
        return;
      }
      const msg = d && d.data && (d.data.message || d.data) || data.i18n.failed;
      toast("error", data.i18n.error, String(msg));
      if (btn) {
        btn.disabled = false;
      }
    }).catch(function() {
      toast("error", data.i18n.error, data.i18n.network);
      if (btn) {
        btn.disabled = false;
      }
    });
  });
})();
