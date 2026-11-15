(function() {
  var form = document.getElementById(window.cpSessionPanelSave.formId);
  if (!form) return;
  var ajaxUrl = window.cpSessionPanelSave.ajaxUrl;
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
            title: window.cpSessionPanelSave.saved,
            message: d.data && d.data.message || window.cpSessionPanelSave.sessionSaved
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
      window.cpPortalUnsavedGuard.dirty(form);
      var msg = d && d.data && (d.data.message || d.data) || window.cpSessionPanelSave.saveFailed;
      if (window.mankaiPortalToast)
        window.mankaiPortalToast.show({
          variant: "error",
          title: window.cpSessionPanelSave.error,
          message: String(msg)
        });
      if (btn) btn.disabled = false;
    }).catch(function() {
      window.cpPortalUnsavedGuard.dirty(form);
      if (window.mankaiPortalToast)
        window.mankaiPortalToast.show({
          variant: "error",
          title: window.cpSessionPanelSave.error,
          message: window.cpSessionPanelSave.networkError
        });
      if (btn) btn.disabled = false;
    });
  });
})();
