(function() {
  const data = window.mankaiMobileSendDocument;
  const form = document.getElementById(data.formId);
  if (!form) {
    return;
  }
  const fb = document.getElementById("cpm-doc-feedback");
  const btn = form.querySelector('[type="submit"]');
  const template = form.querySelector('[name="template_id"]');
  function show(text, ok) {
    if (fb) {
      fb.classList.toggle("is-ok", !!ok);
      fb.textContent = text;
      fb.hidden = false;
      fb.scrollIntoView({ block: "nearest" });
    }
  }
  function setButton(busy) {
    if (btn) {
      btn.disabled = busy;
      (btn.querySelector(".cpm-action__label") || btn).textContent = busy ? data.i18n.sending : data.i18n.send;
    }
  }
  function askFirst(documentName) {
    const words = data.emails ? data.i18n.confirmEmail : data.i18n.confirmQuiet;
    if (!window.mankaiPortalDialog) {
      return Promise.resolve(true);
    }
    return window.mankaiPortalDialog.confirm({
      title: data.i18n.confirmTitle,
      message: words.replace("%1$s", () => documentName).replace("%2$s", () => data.client || data.i18n.thisSession),
      confirmLabel: data.i18n.send
    });
  }
  form.addEventListener("submit", function(e) {
    e.preventDefault();
    if (fb) {
      fb.hidden = true;
      fb.textContent = "";
    }
    if (!template.value) {
      show(data.i18n.choose, false);
      return;
    }
    askFirst(template.options[template.selectedIndex].text).then(
      function(ok) {
        if (ok) {
          send();
        }
      }
    );
  });
  function send() {
    const fd = new FormData();
    fd.append("action", "mankai_portal_doc_send_to_project");
    fd.append("_nonce", data.nonce);
    fd.append("project_id", data.projectId);
    fd.append("template_id", template.value);
    setButton(true);
    fetch(data.ajaxUrl, {
      method: "POST",
      body: fd,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json();
    }).then(function(resp) {
      setButton(false);
      if (resp && resp.success) {
        show(data.i18n.sent, true);
        setTimeout(function() {
          if (window.mankaiAdminPortalSheet) {
            window.mankaiAdminPortalSheet.close(data.sheetId);
          }
        }, 900);
        return;
      }
      show(
        resp && resp.data && resp.data.message ? resp.data.message : data.i18n.failed,
        false
      );
    }).catch(function() {
      setButton(false);
      show(data.i18n.network, false);
    });
  }
})();
