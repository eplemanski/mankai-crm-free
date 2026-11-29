(function() {
  "use strict";
  function getOverlay() {
    return document.getElementById("cp-pay-detail-overlay");
  }
  function closeModal() {
    const o = getOverlay();
    if (!o) {
      return;
    }
    o.setAttribute("hidden", "hidden");
    o.setAttribute("aria-hidden", "true");
    o.classList.remove("is-open");
    document.removeEventListener("keydown", onDocKeydown);
  }
  function financeAjaxSetLoadingBody(body, message) {
    body.innerHTML = "";
    const wrap = document.createElement("div");
    wrap.className = "cp-finance-ajax-shell cp-finance-ajax-shell--loading";
    wrap.setAttribute("role", "status");
    wrap.setAttribute("aria-live", "polite");
    const loadP = document.createElement("p");
    loadP.className = "cp-pay-detail-loading";
    loadP.textContent = message;
    wrap.appendChild(loadP);
    body.appendChild(wrap);
  }
  function financeAjaxSetErrorBody(body, message) {
    body.innerHTML = "";
    const wrap = document.createElement("div");
    wrap.className = "cp-finance-ajax-shell cp-finance-ajax-shell--error";
    wrap.setAttribute("role", "alert");
    const errP = document.createElement("p");
    errP.className = "cp-pay-detail-loading";
    errP.textContent = message;
    wrap.appendChild(errP);
    body.appendChild(wrap);
  }
  function onDocKeydown(ev) {
    if (ev.key === "Escape") {
      ev.preventDefault();
      closeModal();
    }
  }
  function loadPaymentDetail(paymentId) {
    const o = getOverlay();
    const body = document.getElementById("cp-pay-detail-body");
    const titleEl = document.getElementById("cp-pay-detail-title");
    if (!o || !body || !titleEl || typeof mankaiAdminPaymentDetail === "undefined") {
      return;
    }
    titleEl.textContent = mankaiAdminPaymentDetail.i18n.loading;
    financeAjaxSetLoadingBody(
      body,
      mankaiAdminPaymentDetail.i18n.loading
    );
    const fd = new FormData();
    fd.append("action", "mankai_admin_payment_detail");
    fd.append("nonce", mankaiAdminPaymentDetail.nonce);
    fd.append("payment_id", String(paymentId));
    return fetch(mankaiAdminPaymentDetail.ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      body: fd
    }).then(function(r) {
      return r.json();
    }).then(function(resp) {
      if (!resp || !resp.success) {
        const msg = resp && resp.data && resp.data.message ? resp.data.message : mankaiAdminPaymentDetail.i18n.error;
        financeAjaxSetErrorBody(body, msg);
        return;
      }
      const d = resp.data || {};
      if (d.title) {
        titleEl.textContent = d.title;
      }
      body.innerHTML = d.html || "";
    }).catch(function() {
      financeAjaxSetErrorBody(
        body,
        mankaiAdminPaymentDetail.i18n.error
      );
    });
  }
  function loadExpenseDetail(expenseId) {
    const o = getOverlay();
    const body = document.getElementById("cp-pay-detail-body");
    const titleEl = document.getElementById("cp-pay-detail-title");
    if (!o || !body || !titleEl || typeof mankaiAdminPaymentDetail === "undefined") {
      return;
    }
    titleEl.textContent = mankaiAdminPaymentDetail.i18n.loading;
    financeAjaxSetLoadingBody(
      body,
      mankaiAdminPaymentDetail.i18n.loading
    );
    const fd = new FormData();
    fd.append("action", "mankai_admin_expense_detail");
    fd.append("nonce", mankaiAdminPaymentDetail.expenseNonce);
    fd.append("expense_id", String(expenseId));
    return fetch(mankaiAdminPaymentDetail.ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      body: fd
    }).then(function(r) {
      return r.json();
    }).then(function(resp) {
      if (!resp || !resp.success) {
        const msg = resp && resp.data && resp.data.message ? resp.data.message : mankaiAdminPaymentDetail.i18n.expenseError || mankaiAdminPaymentDetail.i18n.error;
        financeAjaxSetErrorBody(body, msg);
        return;
      }
      const d = resp.data || {};
      if (d.title) {
        titleEl.textContent = d.title;
      }
      body.innerHTML = d.html || "";
    }).catch(function() {
      financeAjaxSetErrorBody(
        body,
        mankaiAdminPaymentDetail.i18n.expenseError || mankaiAdminPaymentDetail.i18n.error
      );
    });
  }
  function openExpenseModal(expenseId) {
    const o = getOverlay();
    const body = document.getElementById("cp-pay-detail-body");
    const titleEl = document.getElementById("cp-pay-detail-title");
    if (!o || !body || !titleEl || typeof mankaiAdminPaymentDetail === "undefined") {
      return;
    }
    o.removeAttribute("hidden");
    o.setAttribute("aria-hidden", "false");
    o.classList.add("is-open");
    document.addEventListener("keydown", onDocKeydown);
    loadExpenseDetail(expenseId);
  }
  function openModal(paymentId) {
    const o = getOverlay();
    const body = document.getElementById("cp-pay-detail-body");
    const titleEl = document.getElementById("cp-pay-detail-title");
    if (!o || !body || !titleEl || typeof mankaiAdminPaymentDetail === "undefined") {
      return;
    }
    o.removeAttribute("hidden");
    o.setAttribute("aria-hidden", "false");
    o.classList.add("is-open");
    document.addEventListener("keydown", onDocKeydown);
    loadPaymentDetail(paymentId);
  }
  document.addEventListener("click", function(e) {
    const dismiss = e.target.closest("[data-cp-pay-detail-dismiss]");
    if (dismiss) {
      e.preventDefault();
      closeModal();
      return;
    }
    const profileAv = e.target.closest(
      "a.cp-portal-client-avatar-link[href]"
    );
    if (profileAv) {
      return;
    }
    const exTr = e.target.closest("[data-cp-expense-detail]");
    if (exTr) {
      const eid = exTr.getAttribute("data-cp-expense-detail");
      if (eid) {
        openExpenseModal(parseInt(eid, 10));
      }
      return;
    }
    const tr = e.target.closest("[data-cp-pay-detail]");
    if (!tr) {
      return;
    }
    const id = tr.getAttribute("data-cp-pay-detail");
    if (id) {
      openModal(parseInt(id, 10));
    }
  });
  document.addEventListener("keydown", function(e) {
    if (e.target.closest("a.cp-portal-client-avatar-link[href]")) {
      return;
    }
    const exTr = e.target.closest("[data-cp-expense-detail]");
    if (exTr && (e.key === "Enter" || e.key === " ")) {
      e.preventDefault();
      const eid = exTr.getAttribute("data-cp-expense-detail");
      if (eid) {
        openExpenseModal(parseInt(eid, 10));
      }
      return;
    }
    const tr = e.target.closest("[data-cp-pay-detail]");
    if (!tr || e.key !== "Enter" && e.key !== " ") {
      return;
    }
    e.preventDefault();
    const id = tr.getAttribute("data-cp-pay-detail");
    if (id) {
      openModal(parseInt(id, 10));
    }
  });
  document.addEventListener("submit", function(e) {
    const raw = e.target;
    let form = null;
    if (e.submitter && e.submitter.form) {
      form = e.submitter.form;
    } else if (raw && raw.tagName === "FORM") {
      form = raw;
    } else if (raw && raw.closest) {
      form = raw.closest("form");
    }
    if (!form || form.id !== "cp-stripe-refund-form" && form.id !== "cp-paypal-refund-form") {
      return;
    }
    e.preventDefault();
    if (typeof mankaiAdminPaymentDetail === "undefined") {
      if (window.mankaiPortalDialog && window.mankaiPortalDialog.alert) {
        window.mankaiPortalDialog.alert({
          title: "Payment details",
          message: "Payment details script is not loaded. Refresh the page and try again.",
          variant: "error"
        });
      }
      return;
    }
    const i18n = mankaiAdminPaymentDetail.i18n || {};
    const refundFailText = i18n.refundFail || "Refund failed.";
    const isStripe = form.id === "cp-stripe-refund-form";
    const isPaypal = form.id === "cp-paypal-refund-form";
    const msgEl = isStripe ? document.getElementById("cp-stripe-refund-msg") : document.getElementById("cp-paypal-refund-msg");
    function showRefundErr(text) {
      if (msgEl && text) {
        msgEl.hidden = false;
        msgEl.className = "cp-pay-detail-refund-msg is-error";
        msgEl.textContent = text;
      } else if (text && window.mankaiPortalDialog && window.mankaiPortalDialog.alert) {
        window.mankaiPortalDialog.alert({
          title: i18n.refundTitle || "Refund",
          message: text,
          variant: "error"
        });
      }
    }
    if (isStripe && !mankaiAdminPaymentDetail.refundNonce) {
      showRefundErr(
        i18n.refundVerify || "Refresh the page and try again. The refund form could not be verified."
      );
      return;
    }
    if (isPaypal && !mankaiAdminPaymentDetail.paypalRefundNonce) {
      showRefundErr(
        i18n.refundVerify || "Refresh the page and try again. The refund form could not be verified."
      );
      return;
    }
    const pid = parseInt(
      form.getAttribute("data-cp-payment-id") || "0",
      10
    );
    var maxCents = parseInt(
      form.getAttribute("data-cp-max-cents") || "0",
      10
    );
    let minorDecimals = parseInt(
      form.getAttribute("data-cp-minor-decimals"),
      10
    );
    if (!isFinite(minorDecimals) || minorDecimals < 0 || minorDecimals > 4) {
      minorDecimals = 2;
    }
    var minorFactor = Math.pow(10, minorDecimals);
    const amtIn = isStripe ? form.querySelector("#cp-stripe-refund-amount") : null;
    const idemIn = isStripe ? form.querySelector('input[name="cp_stripe_refund_idempotency"]') : form.querySelector('input[name="cp_paypal_refund_request_id"]');
    var btn = form.querySelector(
      'button[type="submit"],input[type="submit"]'
    );
    if (!pid || !idemIn) {
      showRefundErr(
        refundFailText + " (" + (i18n.refundMissingId || "Missing payment or request id.") + ")"
      );
      return;
    }
    if (isStripe && !amtIn) {
      showRefundErr(refundFailText);
      return;
    }
    function executeRefund() {
      let cents;
      if (isPaypal) {
        cents = maxCents;
        if (!isFinite(cents) || cents < 1) {
          if (msgEl) {
            msgEl.hidden = false;
            msgEl.className = "cp-pay-detail-refund-msg is-error";
            msgEl.textContent = refundFailText;
          }
          return;
        }
      } else {
        var raw2 = parseFloat(
          String(amtIn.value).replace(",", ".")
        );
        if (!isFinite(raw2) || raw2 <= 0) {
          if (msgEl) {
            msgEl.hidden = false;
            msgEl.className = "cp-pay-detail-refund-msg is-error";
            msgEl.textContent = refundFailText;
          }
          return;
        }
        cents = Math.round(raw2 * minorFactor);
        if (cents < 1 || maxCents > 0 && cents > maxCents) {
          if (msgEl) {
            msgEl.hidden = false;
            msgEl.className = "cp-pay-detail-refund-msg is-error";
            msgEl.textContent = refundFailText;
          }
          return;
        }
      }
      if (btn) {
        btn.disabled = true;
        btn.textContent = i18n.refundWorking || "Processing\u2026";
      }
      if (msgEl) {
        msgEl.hidden = true;
      }
      const fd = new FormData();
      if (isStripe) {
        fd.append("action", "mankai_portal_stripe_admin_refund");
        fd.append("nonce", mankaiAdminPaymentDetail.refundNonce);
        fd.append("idempotency_key", idemIn.value || "");
      } else {
        fd.append("action", "mankai_portal_paypal_admin_refund");
        fd.append(
          "nonce",
          mankaiAdminPaymentDetail.paypalRefundNonce
        );
        fd.append("request_id", idemIn.value || "");
      }
      fd.append("payment_id", String(pid));
      fd.append("amount_cents", String(cents));
      fetch(mankaiAdminPaymentDetail.ajaxUrl, {
        method: "POST",
        credentials: "same-origin",
        body: fd
      }).then(function(r) {
        return r.json();
      }).then(function(resp) {
        if (resp && resp.success) {
          if (window.mankaiPortalToast) {
            window.mankaiPortalToast.show({
              variant: "destructive",
              title: i18n.refundProcessedTitle || "Refund processed",
              message: resp.data && resp.data.message ? resp.data.message : i18n.refundDone || "Refund completed successfully."
            });
          }
          loadPaymentDetail(pid);
          return;
        }
        const err = resp && resp.data && resp.data.message ? resp.data.message : refundFailText;
        if (window.mankaiPortalToast) {
          window.mankaiPortalToast.show({
            variant: "error",
            title: i18n.refundFailedTitle || "Refund failed",
            message: err,
            suggestion: i18n.refundTryAgain || "Try again or contact support."
          });
        }
        if (msgEl) {
          msgEl.hidden = false;
          msgEl.className = "cp-pay-detail-refund-msg is-error";
          msgEl.textContent = err;
        }
      }).catch(function() {
        if (window.mankaiPortalToast) {
          window.mankaiPortalToast.show({
            variant: "error",
            title: i18n.refundFailedTitle || "Refund failed",
            message: refundFailText,
            suggestion: i18n.refundOffline || "Check your connection and try again."
          });
        }
        if (msgEl) {
          msgEl.hidden = false;
          msgEl.className = "cp-pay-detail-refund-msg is-error";
          msgEl.textContent = refundFailText;
        }
      }).finally(function() {
        if (btn) {
          btn.disabled = false;
          btn.textContent = isStripe ? i18n.refundSubmit || "Refund via Stripe" : i18n.paypalRefundSubmit || "Refund via PayPal";
        }
      });
    }
    const dlg = window.mankaiPortalDialog;
    if (isStripe) {
      if (!dlg || !dlg.confirm) {
        return;
      }
      const stripeConfirmMsg = i18n.stripeRefundConfirm || "Process this refund through Stripe? This cannot be undone.";
      dlg.confirm({
        title: i18n.refundSubmit || "Refund via Stripe",
        message: stripeConfirmMsg,
        confirmLabel: i18n.refundConfirm || "Process refund",
        cancelLabel: i18n.refundCancel || "Cancel",
        danger: true
      }).then(function(ok) {
        if (ok) {
          executeRefund();
        }
      });
      return;
    }
    if (isPaypal) {
      if (!dlg || !dlg.confirm) {
        return;
      }
      const paypalConfirmMsg = i18n.paypalRefundConfirm || "Refund the full amount through PayPal? This cannot be undone.";
      dlg.confirm({
        title: i18n.paypalRefundSubmit || "Refund via PayPal",
        message: paypalConfirmMsg,
        confirmLabel: i18n.refundConfirm || "Process refund",
        cancelLabel: i18n.refundCancel || "Cancel",
        danger: true
      }).then(function(ok) {
        if (ok) {
          executeRefund();
        }
      });
      return;
    }
    executeRefund();
  });
  function tryOpenPaymentFromQuery() {
    try {
      const params = new URLSearchParams(window.location.search || "");
      const raw = params.get("cp_open_payment");
      if (!raw) {
        return;
      }
      const id = parseInt(raw, 10);
      if (!id) {
        return;
      }
      openModal(id);
      params.delete("cp_open_payment");
      const qs = params.toString();
      const path = window.location.pathname || "";
      const next = path + (qs ? "?" + qs : "") + (window.location.hash || "");
      if (window.history && window.history.replaceState) {
        window.history.replaceState({}, "", next);
      }
    } catch (e) {
    }
  }
  if (document.readyState === "loading") {
    document.addEventListener(
      "DOMContentLoaded",
      tryOpenPaymentFromQuery
    );
  } else {
    tryOpenPaymentFromQuery();
  }
})();
