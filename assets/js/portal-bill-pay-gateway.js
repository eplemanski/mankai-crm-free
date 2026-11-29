(function() {
  function show(el) {
    el.hidden = false;
    el.style.display = "block";
  }
  function hide(el) {
    el.hidden = true;
    el.style.display = "none";
  }
  function decimalsFor(form, D) {
    const n = parseInt(form.getAttribute("data-cp-minor-decimals"), 10);
    return !isFinite(n) || n < 0 || n > 4 ? D.minorDecimalsDefault : n;
  }
  function requestCheckout(f, D) {
    const i18n = D.i18n || {};
    function failed(text) {
      f.payBtn.disabled = false;
      f.payBtn.textContent = D.btnLabel;
      if (f.msgEl) {
        f.msgEl.className = "cp-bp-msg cp-bp-msg--err";
        f.msgEl.textContent = text;
        show(f.msgEl);
      }
    }
    const fd = new FormData();
    fd.append("action", D.ajaxAction);
    fd.append("_nonce", D.nonce);
    fd.append("project_id", f.projectId);
    fd.append("amount", f.getAmount().toFixed(f.minorDecimals));
    f.form.querySelectorAll("[data-cp-bp-extra]").forEach(function(el) {
      fd.append(el.getAttribute("data-cp-bp-extra"), el.value);
    });
    const xhr = new XMLHttpRequest();
    xhr.open("POST", D.ajaxUrl, true);
    xhr.withCredentials = true;
    xhr.onload = function() {
      let d;
      try {
        d = JSON.parse(xhr.responseText);
      } catch {
        f.payBtn.disabled = false;
        f.payBtn.textContent = D.btnLabel;
        return;
      }
      if (d.success && d.data && d.data[D.redirectKey]) {
        window.location.href = d.data[D.redirectKey];
        return;
      }
      let text = i18n.couldNotCreate;
      if (d.data && typeof d.data === "string") {
        text = d.data;
      } else if (d.data && d.data.message) {
        text = d.data.message;
      }
      failed(text);
    };
    xhr.onerror = function() {
      failed(i18n.network);
    };
    xhr.send(fd);
  }
  function bindPayForm(form, D) {
    const amountInput = form.querySelector("[data-cp-bp-amount]");
    const payBtn = form.querySelector("[data-cp-bp-pay]");
    if (!payBtn || !amountInput) {
      return;
    }
    const i18n = D.i18n || {};
    const minorDecimals = decimalsFor(form, D);
    const minorFactor = Math.pow(10, minorDecimals);
    const minVal = parseFloat(form.getAttribute("data-min"));
    const maxVal = parseFloat(form.getAttribute("data-max"));
    const errorEl = form.querySelector("[data-cp-bp-error]");
    const f = {
      form,
      payBtn,
      minorDecimals,
      projectId: form.getAttribute("data-project-id"),
      msgEl: form.querySelector("[data-cp-bp-msg]"),
      getAmount() {
        const v = parseFloat(
          String(amountInput.value).replace(/[^0-9.]/g, "")
        );
        return isNaN(v) ? 0 : Math.round(v * minorFactor) / minorFactor;
      }
    };
    function refuse(template, bound) {
      if (errorEl) {
        errorEl.textContent = template.replace(
          "%s",
          D.currSym + bound.toFixed(minorDecimals)
        );
        show(errorEl);
      }
      return false;
    }
    function validate() {
      const a = f.getAmount();
      if (errorEl) {
        hide(errorEl);
      }
      if (a < minVal) {
        return refuse(i18n.minimum, minVal);
      }
      if (a > maxVal) {
        return refuse(i18n.maximum, maxVal);
      }
      return true;
    }
    amountInput.addEventListener("input", validate);
    payBtn.addEventListener("click", function() {
      if (!validate()) {
        return;
      }
      payBtn.disabled = true;
      payBtn.textContent = D.redirectMsg;
      if (f.msgEl) {
        f.msgEl.className = "cp-bp-msg";
        hide(f.msgEl);
      }
      requestCheckout(f, D);
    });
  }
  document.addEventListener("DOMContentLoaded", function() {
    const D = window.mankaiBillPayGateway;
    if (!D) {
      return;
    }
    document.querySelectorAll("[data-cp-bp-form]").forEach(function(form) {
      bindPayForm(form, D);
    });
  });
})();
