(function() {
  const overlay = document.getElementById("cp-add-client-overlay");
  if (!overlay || !overlay.hasAttribute("data-cp-quick-create-client")) {
    return;
  }
  const ajaxUrl = window.mankaiQuickCreateClient.ajaxUrl;
  const clientNonce = window.mankaiQuickCreateClient.clientNonce;
  const leadNonce = window.mankaiQuickCreateClient.leadNonce;
  const i18n = window.mankaiQuickCreateClient.i18n;
  function toast(variant, title, message) {
    if (window.mankaiPortalToast) {
      window.mankaiPortalToast.show({
        variant,
        title,
        message
      });
    }
  }
  const paneType = document.getElementById("cp-add-client-pane-type");
  const paneClient = document.getElementById("cp-add-client-pane-client");
  const paneLead = document.getElementById("cp-add-client-pane-lead");
  const errClient = document.getElementById("cp-add-client-client-error");
  const errLead = document.getElementById("cp-add-client-lead-error");
  const btnBack = document.getElementById("cp-add-client-back");
  const btnCancel = document.getElementById("cp-add-client-cancel");
  const btnX = document.getElementById("cp-add-client-x");
  const btnSubClient = document.getElementById(
    "cp-add-client-submit-client"
  );
  const btnSubLead = document.getElementById("cp-add-client-submit-lead");
  const stepDots = overlay.querySelectorAll(".cp-add-client-stepper__step");
  const stepperEl = document.getElementById("cp-add-client-stepper");
  const ftEl = document.getElementById("cp-add-client-ft");
  const inFirst = document.getElementById("cp-ac-client-first");
  const inLast = document.getElementById("cp-ac-client-last");
  const inEmail = document.getElementById("cp-ac-client-email");
  const inPhone = document.getElementById("cp-ac-client-phone");
  const lnName = document.getElementById("cp-ac-lead-name");
  const lnEmail = document.getElementById("cp-ac-lead-email");
  const lnPhone = document.getElementById("cp-ac-lead-phone");
  const lnNotes = document.getElementById("cp-ac-lead-notes");
  function setStepper(n) {
    if (stepperEl) {
      stepperEl.classList.toggle(
        "cp-add-client-stepper--on-step2",
        n >= 2
      );
    }
    stepDots.forEach(function(el) {
      const s = el.getAttribute("data-cp-ac-step-dot");
      el.classList.toggle("is-active", s === String(n));
      el.classList.toggle("is-complete", n > 1 && s === "1");
    });
  }
  function showPane(which) {
    if (errClient) {
      errClient.hidden = true;
      errClient.innerHTML = "";
    }
    if (errLead) {
      errLead.hidden = true;
      errLead.innerHTML = "";
    }
    if (paneType) {
      paneType.hidden = which !== "type";
    }
    if (paneClient) {
      paneClient.hidden = which !== "client";
    }
    if (paneLead) {
      paneLead.hidden = which !== "lead";
    }
    if (btnBack) {
      btnBack.style.display = which === "type" ? "none" : "inline-flex";
    }
    if (btnSubClient) {
      btnSubClient.style.display = which === "client" ? "inline-flex" : "none";
    }
    if (btnSubLead) {
      btnSubLead.style.display = which === "lead" ? "inline-flex" : "none";
    }
    if (ftEl) {
      ftEl.classList.toggle(
        "cp-add-client-modal__ft--step1",
        which === "type"
      );
    }
    setStepper(which === "type" ? 1 : 2);
  }
  function resetForm() {
    [
      inFirst,
      inLast,
      inEmail,
      inPhone,
      lnName,
      lnEmail,
      lnPhone,
      lnNotes
    ].forEach(function(el) {
      if (el) {
        el.value = "";
      }
    });
    showPane("type");
  }
  function openModal() {
    resetForm();
    overlay.setAttribute("aria-hidden", "false");
    overlay.classList.add("is-open");
    document.body.style.overflow = "hidden";
  }
  function closeModal() {
    overlay.classList.remove("is-open");
    overlay.setAttribute("aria-hidden", "true");
    window.setTimeout(function() {
      if (!overlay.classList.contains("is-open")) {
        document.body.style.overflow = "";
      }
    }, 220);
  }
  document.addEventListener("click", function(e) {
    const trigger = e.target.closest ? e.target.closest("[data-cp-open-add-client]") : null;
    if (!trigger) {
      return;
    }
    e.preventDefault();
    openModal();
  });
  if (btnX) {
    btnX.addEventListener("click", closeModal);
  }
  if (btnCancel) {
    btnCancel.addEventListener("click", closeModal);
  }
  overlay.addEventListener("click", function(e) {
    if (e.target === overlay) {
      closeModal();
    }
  });
  document.addEventListener("keydown", function(e) {
    if (e.key === "Escape" && overlay.classList.contains("is-open")) {
      closeModal();
    }
  });
  overlay.querySelectorAll("[data-cp-ac-pick]").forEach(function(btn) {
    btn.addEventListener("click", function() {
      const kind = btn.getAttribute("data-cp-ac-pick") || "";
      if (kind === "client") {
        showPane("client");
        if (inFirst) {
          inFirst.focus();
        }
      } else if (kind === "lead") {
        showPane("lead");
        if (lnName) {
          lnName.focus();
        }
      }
    });
  });
  if (btnBack) {
    btnBack.addEventListener("click", function() {
      showPane("type");
    });
  }
  if (btnSubClient) {
    btnSubClient.addEventListener("click", function() {
      const fn = inFirst && inFirst.value ? inFirst.value.trim() : "";
      const em = inEmail && inEmail.value ? inEmail.value.trim() : "";
      if (!fn) {
        if (errClient) {
          errClient.textContent = i18n.pleaseEnterFirstName;
          errClient.hidden = false;
        }
        return;
      }
      if (!em) {
        if (errClient) {
          errClient.textContent = i18n.pleaseEnterValidEmail;
          errClient.hidden = false;
        }
        return;
      }
      btnSubClient.disabled = true;
      if (errClient) {
        errClient.hidden = true;
        errClient.innerHTML = "";
      }
      const fd = new FormData();
      fd.append("action", "mankai_portal_add_client");
      fd.append("nonce", clientNonce);
      fd.append("cp_client_first", inFirst ? inFirst.value : "");
      fd.append("cp_client_last", inLast ? inLast.value : "");
      fd.append("cp_client_email", em);
      fd.append("cp_client_phone", inPhone ? inPhone.value : "");
      fetch(ajaxUrl, {
        method: "POST",
        body: fd,
        credentials: "same-origin"
      }).then(function(r) {
        return r.json();
      }).then(function(d) {
        btnSubClient.disabled = false;
        if (d && d.success) {
          toast("success", i18n.titleDone, i18n.clientAdded);
          closeModal();
          document.dispatchEvent(
            new CustomEvent("cp:client-created", {
              detail: d.data || {}
            })
          );
          return;
        }
        const msg = d && d.data && d.data.message ? d.data.message : i18n.couldNotCreateAccount;
        toast("error", i18n.titleError, msg);
        if (errClient) {
          errClient.textContent = msg;
          errClient.hidden = false;
        }
      }).catch(function() {
        btnSubClient.disabled = false;
        toast("error", i18n.titleError, i18n.requestFailed);
        if (errClient) {
          errClient.textContent = i18n.requestFailed;
          errClient.hidden = false;
        }
      });
    });
  }
  if (btnSubLead) {
    btnSubLead.addEventListener("click", function() {
      const nm = lnName && lnName.value ? lnName.value.trim() : "";
      const em = lnEmail && lnEmail.value ? lnEmail.value.trim() : "";
      if (!nm) {
        if (errLead) {
          errLead.textContent = i18n.pleaseEnterName;
          errLead.hidden = false;
        }
        return;
      }
      if (!em) {
        if (errLead) {
          errLead.textContent = i18n.pleaseEnterEmail;
          errLead.hidden = false;
        }
        return;
      }
      btnSubLead.disabled = true;
      if (errLead) {
        errLead.hidden = true;
        errLead.innerHTML = "";
      }
      const fd = new FormData();
      fd.append("action", "mankai_quick_add_lead");
      fd.append("nonce", leadNonce);
      fd.append("thread_id", "0");
      fd.append("wp_user_id", "0");
      fd.append("standalone_lead", "1");
      fd.append("client_name", nm);
      fd.append("client_email", em);
      fd.append("phone", lnPhone ? lnPhone.value : "");
      fd.append("notes", lnNotes ? lnNotes.value : "");
      fetch(ajaxUrl, {
        method: "POST",
        body: fd,
        credentials: "same-origin"
      }).then(function(r) {
        return r.json();
      }).then(function(d) {
        btnSubLead.disabled = false;
        if (d && d.success) {
          toast("success", i18n.titleDone, i18n.leadAdded);
          closeModal();
          document.dispatchEvent(
            new CustomEvent("cp:client-created", {
              detail: d.data || {}
            })
          );
          return;
        }
        let msg = i18n.couldNotCreateLead;
        if (d && d.data && d.data.message) {
          msg = d.data.message;
        } else if (typeof (d && d.data) === "string") {
          msg = d.data;
        }
        toast(
          "error",
          i18n.titleError,
          typeof msg === "string" ? msg : String(msg)
        );
        if (errLead) {
          errLead.textContent = typeof msg === "string" ? msg : String(msg);
          errLead.hidden = false;
        }
      }).catch(function() {
        btnSubLead.disabled = false;
        toast("error", i18n.titleError, i18n.requestFailed);
        if (errLead) {
          errLead.textContent = i18n.requestFailed;
          errLead.hidden = false;
        }
      });
    });
  }
  if (window.mankaiQuickCreateClient.openOnLoad) {
    openModal();
    try {
      const url = new URL(window.location.href);
      url.searchParams.delete("cp_open_add_client");
      window.history.replaceState(
        window.history.state,
        "",
        url.toString()
      );
    } catch {
    }
  }
})();
