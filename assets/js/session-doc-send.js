(function() {
  const I = window.mankaiSeI18n || {};
  const f = document.getElementById("cp-doc-send-form"), ajaxUrl = window.mankaiSessionDocSend.ajaxUrl;
  if (!f || f.hasAttribute("data-cp-doc-send-bound")) {
    return;
  }
  f.setAttribute("data-cp-doc-send-bound", "1");
  const search = f.querySelector(".cp-sv-q-attach-search"), empty = f.querySelector(".cp-sv-q-attach-none");
  function applyFilter() {
    const q = (search && search.value ? search.value : "").trim().toLowerCase();
    const cards = f.querySelectorAll(".cp-sv-q-attach-opt");
    let shown = 0;
    for (let i = 0; i < cards.length; i++) {
      const hay = (cards[i].getAttribute("data-search") || "").toLowerCase();
      const match = !q || hay.indexOf(q) !== -1;
      cards[i].hidden = !match;
      if (match) {
        shown++;
      }
    }
    if (empty) {
      empty.hidden = shown > 0;
    }
  }
  if (search) {
    search.addEventListener("input", applyFilter);
    search.addEventListener("search", applyFilter);
  }
  f.addEventListener("submit", function(e) {
    e.preventDefault();
    const msg = document.getElementById("cp-doc-send-msg");
    const picked = f.querySelector(
      "input[name=template_id]:checked, select[name=template_id]"
    );
    if (!picked || !(picked.value || "")) {
      if (msg) {
        msg.style.color = "";
        msg.textContent = I.pickTemplate || window.mankaiSessionDocSend.pickTemplate;
      }
      return;
    }
    const D = window.mankaiSessionDocSend;
    const option = picked.options ? picked.options[picked.selectedIndex] : null;
    const card = picked.closest ? picked.closest("label") : null;
    const titleEl = card ? card.querySelector(".cp-sv-q-attach-opt__title") : null;
    const docTitle = option && option.getAttribute("data-title") || titleEl && titleEl.textContent || "";
    if (!window.mankaiPortalDialog || !window.mankaiPortalDialog.confirm) {
      return;
    }
    window.mankaiPortalDialog.confirm({
      title: (D.confirmTitle || "%s").replace("%s", docTitle),
      message: D.confirmNote || "",
      confirmLabel: D.confirmOk || I.renderAndSend,
      cancelLabel: I.cancel
    }).then(function(ok) {
      if (ok) {
        send(msg);
      }
    });
  });
  function send(msg) {
    const btn = f.querySelector("button[type=submit]");
    btn.disabled = true;
    btn.textContent = I.sending;
    msg.textContent = "";
    msg.style.color = "";
    const fd = new FormData(f);
    fd.append("action", "mankai_portal_doc_send_to_project");
    fetch(ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      body: fd
    }).then(function(r) {
      if (!r.ok) {
        throw new Error("HTTP " + r.status);
      }
      return r.json();
    }).then(function(r) {
      if (r.success) {
        if (window.mankaiPortalToast) {
          window.mankaiPortalToast.show({
            variant: "success",
            title: I.sent,
            message: r.data.message || I.documentSent
          });
        }
        msg.style.color = "#16a34a";
        msg.textContent = (r.data.message || I.sentDot) + I.reloading;
        setTimeout(function() {
          location.reload();
        }, 800);
      } else {
        if (window.mankaiPortalToast) {
          window.mankaiPortalToast.show({
            variant: "error",
            title: I.error,
            message: r.data || I.sendDocFailed
          });
        }
        msg.style.color = "#dc2626";
        msg.textContent = r.data || I.errorDot;
        btn.disabled = false;
        btn.textContent = I.renderAndSend;
      }
    }).catch(function(err) {
      if (window.mankaiPortalToast) {
        window.mankaiPortalToast.show({
          variant: "error",
          title: I.error,
          message: err.message || I.networkError
        });
      }
      msg.style.color = "#dc2626";
      msg.textContent = err.message;
      btn.disabled = false;
      btn.textContent = I.renderAndSend;
    });
  }
})();
