(function() {
  if (window.mankaiSessionPaymentPanelReady) {
    return;
  }
  window.mankaiSessionPaymentPanelReady = true;
  document.addEventListener("change", (event) => {
    const radio = event.target;
    if (!(radio instanceof HTMLInputElement) || "payment_category" !== radio.name || !radio.closest("form[data-cp-session-pay]")) {
      return;
    }
    const left = radio.getAttribute("data-cp-left") || "";
    const amount = radio.form.querySelector('input[name="amount"]');
    if (amount && "" !== left) {
      amount.value = left;
    }
  });
  document.addEventListener("submit", (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.hasAttribute("data-cp-session-pay")) {
      return;
    }
    const button = form.querySelector('button[type="submit"]');
    if (button) {
      button.disabled = true;
      button.textContent = button.getAttribute("data-cp-busy-label") || button.textContent;
    }
  });
})();
