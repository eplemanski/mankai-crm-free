(function() {
  var form = document.getElementById(window.mankaiSessionPanelSave.formId);
  if (!form) return;
  var ajaxUrl = window.mankaiSessionPanelSave.ajaxUrl;
  form.addEventListener("submit", function(e) {
    e.preventDefault();
    var btn = form.querySelector("button[type=submit]");
    if (btn) btn.disabled = true;
    var fd = new FormData(form);
    fd.set("action", "mankai_portal_save_session_panel");
    fetch(ajaxUrl, {
      method: "POST",
      body: fd,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json();
    }).then(function(d) {
      if (d && d.success) {
        if (window.mankaiPortalToast)
          window.mankaiPortalToast.show({
            variant: "success",
            title: window.mankaiSessionPanelSave.saved,
            message: d.data && d.data.message || window.mankaiSessionPanelSave.sessionSaved
          });
        if (d.data && d.data.needs_reschedule && d.data.reload_url) {
          setTimeout(function() {
            location.href = d.data.reload_url;
          }, 400);
          return;
        }
        setTimeout(function() {
          location.reload();
        }, 400);
        return;
      }
      window.mankaiPortalUnsavedGuard.dirty(form);
      var msg = d && d.data && (d.data.message || d.data) || window.mankaiSessionPanelSave.saveFailed;
      if (window.mankaiPortalToast)
        window.mankaiPortalToast.show({
          variant: "error",
          title: window.mankaiSessionPanelSave.error,
          message: String(msg)
        });
      if (btn) btn.disabled = false;
    }).catch(function() {
      window.mankaiPortalUnsavedGuard.dirty(form);
      if (window.mankaiPortalToast)
        window.mankaiPortalToast.show({
          variant: "error",
          title: window.mankaiSessionPanelSave.error,
          message: window.mankaiSessionPanelSave.networkError
        });
      if (btn) btn.disabled = false;
    });
  });
})();
