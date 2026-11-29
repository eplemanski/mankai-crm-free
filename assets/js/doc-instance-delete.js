(function() {
  const L = window.mankaiDocInstanceDelete.strings, A = window.mankaiDocInstanceDelete.ajaxUrl;
  document.querySelectorAll("[data-cp-doc-delete]:not([data-cp-doc-bound])").forEach(function(b) {
    b.setAttribute("data-cp-doc-bound", "1");
    b.addEventListener("click", function() {
      const t = b.textContent;
      function reset() {
        b.disabled = false;
        b.textContent = t;
      }
      const go = window.mankaiPortalDialog && window.mankaiPortalDialog.confirm ? window.mankaiPortalDialog.confirm({
        title: L.title,
        message: L.message,
        confirmLabel: L.confirm,
        cancelLabel: L.cancel,
        danger: true
      }) : (
        // eslint-disable-next-line no-alert -- the browser's own confirm, only when the portal dialog isn't loaded
        Promise.resolve(window.confirm(L.message))
      );
      go.then(function(ok) {
        if (!ok) {
          return;
        }
        b.disabled = true;
        b.textContent = L.working;
        const fd = new FormData();
        fd.append("action", "mankai_portal_doc_delete_instance");
        fd.append(
          "_nonce",
          b.getAttribute("data-cp-doc-nonce")
        );
        fd.append(
          "project_id",
          b.getAttribute("data-cp-doc-entity")
        );
        fd.append(
          "instance_id",
          b.getAttribute("data-cp-doc-delete")
        );
        return fetch(A, {
          method: "POST",
          credentials: "same-origin",
          body: fd
        }).then(function(r) {
          return r.json();
        }).then(function(r) {
          if (r && r.success) {
            if (window.mankaiPortalToast) {
              window.mankaiPortalToast.show({
                variant: "destructive",
                title: L.title,
                message: L.deleted
              });
            }
            setTimeout(function() {
              location.reload();
            }, 400);
            return;
          }
          const m = r && r.data && (r.data.message || r.data) || L.failed;
          if (window.mankaiPortalToast) {
            window.mankaiPortalToast.show({
              variant: "error",
              title: L.failed,
              message: String(m)
            });
          }
          reset();
        }).catch(function() {
          if (window.mankaiPortalToast) {
            window.mankaiPortalToast.show({
              variant: "error",
              title: L.failed,
              message: L.network
            });
          }
          reset();
        });
      });
    });
  });
})();
