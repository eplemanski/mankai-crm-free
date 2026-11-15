(function() {
  const form = document.getElementById(window.mankaiMobileAddClient.formId);
  if (!form) {
    return;
  }
  const i18n = window.mankaiMobileAddClient.i18n;
  const openSheet = window.mankaiMobileAddClient.openSheet;
  if (openSheet) {
    document.addEventListener("DOMContentLoaded", function() {
      if (window.mankaiAdminPortalSheet && document.getElementById(openSheet)) {
        window.mankaiAdminPortalSheet.open(openSheet);
      }
    });
  }
  const err = document.getElementById("cpm-add-client-error");
  const btn = form.querySelector('[type="submit"]');
  function showError(text) {
    if (err) {
      err.textContent = text;
      err.hidden = false;
      err.scrollIntoView({ block: "nearest" });
    }
  }
  form.addEventListener("input", function() {
    if (err) {
      err.hidden = true;
    }
  });
  function setBusy(busy) {
    if (btn) {
      btn.disabled = busy;
      (btn.querySelector(".cpm-action__label") || btn).textContent = busy ? i18n.creating : i18n.create;
    }
  }
  form.addEventListener("submit", function(e) {
    e.preventDefault();
    if (err) {
      err.hidden = true;
      err.textContent = "";
    }
    const first = form.querySelector('[name="cp_client_first"]');
    if (!first.value.trim()) {
      showError(i18n.needFirst);
      first.focus();
      return;
    }
    const email = form.querySelector('[name="cp_client_email"]');
    if (email.value.trim().indexOf("@") < 1) {
      showError(i18n.needEmail);
      email.focus();
      return;
    }
    const fd = new FormData(form);
    fd.append("action", "mankai_portal_add_client");
    fd.append("nonce", window.mankaiMobileAddClient.nonce);
    setBusy(true);
    fetch(window.mankaiMobileAddClient.ajaxUrl, {
      method: "POST",
      body: fd,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json();
    }).then(function(resp) {
      if (resp && resp.success && resp.data && resp.data.redirect_url) {
        try {
          const u = new URL(
            resp.data.redirect_url,
            window.location.origin
          );
          u.searchParams.set("cp_surface", "mobile");
          window.location.href = u.toString();
        } catch {
          window.location.href = resp.data.redirect_url;
        }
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
