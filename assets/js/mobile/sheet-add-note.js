(function() {
  const data = window.mankaiMobileAddNote;
  const form = document.getElementById(data.formId);
  if (!form) {
    return;
  }
  const fb = document.getElementById("cpm-add-note-feedback");
  const btn = form.querySelector('[type="submit"]');
  function show(text, ok) {
    if (fb) {
      fb.classList.toggle("is-ok", !!ok);
      fb.textContent = text;
      fb.hidden = false;
      fb.scrollIntoView({ block: "nearest" });
    }
  }
  form.addEventListener("submit", function(e) {
    e.preventDefault();
    if (fb) {
      fb.hidden = true;
      fb.textContent = "";
    }
    const fd = new FormData();
    fd.append("action", "mankai_portal_save_internal_notes");
    fd.append("nonce", data.nonce);
    fd.append("entity_type", data.entityType);
    fd.append("entity_id", data.entityId);
    fd.append("notes", form.querySelector('[name="notes"]').value);
    if (btn) {
      btn.disabled = true;
    }
    fetch(data.ajaxUrl, {
      method: "POST",
      body: fd,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json();
    }).then(function(resp) {
      if (btn) {
        btn.disabled = false;
      }
      if (resp && resp.success) {
        show(
          resp.data && resp.data.message || data.i18n.saved,
          true
        );
        setTimeout(function() {
          if (window.mankaiAdminPortalSheet) {
            window.mankaiAdminPortalSheet.close(data.sheetId);
          }
          window.location.reload();
        }, 800);
        return;
      }
      show(
        resp && resp.data && resp.data.message ? resp.data.message : data.i18n.failed,
        false
      );
    }).catch(function() {
      if (btn) {
        btn.disabled = false;
      }
      show(data.i18n.network, false);
    });
  });
})();
