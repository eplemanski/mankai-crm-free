(function() {
  const overlay = document.getElementById("cp-qc-payment-overlay");
  if (!overlay || window.mankaiQcPaymentReady) {
    return;
  }
  window.mankaiQcPaymentReady = true;
  const form = document.getElementById("cp-qc-payment-form");
  const errEl = document.getElementById("cp-qc-payment-error");
  const submitBtn = document.getElementById("cp-qc-payment-submit");
  const entityInput = document.getElementById("cp-qc-payment-entity");
  const forTitle = document.getElementById("cp-qc-payment-for-title");
  const forSub = document.getElementById("cp-qc-payment-for-sub");
  const changeBtn = document.getElementById("cp-qc-payment-change");
  const fillBtn = document.getElementById("cp-qc-payment-fill");
  const amountInput = document.getElementById("cp-qc-payment-amount");
  const receiptWrap = document.getElementById("cp-qc-payment-receipt");
  const receiptText = document.getElementById("cp-qc-payment-receipt-text");
  const ajaxUrl = window.mankaiQcPayment.ajaxUrl;
  const nonce = window.mankaiQcPayment.nonce;
  const lookupNonce = window.mankaiQcPayment.lookupNonce;
  const today = window.mankaiQcPayment.today;
  const i18n = window.mankaiQcPayment.i18n;
  let current = null;
  let opens = 0;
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
  function setEntity(item, fromChooser) {
    current = item;
    entityInput.value = item ? String(item.id) : "";
    forTitle.textContent = item ? item.title : i18n.loadingItem;
    forSub.textContent = item ? [item.sub, item.owed].filter(Boolean).join(" \xB7 ") : "";
    changeBtn.hidden = !(item && fromChooser && item.client);
    fillBtn.hidden = !(item && Number(item.owedRaw) > 0);
    submitBtn.disabled = !item;
    setReceipt(item ? String(item.receiptTo || "") : "");
  }
  function setReceipt(name) {
    if (!receiptWrap) {
      return;
    }
    receiptWrap.hidden = "" === name;
    receiptWrap.querySelectorAll("input").forEach(function(input) {
      input.disabled = "" === name;
    });
    receiptText.textContent = name ? String(i18n.receiptTo || "").replace("%s", name) : "";
  }
  function openOverlay() {
    clearErr();
    form.reset();
    document.getElementById("cp-qc-payment-date").value = today;
    overlay.classList.add("is-open");
    overlay.setAttribute("aria-hidden", "false");
    document.body.style.overflow = "hidden";
    document.querySelectorAll("details.cp-ws-menupop[open]").forEach(function(menu) {
      menu.removeAttribute("open");
    });
  }
  function focusAmount() {
    window.setTimeout(function() {
      amountInput.focus();
    }, 50);
  }
  function closeModal() {
    opens++;
    overlay.classList.remove("is-open");
    overlay.setAttribute("aria-hidden", "true");
    document.body.style.overflow = "";
  }
  function openFor(item, fromChooser) {
    opens++;
    openOverlay();
    setEntity(item, fromChooser);
    focusAmount();
  }
  function openForId(id) {
    const mine = ++opens;
    openOverlay();
    setEntity(null, false);
    const fd = new FormData();
    fd.append("action", "mankai_portal_payment_chooser_item");
    fd.append("nonce", lookupNonce);
    fd.append("id", id);
    fetch(ajaxUrl, {
      method: "POST",
      body: fd,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json();
    }).then(function(d) {
      if (mine !== opens) {
        return;
      }
      if (!(d && d.success && d.data && d.data.item)) {
        throw new Error("lookup");
      }
      const it = d.data.item;
      setEntity(
        {
          id: it.id,
          title: it.title,
          sub: it.sub,
          owed: it.owed,
          owedRaw: it.owed_raw,
          client: 0,
          receiptTo: it.receipt_to || ""
        },
        false
      );
      focusAmount();
    }).catch(function() {
      if (mine === opens) {
        forTitle.textContent = "";
        showErr(i18n.loadFailed);
      }
    });
  }
  function reloadRecords(clamped) {
    const url = new URL(window.location.href);
    url.searchParams.delete("cp_new");
    url.searchParams.delete("cp_from");
    url.searchParams.set(
      "cp_native_notice",
      clamped ? "payment_added_amount_clamped" : "payment_added"
    );
    window.location.assign(url.toString());
  }
  document.addEventListener("click", function(e) {
    const trigger = e.target.closest ? e.target.closest("[data-cp-open-quick-payment]") : null;
    const id = trigger ? trigger.getAttribute("data-cp-ws-payment-prefill") : "";
    if (!id) {
      return;
    }
    e.preventDefault();
    openForId(id);
  });
  document.addEventListener("cp:record-payment-for", function(e) {
    const d = e && e.detail || {};
    if (d.id) {
      openFor(d, true);
    }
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
  form.addEventListener("keydown", function(e) {
    if (e.key === "Enter" && e.target.tagName === "INPUT") {
      e.preventDefault();
      submitBtn.click();
    }
  });
  fillBtn.addEventListener("click", function() {
    if (current) {
      amountInput.value = current.owedRaw;
      amountInput.focus();
      amountInput.select();
    }
  });
  changeBtn.addEventListener("click", function() {
    const client = current ? current.client : 0;
    closeModal();
    document.dispatchEvent(
      new CustomEvent("cp:payment-chooser-reopen", {
        detail: { client }
      })
    );
  });
  submitBtn.addEventListener("click", function() {
    clearErr();
    if (!entityInput.value) {
      showErr(i18n.needEntity);
      return;
    }
    if (!amountInput.value || parseFloat(amountInput.value) <= 0) {
      showErr(i18n.needAmount);
      return;
    }
    submitBtn.disabled = true;
    const fd = new FormData(form);
    const handOff = new CustomEvent("cp:record-payment-save", {
      cancelable: true,
      detail: {
        fields: Object.fromEntries(fd.entries()),
        button: submitBtn,
        done: finish
      }
    });
    if (!document.dispatchEvent(handOff)) {
      return;
    }
    fd.append("action", "mankai_portal_quick_save_payment");
    fd.append("nonce", nonce);
    fetch(ajaxUrl, {
      method: "POST",
      body: fd,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json();
    }).then(finish).catch(function() {
      submitBtn.disabled = false;
      toast("error", i18n.titleError, i18n.requestFailed);
      showErr(i18n.requestFailed);
    });
  });
  function finish(d) {
    submitBtn.disabled = false;
    if (d && d.success) {
      closeModal();
      if (d.stay) {
        return;
      }
      if (document.body.classList.contains(
        "cp-admin-portal--payment-records"
      )) {
        reloadRecords(!!(d.data && d.data.clamped));
        return;
      }
      toast(
        "success",
        i18n.titleDone,
        d.data && d.data.message ? d.data.message : i18n.recorded
      );
      document.dispatchEvent(
        new CustomEvent("cp:payment-created", {
          detail: d.data || {}
        })
      );
      return;
    }
    const msg = d && d.data && d.data.message ? d.data.message : i18n.requestFailed;
    toast("error", i18n.titleError, msg);
    showErr(msg);
  }
})();
