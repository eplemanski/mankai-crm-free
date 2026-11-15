(function() {
  const data = window.mankaiMobileRecordPayment;
  const form = document.getElementById(data.formId);
  if (!form) {
    return;
  }
  const amount = form.querySelector('[name="amount"]');
  const error = document.getElementById("cpm-pay-amount-error");
  const btn = form.querySelector('[type="submit"]');
  function showError(text) {
    if (error) {
      error.textContent = text;
      error.hidden = !text;
    }
  }
  function money(value) {
    try {
      return new window.Intl.NumberFormat(
        document.documentElement.lang || void 0,
        { style: "currency", currency: data.currency }
      ).format(value);
    } catch {
      return value.toFixed(2) + " " + data.currency;
    }
  }
  function askFirst() {
    if (!window.mankaiPortalDialog) {
      return Promise.resolve(true);
    }
    const receipt = form.querySelector("#cpm-pay-receipt");
    return window.mankaiPortalDialog.confirm({
      title: data.i18n.confirmTitle,
      message: (data.emails && receipt && receipt.checked ? data.i18n.confirmEmail : data.i18n.confirmQuiet).replace("%1$s", () => money(parseFloat(amount.value))).replace("%2$s", () => data.session).replace("%3$s", () => data.client),
      confirmLabel: data.i18n.record
    });
  }
  amount.addEventListener("input", function() {
    showError("");
  });
  form.addEventListener("submit", function(e) {
    if (!(parseFloat(amount.value) > 0)) {
      e.preventDefault();
      showError(data.i18n.needAmount);
      amount.focus();
      return;
    }
    showError("");
    if ("asked" !== form.getAttribute("data-cpm-pay")) {
      e.preventDefault();
      askFirst().then(function(ok) {
        if (ok) {
          form.setAttribute("data-cpm-pay", "asked");
          form.requestSubmit();
        }
      });
      return;
    }
    form.removeAttribute("data-cpm-pay");
    if (btn) {
      window.setTimeout(function() {
        btn.disabled = true;
      }, 0);
      (btn.querySelector(".cpm-action__label") || btn).textContent = data.i18n.saving;
    }
  });
})();
