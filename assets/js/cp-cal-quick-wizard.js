(function() {
  const W = window.MankaiCalQuickWizard = window.MankaiCalQuickWizard || {};
  if (W.cpCalQuickWizardLoaded) {
    return;
  }
  W.cpCalQuickWizardLoaded = true;
  let strings = null;
  let busy = false;
  function modal() {
    return document.getElementById("cp-cal-quick-modal");
  }
  function byId(id) {
    return document.getElementById(id);
  }
  W.str = function(key, fallback) {
    const m = modal();
    if (strings === null && m) {
      try {
        strings = JSON.parse(m.getAttribute("data-cp-qs-i18n") || "{}") || {};
      } catch {
        strings = {};
      }
    }
    return strings && typeof strings[key] === "string" ? strings[key] : fallback || "";
  };
  W.setError = function(key, text) {
    const m = modal();
    if (!m) {
      return;
    }
    const slots = m.querySelectorAll('[data-cp-qs-err="' + key + '"]');
    for (let i = 0; i < slots.length; i++) {
      slots[i].textContent = text || "";
      slots[i].hidden = !text;
      if (text && slots[i].offsetParent) {
        slots[i].scrollIntoView({ block: "center" });
      }
      const field = slots[i].closest(".crm-field");
      if (!field) {
        continue;
      }
      field.classList.toggle("is-invalid", !!text);
      const input = field.querySelector("input, select, textarea");
      if (input && text) {
        input.setAttribute("aria-invalid", "true");
      } else if (input) {
        input.removeAttribute("aria-invalid");
      }
    }
  };
  W.clearErrors = function() {
    const m = modal();
    const slots = m ? m.querySelectorAll("[data-cp-qs-err]") : [];
    for (let i = 0; i < slots.length; i++) {
      W.setError(slots[i].getAttribute("data-cp-qs-err"), "");
    }
  };
  W.syncStepper = function(step) {
    const items = document.querySelectorAll(
      "#cp-cal-quick-stepper [data-cp-qs-step]"
    );
    for (let i = 0; i < items.length; i++) {
      const n = parseInt(
        items[i].getAttribute("data-cp-qs-step"),
        10
      );
      const btn = items[i].querySelector("button");
      items[i].classList.toggle("is-active", n === step);
      items[i].classList.toggle("is-complete", n < step);
      if (!btn) {
        continue;
      }
      btn.disabled = n >= step;
      if (n === step) {
        btn.setAttribute("aria-current", "step");
      } else {
        btn.removeAttribute("aria-current");
      }
    }
  };
  function currentStep() {
    const active = document.querySelector(
      "#cp-cal-quick-stepper [data-cp-qs-step].is-active"
    );
    return active ? parseInt(active.getAttribute("data-cp-qs-step"), 10) : 1;
  }
  function goBackTo(target) {
    const back = byId("cp-cal-quick-back");
    let steps = currentStep() - target;
    while (back && steps > 0) {
      back.click();
      steps--;
    }
  }
  function setBusy(on, button) {
    busy = on;
    const m = modal();
    if (m) {
      m.classList.toggle("is-busy", on);
    }
    const others = ["cp-cal-quick-back", "cp-cal-quick-cancel"];
    for (let i = 0; i < others.length; i++) {
      const other = byId(others[i]);
      if (other) {
        other.disabled = on;
      }
    }
    if (!button) {
      return;
    }
    button.disabled = on;
    button.setAttribute("aria-busy", on ? "true" : "false");
    const label = button.querySelector(".cp-nsw__save-label");
    if (!label) {
      return;
    }
    if (on) {
      label.setAttribute("data-idle-label", label.textContent);
      label.textContent = label.getAttribute("data-busy-label") || label.textContent;
    } else if (label.hasAttribute("data-idle-label")) {
      label.textContent = label.getAttribute("data-idle-label");
    }
  }
  W.submit = function(cfg) {
    if (busy) {
      return false;
    }
    setBusy(true, cfg.button);
    W.setError("create", "");
    fetch(cfg.url, {
      method: "POST",
      body: cfg.body,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json().catch(function() {
        return null;
      });
    }).then(function(resp) {
      const go = resp && resp.success && resp.data ? String(cfg.redirect(resp) || "").trim() : "";
      if (go) {
        window.mankaiPortalUnsavedGuard.saved(modal());
        window.location.href = go;
        return;
      }
      const data = resp && resp.data ? resp.data : {};
      const msg = data.message ? String(data.message) : W.str("createFailed", "Could not create.");
      setBusy(false, cfg.button);
      if (data.code === "slot_conflict" && cfg.onConflict) {
        cfg.onConflict(msg);
        return;
      }
      W.setError("create", msg);
    }).catch(function() {
      setBusy(false, cfg.button);
      W.setError(
        "create",
        W.str(
          "network",
          "Could not reach the server. Check your connection and try again."
        )
      );
    });
    return true;
  };
  W.showConflict = function(message) {
    const mount = byId("cp-cal-quick-schedule-mount");
    const time = byId("cp-cal-quick-time");
    if (time) {
      time.value = "";
    }
    if (mount && mount._cpQsRefresh) {
      mount._cpQsRefresh();
    }
    W.setError("slot", message);
  };
  function dismiss() {
    const cancel = byId("cp-cal-quick-cancel");
    if (!busy && cancel) {
      cancel.click();
    }
  }
  function onClick(e) {
    const t = e.target;
    if (!t || !t.closest) {
      return;
    }
    if (t.closest("[data-cp-qs-dismiss]")) {
      dismiss();
      return;
    }
    const stepItem = t.closest("#cp-cal-quick-stepper [data-cp-qs-step]");
    if (stepItem && stepItem.classList.contains("is-complete")) {
      goBackTo(
        parseInt(stepItem.getAttribute("data-cp-qs-step"), 10)
      );
      return;
    }
    if (t.closest("[data-cp-contact-mode]")) {
      W.setError("person", "");
      W.setError("email", "");
    } else if (t.closest(".cp-client-picker__row")) {
      W.setError("person", "");
    }
  }
  function showExisting(row) {
    const name = String(row.name || row.email || "");
    W.setError(
      "email",
      W.str(
        "existsText",
        "This email is already on your list as %s."
      ).replace("%s", name)
    );
    const slot = modal().querySelector('[data-cp-qs-err="email"]');
    const use = document.createElement("button");
    use.type = "button";
    use.className = "crm-btn crm-btn--secondary crm-btn--sm cp-nsw__use-existing";
    use.textContent = W.str("existsUse", "Use %s").replace("%s", name);
    use.addEventListener("click", function() {
      W.setError("email", "");
      window.MankaiCalQuickContact.useExisting(row);
    });
    slot.appendChild(use);
  }
  function holdNextForExisting(e) {
    const CC = window.MankaiCalQuickContact;
    if (!e.target.closest("#cp-cal-quick-next") || currentStep() !== 1 || !CC || !CC.findByEmail || CC.getMode() !== "new") {
      return;
    }
    const row = CC.findByEmail(
      (byId("cp-cal-quick-email") || {}).value
    );
    if (row) {
      e.preventDefault();
      e.stopImmediatePropagation();
      showExisting(row);
    }
  }
  function holdSaveWhileChecking(e) {
    const save = e.target.closest("#cp-cal-quick-save");
    const checking = window.mankaiSlotCheck && window.mankaiSlotCheck.checking;
    if (!save || !checking) {
      return;
    }
    e.preventDefault();
    e.stopImmediatePropagation();
    if (busy) {
      return;
    }
    setBusy(true, save);
    checking.then(function(picked) {
      setBusy(false, save);
      if (picked) {
        save.click();
      }
    });
  }
  function onKeydown(e) {
    const t = e.target;
    if (e.key !== "Enter" || !t || !t.matches || !t.matches('.crm-field__input:not([type="search"])')) {
      return;
    }
    const next = byId("cp-cal-quick-next");
    if (next && next.style.display !== "none" && !next.disabled) {
      e.preventDefault();
      next.click();
    }
  }
  function onOpened(m) {
    W.clearErrors();
    setBusy(false, byId("cp-cal-quick-save"));
    if (window.mankaiShellA11y) {
      window.mankaiShellA11y.activate(m, { onEscape: dismiss });
    }
  }
  function onClosed(m) {
    if (window.mankaiShellA11y) {
      window.mankaiShellA11y.deactivate(m);
    }
  }
  function init() {
    const m = modal();
    if (!m || m._cpQsWizardBound) {
      return;
    }
    m._cpQsWizardBound = true;
    m.addEventListener("click", holdNextForExisting, true);
    m.addEventListener("click", holdSaveWhileChecking, true);
    m.addEventListener("click", onClick);
    m.addEventListener("keydown", onKeydown);
    m.addEventListener("input", function(e) {
      if (e.target && e.target.id === "cp-cal-quick-email") {
        W.setError("email", "");
      }
    });
    m.addEventListener("change", function(e) {
      if (e.target && e.target.name === "cp_cal_quick_session_type") {
        W.setError("type", "");
      }
    });
    let open = window.getComputedStyle(m).display !== "none";
    if (open) {
      onOpened(m);
    }
    new MutationObserver(function() {
      const now = window.getComputedStyle(m).display !== "none";
      if (now === open) {
        return;
      }
      open = now;
      if (now) {
        onOpened(m);
      } else {
        onClosed(m);
      }
    }).observe(m, { attributes: true, attributeFilter: ["style"] });
  }
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
  window.addEventListener("load", init);
  W.init = init;
})();
