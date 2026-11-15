(function() {
  const data = window.mankaiMobileSessionStatusConfirm;
  const sheet = document.getElementById(data.sheetId);
  const form = sheet ? sheet.querySelector("form") : null;
  const select = form ? form.querySelector('[name="session_status"]') : null;
  if (!form || !select || form.getAttribute("data-cpm-status-ask") === "1") {
    return;
  }
  form.setAttribute("data-cpm-status-ask", "1");
  form.addEventListener("submit", function(e) {
    if (form.getAttribute("data-cpm-confirmed") === "1") {
      form.removeAttribute("data-cpm-confirmed");
      return;
    }
    const ask = select.value !== data.loaded ? data.asks[select.value] : null;
    if (!ask || !ask.message) {
      return;
    }
    e.preventDefault();
    const dialog = window.mankaiPortalDialog;
    if (!dialog || !dialog.confirm) {
      return;
    }
    dialog.confirm({
      title: ask.title,
      message: ask.message,
      confirmLabel: ask.ok,
      cancelLabel: ask.cancel,
      danger: !!ask.danger
    }).then(function(ok) {
      if (!ok) {
        return;
      }
      form.setAttribute("data-cpm-confirmed", "1");
      if (typeof form.requestSubmit === "function") {
        form.requestSubmit();
      } else {
        form.submit();
      }
    });
  });
})();
