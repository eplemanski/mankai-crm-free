(function() {
  const data = window.mankaiDocSign;
  const i18n = data.i18n;
  const nameEl = document.getElementById("cpDocSignerName");
  const checkEl = document.getElementById("cpDocSignCheck");
  const btnEl = document.getElementById("cpDocSignBtn");
  const msgEl = document.getElementById("cpDocSignMsg");
  if (!nameEl || !checkEl || !btnEl || !msgEl) {
    return;
  }
  function fill(text, value) {
    return text.replace("%s", function() {
      return value;
    });
  }
  function syncBtn() {
    btnEl.disabled = !(nameEl.value.trim().length >= 2 && checkEl.checked);
  }
  function showMessage(text, variant) {
    msgEl.className = "cp-doc-sign-msg" + (variant ? " cp-doc-sign-msg--" + variant : "");
    msgEl.textContent = text;
  }
  function unlock() {
    btnEl.disabled = false;
    btnEl.textContent = i18n.sign;
  }
  function sign(name) {
    btnEl.disabled = true;
    btnEl.textContent = i18n.signing;
    showMessage("", "");
    const fd = new FormData();
    fd.append("action", "mankai_portal_doc_sign");
    fd.append("_nonce", data.nonce);
    fd.append("project_id", data.projectId);
    fd.append("instance_id", data.instanceId);
    fd.append("content_sha256", data.sha256 || "");
    fd.append("signer_name", name);
    fetch(data.ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      body: fd
    }).then(function(r) {
      if (!r.ok) {
        throw new Error("HTTP " + r.status);
      }
      return r.json();
    }).then(function(j) {
      if (j.success) {
        showMessage(i18n.signed, "success");
        setTimeout(function() {
          window.location.reload();
        }, 1200);
        return;
      }
      showMessage(j.data || i18n.failed, "error");
      unlock();
    }).catch(function(e) {
      showMessage(fill(i18n.networkError, e.message), "error");
      unlock();
    });
  }
  nameEl.addEventListener("input", syncBtn);
  checkEl.addEventListener("change", syncBtn);
  syncBtn();
  btnEl.addEventListener("click", function() {
    if (btnEl.disabled) {
      return;
    }
    const dlg = window.mankaiPortalDialog;
    if (!dlg || !dlg.confirm) {
      return;
    }
    const name = nameEl.value.trim();
    dlg.confirm({
      title: i18n.confirmTitle,
      message: fill(i18n.confirmMessage, name),
      confirmLabel: i18n.sign,
      cancelLabel: i18n.cancel
    }).then(function(ok) {
      if (ok) {
        sign(name);
      }
    });
  });
})();
