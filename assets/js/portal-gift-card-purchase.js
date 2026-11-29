(function() {
  const AJAX = window.mankaiGcPurchase.ajaxUrl;
  const NONCE = window.mankaiGcPurchase.nonce;
  const L = window.mankaiGcPurchase.i18n || {};
  const amountInput = document.getElementById("cp-gc-amount");
  const presets = document.querySelectorAll(".cp-gc-preset");
  const msgEl = document.getElementById("cp-gc-msg");
  const formBody = document.getElementById("cp-gc-form-body");
  const doneEl = document.getElementById("cp-gc-done");
  function clearPresets() {
    for (let j = 0; j < presets.length; j++) {
      presets[j].classList.remove("is-active");
    }
  }
  presets.forEach(function(btn) {
    btn.onclick = function() {
      clearPresets();
      btn.classList.add("is-active");
      amountInput.value = btn.getAttribute("data-val");
    };
  });
  amountInput.addEventListener("input", clearPresets);
  function getAmount() {
    return Math.round(parseFloat(amountInput.value || 0) * 100) / 100;
  }
  function fieldValue(id) {
    return (document.getElementById(id).value || "").trim();
  }
  function hideMsg() {
    msgEl.setAttribute("hidden", "");
    msgEl.className = "cp-gc-msg";
    msgEl.textContent = "";
  }
  function showMsg(text, ok) {
    msgEl.className = "cp-gc-msg " + (ok ? "cp-gc-msg--ok" : "cp-gc-msg--err");
    msgEl.textContent = text;
    msgEl.removeAttribute("hidden");
  }
  function validate() {
    const a = getAmount();
    if (a < 10 || a > 5e3) {
      showMsg(
        L.amountRange || "Amount must be between $10 and $5,000.",
        false
      );
      return false;
    }
    const email = fieldValue("cp-gc-recipient");
    if (!email || email.indexOf("@") < 1) {
      showMsg(
        L.recipientEmail || "Please enter a valid recipient email.",
        false
      );
      return false;
    }
    hideMsg();
    return true;
  }
  function purchaseBody(action) {
    const body = new FormData();
    body.append("action", action);
    body.append("nonce", NONCE);
    body.append("amount", getAmount().toFixed(2));
    body.append("recipient_email", fieldValue("cp-gc-recipient"));
    body.append("buyer_name", fieldValue("cp-gc-buyer"));
    body.append("gift_message", fieldValue("cp-gc-message"));
    return body;
  }
  function post(body) {
    return fetch(AJAX, {
      method: "POST",
      body,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json();
    });
  }
  function startStripeCheckout(stripeBtn) {
    if (!validate()) {
      return;
    }
    stripeBtn.disabled = true;
    const body = purchaseBody("mankai_gc_stripe_checkout");
    body.append(
      "return_url",
      window.location.href.split("#")[0].split("?")[0]
    );
    post(body).then(function(resp) {
      if (resp.success && resp.data && resp.data.checkout_url) {
        window.location.href = resp.data.checkout_url;
      } else {
        stripeBtn.disabled = false;
        showMsg(
          resp.data && resp.data.message || L.checkoutFailed || "Could not start checkout.",
          false
        );
      }
    }).catch(function() {
      stripeBtn.disabled = false;
      showMsg(L.network || "Network error.", false);
    });
  }
  function createPayPalOrder() {
    if (!validate()) {
      return Promise.reject();
    }
    return post(purchaseBody("mankai_gc_pp_create_order")).then(
      function(resp) {
        if (resp && resp.success && resp.data && resp.data.order_id) {
          return resp.data.order_id;
        }
        showMsg(
          resp && resp.data && resp.data.message || L.checkoutFailed || "Could not start checkout.",
          false
        );
        return Promise.reject();
      }
    );
  }
  function completePayPalPurchase(data) {
    const body = purchaseBody("mankai_gc_purchase");
    body.append("txn_id", data.orderID);
    body.append("txn_status", "pending_capture");
    return post(body).then(function(resp) {
      if (resp.success) {
        formBody.setAttribute("hidden", "");
        doneEl.removeAttribute("hidden");
        document.getElementById(
          "cp-gc-code-display"
        ).textContent = resp.data.code;
      } else {
        showMsg(
          resp.data.message || L.wrong || "Something went wrong.",
          false
        );
      }
    }).catch(function() {
      showMsg(L.network || "Network error.", false);
    });
  }
  if (window.mankaiGcPurchase.stripe) {
    const stripeBtn = document.getElementById("cp-gc-stripe-btn");
    if (stripeBtn) {
      stripeBtn.addEventListener("click", function() {
        startStripeCheckout(stripeBtn);
      });
    }
  }
  if (window.mankaiGcPurchase.paypal) {
    const ppWait = setInterval(function() {
      const payPal = window.mankaiGcPayPal;
      if (typeof payPal === "undefined" || !payPal.Buttons) {
        return;
      }
      clearInterval(ppWait);
      payPal.Buttons({
        style: {
          layout: "vertical",
          color: "gold",
          shape: "rect",
          label: "pay"
        },
        createOrder: createPayPalOrder,
        onApprove: completePayPalPurchase,
        onError() {
          showMsg(
            L.payFailed || "Payment failed. Please try again.",
            false
          );
        },
        onCancel() {
          showMsg(
            L.payCancelled || "Payment cancelled.",
            false
          );
        }
      }).render("#cp-gc-paypal");
    }, 200);
  }
})();
