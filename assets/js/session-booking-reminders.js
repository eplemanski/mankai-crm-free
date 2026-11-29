(function() {
  if (window.mankaiSvBookingReminderBound) {
    return;
  }
  window.mankaiSvBookingReminderBound = true;
  const ajaxUrl = window.mankaiSessionReminders.ajaxUrl;
  const I = window.mankaiSessionReminders.i18n;
  function toast(variant, title, message) {
    if (window.mankaiPortalToast) {
      window.mankaiPortalToast.show({
        variant,
        title,
        message
      });
    }
  }
  function finishSuccess(d) {
    let msg = d && d.data && d.data.message || I.sentMsg;
    if (d && d.data && d.data.subtext) {
      msg += " " + d.data.subtext;
    }
    toast("success", I.sentTitle, msg);
    window.setTimeout(function() {
      location.reload();
    }, 400);
  }
  function finishError(d) {
    const msg = d && d.data && d.data.message || I.errSend;
    toast("error", I.errTitle, msg);
  }
  document.addEventListener("click", function(e) {
    const c = e.target.closest("[data-cp-na-copy-signing-url]");
    if (c) {
      const u = c.getAttribute("data-cp-na-copy-signing-url");
      if (!u) {
        return;
      }
      const det = c.closest("details.cp-sv-action-bar__overflow");
      if (det) {
        det.open = false;
      }
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(u).then(function() {
          toast("success", I.copiedTitle, I.copiedMsg);
        }).catch(function() {
        });
      }
      return;
    }
    const b = e.target.closest("[data-cp-sv-booking-reminder]");
    if (!b) {
      return;
    }
    e.preventDefault();
    e.stopPropagation();
    const kind = b.getAttribute("data-cp-bd-cta") || "";
    const fd = new FormData();
    if ("q_reminder" === kind) {
      fd.append("action", "mankai_portal_send_questionnaire_reminder");
      fd.append(
        "session_id",
        b.getAttribute("data-session-id") || ""
      );
      fd.append("_wpnonce", b.getAttribute("data-nonce") || "");
    } else if ("doc_reminder" === kind) {
      fd.append("action", "mankai_portal_send_contract_reminder");
      fd.append(
        "project_id",
        b.getAttribute("data-cp-na-project") || b.getAttribute("data-cp-na-entity-id") || ""
      );
      fd.append("nonce", b.getAttribute("data-cp-na-nonce") || "");
    } else if ("pay_reminder" === kind) {
      fd.append("action", "mankai_portal_send_invoice_reminder");
      fd.append(
        "entity_id",
        b.getAttribute("data-cp-na-entity-id") || ""
      );
      fd.append("nonce", b.getAttribute("data-cp-na-nonce") || "");
      const pt = b.getAttribute("data-cp-na-pay-type") || "";
      if (pt) {
        fd.append("pay_type", pt);
      }
    } else {
      return;
    }
    b.disabled = true;
    fetch(ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      body: fd
    }).then(function(r) {
      return r.json();
    }).finally(function() {
      b.disabled = false;
    }).then(function(d) {
      if (!d || !d.success) {
        finishError(d);
        return;
      }
      finishSuccess(d);
    }).catch(function() {
      finishError(null);
    });
  });
})();
