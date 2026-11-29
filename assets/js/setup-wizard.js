(function() {
  const data = window.mankaiSetupWizard;
  const root = document.getElementById("cp-setup");
  const form = document.getElementById("cp-setup-form");
  if (!data || !root || !form) {
    return;
  }
  const i18n = data.i18n || {};
  const isRerun = "1" === data.isRerun;
  const byId = (id) => document.getElementById(id);
  const val = (id) => byId(id) ? (byId(id).value || "").trim() : "";
  const checked = (name) => {
    const el = form.querySelector('input[name="' + name + '"]:checked');
    return el ? el.value : "";
  };
  function format(str, ...args) {
    let next = 0;
    return String(str || "").replace(
      /%(\d+)\$[sd]|%[sd]/g,
      function(match, pos) {
        const index = pos ? parseInt(pos, 10) - 1 : next++;
        return String(args[index]);
      }
    );
  }
  const panels = Array.from(form.querySelectorAll(".cp-setup__panel"));
  const keys = panels.map((p) => p.getAttribute("data-step"));
  const items = Array.from(root.querySelectorAll(".cp-setup__step"));
  const bars = Array.from(
    form.querySelectorAll(".cp-setup__progress-bar")
  );
  const scroller = byId("cp-setup-scroll");
  const count = byId("cp-setup-count");
  const backBtn = byId("cp-setup-back");
  const nextBtn = byId("cp-setup-next");
  const finishBtn = byId("cp-setup-finish");
  const saveState = byId("cp-setup-save-state");
  const nextLabel = nextBtn.querySelector(".cp-setup__btn-label");
  const firstLabel = nextLabel.textContent;
  const completed = /* @__PURE__ */ new Set();
  let current = 0;
  let maxVisited = 0;
  let dirty = false;
  let submitting = false;
  let saveTimer = null;
  function setSaveState(text, modifier) {
    saveState.textContent = text;
    saveState.className = "cp-setup__save-state" + (modifier ? " " + modifier : "");
  }
  function autosave() {
    const fd = new FormData(form);
    fd.set("action", "mankai_portal_wizard_save_step");
    fd.set("step_nonce", data.stepNonce);
    setSaveState(i18n.saving, "is-saving");
    return fetch(data.ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      body: fd
    }).then((r) => r.json()).then(function(d) {
      if (!d || !d.success) {
        setSaveState(i18n.saveFailed, "is-error");
        return;
      }
      dirty = false;
      syncGuard();
      setSaveState(i18n.saved, "is-saved");
      clearTimeout(saveTimer);
      saveTimer = setTimeout(() => setSaveState("", ""), 2600);
    }).catch(() => setSaveState(i18n.saveFailed, "is-error"));
  }
  const guardApi = window.mankaiPortalUnsavedGuard;
  const guard = guardApi && typeof guardApi.init === "function" ? guardApi.init({
    root,
    exitSelector: "",
    saveSelector: "",
    guardLinks: true,
    title: i18n.leaveTitle,
    message: i18n.leaveMsg,
    confirmLabel: i18n.leaveConfirm,
    cancelLabel: i18n.leaveCancel
  }) : null;
  function syncGuard() {
    if (!guard) {
      return;
    }
    if (submitting) {
      guard.disable();
    } else if (dirty) {
      guard.markDirty();
    } else {
      guard.markClean();
    }
  }
  function markDirty() {
    dirty = true;
    syncGuard();
  }
  form.addEventListener("input", markDirty);
  form.addEventListener("change", markDirty);
  if (!guard) {
    window.addEventListener("beforeunload", function(e) {
      if (dirty && !submitting) {
        e.preventDefault();
        e.returnValue = "";
      }
    });
  }
  function show(index, focus) {
    const i = Math.max(0, Math.min(keys.length - 1, index));
    const last = i === keys.length - 1;
    maxVisited = Math.max(maxVisited, i);
    panels.forEach((p, n) => {
      p.hidden = n !== i;
    });
    items.forEach(function(li, n) {
      const btn = li.querySelector("button");
      li.classList.toggle("is-current", n === i);
      li.classList.toggle("is-done", n !== i && completed.has(n));
      btn.disabled = !isRerun && n > maxVisited;
      if (n === i) {
        btn.setAttribute("aria-current", "step");
      } else {
        btn.removeAttribute("aria-current");
      }
    });
    bars.forEach((b, n) => b.classList.toggle("is-done", n <= i));
    backBtn.hidden = 0 === i;
    nextBtn.hidden = last;
    finishBtn.hidden = !last;
    nextLabel.textContent = 0 === i ? firstLabel : i18n.continue;
    count.textContent = format(i18n.stepCount, i + 1, keys.length);
    if ("finish" === keys[i]) {
      fillReview();
    }
    current = i;
    scroller.scrollTop = 0;
    if (window.matchMedia("(max-width: 782px)").matches) {
      root.scrollIntoView({ block: "start" });
    }
    if (focus) {
      const heading = byId("cp-setup-title-" + keys[i]);
      if (heading) {
        heading.focus({ preventScroll: true });
      }
    }
  }
  function go(index) {
    if (index === current || index < 0 || index >= keys.length) {
      return;
    }
    completed.add(current);
    if (dirty || index > current) {
      autosave();
    }
    show(index, true);
  }
  nextBtn.addEventListener("click", () => go(current + 1));
  backBtn.addEventListener("click", () => go(current - 1));
  root.addEventListener("click", function(e) {
    const target = e.target.closest("[data-goto]");
    if (target && !target.disabled) {
      go(keys.indexOf(target.getAttribute("data-goto")));
    }
  });
  form.addEventListener("keydown", function(e) {
    if ("Enter" === e.key && "INPUT" === e.target.tagName) {
      e.preventDefault();
      go(current + 1);
    }
  });
  form.addEventListener("submit", function() {
    submitting = true;
    dirty = false;
    syncGuard();
    finishBtn.disabled = true;
    finishBtn.querySelector(".cp-setup__btn-label").textContent = i18n.finishing;
  });
  const testBtn = byId("cp-setup-test-email");
  const testResult = byId("cp-setup-test-email-result");
  function testMessage(text, ok, withLink) {
    testResult.hidden = false;
    testResult.className = "cp-setup__note " + (ok ? "cp-setup__note--ok" : "cp-setup__note--warn");
    testResult.textContent = text + " ";
    if (withLink && data.emailDeliveryUrl) {
      const link = document.createElement("a");
      link.href = data.emailDeliveryUrl;
      link.textContent = i18n.emailSettings;
      testResult.appendChild(link);
    }
  }
  if (testBtn) {
    testBtn.addEventListener("click", function() {
      const fd = new FormData();
      fd.set("action", "mankai_portal_wizard_test_email");
      fd.set("nonce", data.testNonce);
      fd.set("email", val("cp-setup-studio-email"));
      fd.set("studio", val("cp-setup-studio-name"));
      testBtn.disabled = true;
      testBtn.textContent = i18n.sending;
      fetch(data.ajaxUrl, {
        method: "POST",
        credentials: "same-origin",
        body: fd
      }).then((r) => r.json()).then(function(d) {
        const msg = d && d.data && d.data.message;
        if (d && d.success) {
          testMessage(msg, true, false);
        } else {
          testMessage(msg || i18n.testFailed, false, true);
        }
      }).catch(() => testMessage(i18n.testFailed, false, true)).finally(function() {
        testBtn.disabled = false;
        testBtn.textContent = i18n.sendTest;
      });
    });
  }
  const galleries = form.querySelector('[data-cp-module="galleries"]');
  const print = form.querySelector('[data-cp-module="print"]');
  if (galleries && print) {
    galleries.addEventListener("change", function() {
      if (!galleries.checked) {
        print.checked = false;
      }
    });
    print.addEventListener("change", function() {
      if (print.checked) {
        galleries.checked = true;
      }
    });
  }
  function fileName(url) {
    try {
      return decodeURIComponent(
        new URL(url, window.location.href).pathname.split("/").pop()
      );
    } catch {
      return url;
    }
  }
  function setLogo(id, url) {
    const slot = form.querySelector('[data-logo-slot="' + id + '"]');
    if (!slot) {
      return;
    }
    const img = slot.querySelector("img");
    const name = slot.querySelector(".cp-setup__upload-name");
    byId(id).value = url;
    img.src = url;
    img.hidden = !url;
    name.textContent = url ? fileName(url) : name.getAttribute("data-empty");
    slot.querySelector("[data-logo-pick]").textContent = url ? i18n.replace : i18n.upload;
    slot.querySelector("[data-logo-clear]").hidden = !url;
    markDirty();
  }
  form.addEventListener("click", function(e) {
    const pick = e.target.closest("[data-logo-pick]");
    const clear = e.target.closest("[data-logo-clear]");
    if (clear) {
      setLogo(clear.getAttribute("data-logo-clear"), "");
    }
    if (!pick || typeof wp === "undefined" || !wp.media) {
      return;
    }
    const frame = wp.media({
      title: i18n.chooseLogo,
      button: { text: i18n.useLogo },
      library: { type: "image" },
      multiple: false
    });
    frame.on("select", function() {
      const att = frame.state().get("selection").first().toJSON();
      if (att && att.url) {
        setLogo(pick.getAttribute("data-logo-pick"), att.url);
      }
    });
    frame.open();
  });
  const currencySel = byId("cp-setup-currency");
  const taxFields = byId("cp-setup-tax-fields");
  const taxLabel = byId("cp-setup-tax-label");
  const taxOn = () => "yes" === checked("cp_setup_tax_enabled");
  const taxRate = () => parseFloat(val("cp-setup-tax-rate")) || 0;
  const days = () => Math.max(0, parseInt(val("cp-setup-balance-days"), 10) || 0);
  const currency = () => currencySel ? currencySel.value : "USD";
  function money(n) {
    try {
      return new Intl.NumberFormat(void 0, {
        style: "currency",
        currency: currency()
      }).format(n);
    } catch {
      return currency() + " " + n.toFixed(2);
    }
  }
  function renderExample() {
    const base = 1e3;
    const rate = taxOn() ? taxRate() : 0;
    const tax = base * (rate / 100);
    const example = form.querySelector('[data-preview="example"]');
    taxFields.hidden = !taxOn();
    if (example) {
      const line = rate > 0 ? format(
        i18n.exampleTax,
        money(base),
        val("cp-setup-tax-label"),
        rate + "%",
        money(tax),
        money(base + tax)
      ) : format(i18n.exampleNoTax, money(base));
      const due = days() > 0 ? format(i18n.balanceDue, days()) : i18n.balanceDueDay;
      example.textContent = line + " " + due;
    }
    form.querySelectorAll("[data-tax-label]").forEach(function(chip) {
      chip.setAttribute(
        "aria-pressed",
        chip.getAttribute("data-tax-label") === val("cp-setup-tax-label") ? "true" : "false"
      );
    });
    checkPaypalCurrency();
  }
  form.addEventListener("click", function(e) {
    const chip = e.target.closest("[data-tax-label]");
    if (chip && taxLabel) {
      taxLabel.value = chip.getAttribute("data-tax-label");
      taxLabel.dispatchEvent(new Event("input", { bubbles: true }));
    }
  });
  ["input", "change"].forEach(
    (type) => form.addEventListener(type, renderExample)
  );
  function checkPaypalCurrency() {
    const note = byId("cp-setup-paypal-currency");
    if (!note) {
      return;
    }
    const list = Array.isArray(data.paypalCurrencies) ? data.paypalCurrencies : [];
    const blocked = "paypal" === checked("cp_setup_payment_gateway") && list.length > 0 && -1 === list.indexOf(currency());
    note.hidden = !blocked;
    note.textContent = blocked ? format(i18n.paypalCurrency, currency()) : "";
  }
  function renderGateway() {
    const choice = checked("cp_setup_payment_gateway") || "skip";
    form.querySelectorAll("[data-gateway-fields]").forEach(
      function(el) {
        el.hidden = el.getAttribute("data-gateway-fields") !== choice;
      }
    );
    checkPaypalCurrency();
  }
  form.querySelectorAll('input[name="cp_setup_payment_gateway"]').forEach(
    (r) => r.addEventListener("change", renderGateway)
  );
  form.addEventListener("click", function(e) {
    const btn = e.target.closest("button[data-toggle]");
    const input = btn ? byId(btn.getAttribute("data-toggle")) : null;
    if (!input) {
      return;
    }
    const reveal = "password" === input.type;
    input.type = reveal ? "text" : "password";
    btn.textContent = reveal ? i18n.hide : i18n.show;
    btn.setAttribute("aria-pressed", reveal ? "true" : "false");
  });
  function renderChat() {
    const on = "on" === checked("cp_setup_chat");
    const fields = form.querySelector("[data-chat-fields]");
    const skip = form.querySelector("[data-chat-skip]");
    if (fields) {
      fields.hidden = !on;
    }
    if (skip) {
      skip.hidden = on;
    }
  }
  form.querySelectorAll('input[name="cp_setup_chat"]').forEach(
    (r) => r.addEventListener("change", renderChat)
  );
  const chatName = byId("cp-setup-chat-name");
  const studioName = byId("cp-setup-studio-name");
  if (chatName && studioName) {
    studioName.addEventListener("input", function() {
      const name = studioName.value.trim();
      if (name) {
        chatName.placeholder = format(i18n.chatDefault, name);
      }
    });
  }
  function chatSummary() {
    if ("on" !== checked("cp_setup_chat")) {
      return i18n.chatSkip;
    }
    const voice = form.querySelector(
      'input[name="cp_setup_chat_preset"]:checked'
    );
    const card = voice ? voice.closest(".cp-setup__voice") : null;
    const voiceName = card ? card.querySelector(".cp-setup__voice-name").textContent : i18n.chatKeepVoice;
    return [
      i18n.chatOn,
      chatName.value.trim() || chatName.placeholder,
      voiceName
    ].join(" \xB7 ");
  }
  const addonSlots = Array.from(form.querySelectorAll("[data-addon]"));
  let addonCheck = null;
  function refreshAddons() {
    if (!addonSlots.length || addonCheck) {
      return;
    }
    const fd = new FormData();
    fd.set("action", "mankai_portal_wizard_addons");
    fd.set("nonce", data.addonsNonce);
    addonCheck = fetch(data.ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      body: fd
    }).then((r) => r.json()).then(function(d) {
      const fresh = d && d.success && d.data ? d.data.addons : null;
      addonSlots.forEach(function(slot) {
        const id = slot.getAttribute("data-addon");
        const card = fresh ? fresh[id] : "";
        if (card && card !== slot.innerHTML) {
          slot.innerHTML = card;
        }
      });
    }).catch(() => {
    }).finally(function() {
      addonCheck = null;
    });
  }
  window.addEventListener("focus", refreshAddons);
  document.addEventListener("visibilitychange", function() {
    if (!document.hidden) {
      refreshAddons();
    }
  });
  function setReview(key, text) {
    const el = form.querySelector('[data-review="' + key + '"]');
    if (el) {
      el.textContent = text;
    }
  }
  function hasKey(textId, secretId) {
    const secret = byId(secretId);
    const secretOk = !secret || "" !== secret.value.trim() || "1" === secret.getAttribute("data-secret-saved");
    return "" !== val(textId) && secretOk;
  }
  function paymentsSummary() {
    const choice = checked("cp_setup_payment_gateway") || "skip";
    if ("stripe" === choice) {
      const live = "live" === checked("cp_setup_stripe_mode");
      return (live ? i18n.stripeLive : i18n.stripeTest) + (hasKey("cp-setup-stripe-pk", "cp-setup-stripe-sk") ? "" : ", " + i18n.keysMissing);
    }
    if ("paypal" === choice) {
      const live = "live" === checked("cp_setup_paypal_mode");
      return (live ? i18n.paypalLive : i18n.paypalSandbox) + (hasKey("cp-setup-paypal-client", "cp-setup-paypal-secret") ? "" : ", " + i18n.keysMissing);
    }
    return i18n.notConnected;
  }
  function fillReview() {
    const tz = byId("cp-setup-timezone");
    const tzText = tz && tz.value && tz.selectedIndex >= 0 ? tz.options[tz.selectedIndex].text : "";
    setReview(
      "studio",
      [
        val("cp-setup-studio-name"),
        val("cp-setup-studio-email"),
        tzText
      ].filter(Boolean).join(" \xB7 ")
    );
    let logo = i18n.noLogo;
    if (val("cp-setup-logo") || val("cp-setup-logo-light")) {
      logo = val("cp-setup-logo-light") ? i18n.darkLogoAdded : i18n.logoAdded;
    }
    setReview("brand", logo);
    const tax = taxOn() && taxRate() > 0 ? val("cp-setup-tax-label") + " " + taxRate() + "%" : i18n.noTax;
    setReview(
      "money",
      [currency(), tax, format(i18n.dueSummary, days())].join(" \xB7 ")
    );
    setReview("payments", paymentsSummary());
    if (chatName) {
      setReview("chat", chatSummary());
    }
  }
  function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) {
      return navigator.clipboard.writeText(text);
    }
    const area = document.createElement("textarea");
    area.value = text;
    area.setAttribute("readonly", "");
    area.style.position = "fixed";
    area.style.opacity = "0";
    document.body.appendChild(area);
    area.select();
    document.execCommand("copy");
    area.remove();
    return Promise.resolve();
  }
  form.addEventListener("click", function(e) {
    const btn = e.target.closest("[data-copy]");
    if (!btn) {
      return;
    }
    copyText(btn.getAttribute("data-copy")).then(function() {
      btn.textContent = i18n.copied;
      setTimeout(() => btn.textContent = i18n.copy, 1600);
    });
  });
  renderExample();
  renderGateway();
  show(0, false);
})();
