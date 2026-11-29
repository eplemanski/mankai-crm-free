(function() {
  const overlay = document.getElementById("cp-qc-expense-overlay");
  if (!overlay) {
    return;
  }
  const form = document.getElementById("cp-qc-expense-form");
  const errEl = document.getElementById("cp-qc-expense-error");
  const submitBtn = document.getElementById("cp-qc-expense-submit");
  const ajaxUrl = window.mankaiQcExpense.ajaxUrl;
  const nonce = window.mankaiQcExpense.nonce;
  const today = window.mankaiQcExpense.today;
  const hasAccounts = window.mankaiQcExpense.hasAccounts;
  const i18n = window.mankaiQcExpense.i18n;
  function toast(variant, title, message) {
    if (window.mankaiPortalToast) {
      window.mankaiPortalToast.show({
        variant,
        title,
        message
      });
    }
  }
  function showErr(msg) {
    if (errEl) {
      errEl.textContent = msg;
      errEl.hidden = false;
    }
  }
  function clearErr() {
    if (errEl) {
      errEl.hidden = true;
      errEl.textContent = "";
    }
  }
  function openModal() {
    clearErr();
    if (form) {
      form.reset();
      const d = document.getElementById("cp-qc-expense-date");
      if (d) {
        d.value = today;
      }
    }
    overlay.classList.add("is-open");
    overlay.setAttribute("aria-hidden", "false");
    document.body.style.overflow = "hidden";
    if (!hasAccounts) {
      showErr(i18n.noAccounts);
    }
    const first = document.getElementById("cp-qc-expense-account");
    if (first) {
      setTimeout(function() {
        first.focus();
      }, 50);
    }
  }
  function closeModal() {
    overlay.classList.remove("is-open");
    overlay.setAttribute("aria-hidden", "true");
    document.body.style.overflow = "";
  }
  document.addEventListener("click", function(e) {
    const trigger = e.target.closest ? e.target.closest("[data-cp-open-quick-expense]") : null;
    if (!trigger || !overlay.isConnected) {
      return;
    }
    e.preventDefault();
    openModal();
  });
  overlay.addEventListener("click", function(e) {
    if (e.target === overlay || e.target.closest && e.target.closest("[data-cp-qc-close]")) {
      e.preventDefault();
      closeModal();
    }
  });
  document.addEventListener("keydown", function(e) {
    if (e.key === "Escape" && overlay.classList.contains("is-open")) {
      closeModal();
    }
  });
  if (submitBtn) {
    submitBtn.addEventListener("click", function() {
      clearErr();
      const acc = document.getElementById("cp-qc-expense-account");
      if (!acc || !acc.value) {
        showErr(i18n.needAccount);
        return;
      }
      const amt = document.getElementById("cp-qc-expense-amount");
      if (!amt || !amt.value || parseFloat(amt.value) <= 0) {
        showErr(i18n.needAmount);
        return;
      }
      submitBtn.disabled = true;
      const fd = new FormData(form);
      fd.append("action", "mankai_portal_quick_save_expense");
      fd.append("nonce", nonce);
      fetch(ajaxUrl, {
        method: "POST",
        body: fd,
        credentials: "same-origin"
      }).then(function(r) {
        return r.json();
      }).then(function(d) {
        submitBtn.disabled = false;
        if (d && d.success) {
          toast(
            "success",
            i18n.titleDone,
            d.data && d.data.message ? d.data.message : i18n.added
          );
          closeModal();
          document.dispatchEvent(
            new CustomEvent("cp:expense-created", {
              detail: d.data || {}
            })
          );
          return;
        }
        const msg = d && d.data && d.data.message ? d.data.message : i18n.requestFailed;
        toast("error", i18n.titleError, msg);
        showErr(msg);
      }).catch(function() {
        submitBtn.disabled = false;
        toast("error", i18n.titleError, i18n.requestFailed);
        showErr(i18n.requestFailed);
      });
    });
  }
})();
