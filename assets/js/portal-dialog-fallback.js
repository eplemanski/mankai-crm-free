(function() {
  if (typeof window.mankaiPortalDialog !== "undefined") {
    return;
  }
  function realDialogBound() {
    return document.body.getAttribute("data-cp-dialog-bound") === "1";
  }
  const L = window.mankaiDialogFallbackLabels || {};
  window.mankaiPortalDialog = {
    confirm(o) {
      const opts = o || {};
      const m = (opts.title ? opts.title + "\n\n" : "") + (opts.message || L.continueQuestion || "Continue?");
      return Promise.resolve(window.confirm(m));
    },
    alert(o) {
      const opts = o || {};
      const m = (opts.title ? opts.title + ": " : "") + (opts.message || "");
      if (m) {
        window.alert(m);
      }
      return Promise.resolve();
    },
    showCopyLinkModal(u) {
      window.prompt(L.copyThisLink || "Copy this link:", u || "");
      return Promise.resolve();
    }
  };
  document.addEventListener("click", function(e) {
    const a = e.target.closest && e.target.closest("a[data-cp-confirm]");
    if (!a || realDialogBound()) {
      return;
    }
    const msg = a.getAttribute("data-cp-confirm");
    if (!msg) {
      return;
    }
    e.preventDefault();
    const h = a.getAttribute("href");
    if (window.confirm(msg) && h && h !== "#") {
      window.location.href = h;
    }
  });
  document.addEventListener("submit", function(e) {
    const f = e.target;
    if (!f || f.nodeName !== "FORM") {
      return;
    }
    const msg = f.getAttribute("data-cp-confirm");
    if (!msg || realDialogBound()) {
      return;
    }
    if (f.getAttribute("data-cp-confirmed") === "1") {
      f.removeAttribute("data-cp-confirmed");
      return;
    }
    e.preventDefault();
    if (!window.confirm(msg)) {
      return;
    }
    f.setAttribute("data-cp-confirmed", "1");
    setTimeout(function() {
      if (typeof f.requestSubmit === "function") {
        f.requestSubmit();
      } else {
        f.submit();
      }
    }, 0);
  });
})();
