(function() {
  const data = window.mankaiMobileInboxCompose;
  const form = document.getElementById(data.formId);
  if (!form) {
    return;
  }
  const err = document.getElementById(data.errorId);
  const btn = form.querySelector('[type="submit"]') || document.querySelector('[type="submit"][form="' + data.formId + '"]');
  function showError(text) {
    if (err) {
      err.textContent = text;
      err.hidden = false;
      err.scrollIntoView({ block: "nearest" });
    }
  }
  function firstMissing() {
    const checks = [
      ["to", data.i18n.needTo],
      ["subject", data.i18n.needSubject],
      ["body", data.i18n.needBody]
    ];
    for (let i = 0; i < checks.length; i++) {
      const field = form.querySelector(
        '[name="' + checks[i][0] + '"]'
      );
      const value = field ? field.value.trim() : "";
      if (!value || checks[i][0] === "to" && value.indexOf("@") < 1) {
        return { field, message: checks[i][1] };
      }
    }
    return null;
  }
  form.addEventListener("submit", function(e) {
    e.preventDefault();
    if (err) {
      err.hidden = true;
      err.textContent = "";
    }
    const missing = firstMissing();
    if (missing) {
      showError(missing.message);
      if (missing.field) {
        missing.field.focus();
      }
      return;
    }
    const fd = new FormData(form);
    fd.append("action", "mankai_comm_compose_new");
    fd.append("_ajax_nonce", data.nonce);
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
      if (resp && resp.success) {
        if (data.doneUrl) {
          window.location.href = data.doneUrl;
        } else {
          window.location.reload();
        }
        return;
      }
      if (btn) {
        btn.disabled = false;
      }
      const msg = resp && resp.data;
      showError(
        typeof msg === "string" && msg ? msg : data.i18n.failed
      );
    }).catch(function() {
      if (btn) {
        btn.disabled = false;
      }
      showError(data.i18n.network);
    });
  });
})();
