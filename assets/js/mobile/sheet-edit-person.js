(function() {
  const data = window.mankaiMobileEditPerson;
  const form = document.getElementById(data.formId);
  if (!form) {
    return;
  }
  const i18n = data.i18n;
  const msg = document.getElementById("cpm-edit-person-msg");
  const btn = form.querySelector('[type="submit"]');
  function showError(text) {
    if (msg) {
      msg.classList.remove("is-ok");
      msg.textContent = text;
      msg.hidden = false;
      msg.scrollIntoView({ block: "nearest" });
    }
  }
  form.addEventListener("input", function() {
    if (msg) {
      msg.hidden = true;
    }
  });
  function setBusy(busy) {
    if (btn) {
      btn.disabled = busy;
      (btn.querySelector(".cpm-action__label") || btn).textContent = busy ? i18n.saving : i18n.save;
    }
  }
  form.addEventListener("submit", function(e) {
    e.preventDefault();
    if (msg) {
      msg.hidden = true;
      msg.textContent = "";
    }
    const first = form.querySelector('[name="first"]');
    if (!first.value.trim()) {
      showError(i18n.needFirst);
      first.focus();
      return;
    }
    const email = form.querySelector('[name="email"]');
    if (email.value.trim().indexOf("@") < 1) {
      showError(i18n.needEmail);
      email.focus();
      return;
    }
    const fd = new FormData(form);
    fd.append("action", "mankai_portal_client_hub_save");
    fd.append("nonce", data.nonce);
    fd.append("kind", data.kind);
    fd.append("id", data.entityId);
    setBusy(true);
    fetch(data.ajaxUrl, {
      method: "POST",
      body: fd,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json();
    }).then(function(resp) {
      if (resp && resp.success) {
        if (window.mankaiAdminPortalSheet) {
          window.mankaiAdminPortalSheet.close(data.sheetId);
        }
        window.location.reload();
        return;
      }
      setBusy(false);
      showError(
        resp && resp.data && resp.data.message ? resp.data.message : i18n.failed
      );
    }).catch(function() {
      setBusy(false);
      showError(i18n.network);
    });
  });
})();
