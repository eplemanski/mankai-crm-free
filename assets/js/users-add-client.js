if (!window.mankaiUsersAddClientBooted) {
  window.mankaiUsersAddClientBooted = true;
  (function() {
    const overlay = document.getElementById("cp-add-client-overlay");
    if (!overlay) {
      return;
    }
    const ajaxUrl = window.mankaiUsersAddClient.ajaxUrl;
    const clientNonce = window.mankaiUsersAddClient.clientNonce;
    const leadNonce = window.mankaiUsersAddClient.leadNonce;
    const autoOpen = window.mankaiUsersAddClient.autoOpen;
    const paneType = document.getElementById("cp-add-client-pane-type");
    const paneClient = document.getElementById(
      "cp-add-client-pane-client"
    );
    const paneLead = document.getElementById("cp-add-client-pane-lead");
    const errClient = document.getElementById(
      "cp-add-client-client-error"
    );
    const errLead = document.getElementById("cp-add-client-lead-error");
    const btnBack = document.getElementById("cp-add-client-back");
    const btnCancel = document.getElementById("cp-add-client-cancel");
    const btnX = document.getElementById("cp-add-client-x");
    const btnSubClient = document.getElementById(
      "cp-add-client-submit-client"
    );
    const btnSubLead = document.getElementById(
      "cp-add-client-submit-lead"
    );
    const stepDots = overlay.querySelectorAll(
      ".cp-add-client-stepper__step"
    );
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
    let kind = "";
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
      if (which === "type") {
        setStepper(1);
      } else {
        setStepper(2);
      }
    }
    function resetForm() {
      kind = "";
      if (inFirst) {
        inFirst.value = "";
      }
      if (inLast) {
        inLast.value = "";
      }
      if (inEmail) {
        inEmail.value = "";
      }
      if (inPhone) {
        inPhone.value = "";
      }
      if (lnName) {
        lnName.value = "";
      }
      if (lnEmail) {
        lnEmail.value = "";
      }
      if (lnPhone) {
        lnPhone.value = "";
      }
      if (lnNotes) {
        lnNotes.value = "";
      }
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
      if (window.history && window.history.replaceState) {
        try {
          const u = new URL(window.location.href);
          if (u.searchParams.has("cp_open_add_client")) {
            u.searchParams.delete("cp_open_add_client");
            window.history.replaceState(
              {},
              "",
              u.pathname + u.search + u.hash
            );
          }
        } catch {
        }
      }
    }
    document.addEventListener("click", function(e) {
      if (e.target.closest("[data-cp-open-add-client]")) {
        e.preventDefault();
        openModal();
      }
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
        kind = btn.getAttribute("data-cp-ac-pick") || "";
        if (kind === "client") {
          showPane("client");
        } else if (kind === "lead") {
          showPane("lead");
        }
        if (kind === "client" && inFirst) {
          inFirst.focus();
        }
        if (kind === "lead" && lnName) {
          lnName.focus();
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
        const btn = btnSubClient;
        const fn = inFirst && inFirst.value ? inFirst.value.trim() : "";
        const em = inEmail && inEmail.value ? inEmail.value.trim() : "";
        if (!fn) {
          if (errClient) {
            errClient.textContent = window.mankaiUsersAddClient.i18n.pleaseEnterFirstName;
            errClient.hidden = false;
          }
          return;
        }
        if (!em) {
          if (errClient) {
            errClient.innerHTML = window.mankaiUsersAddClient.i18n.pleaseEnterValidEmail;
            errClient.hidden = false;
          }
          return;
        }
        btn.disabled = true;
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
          btn.disabled = false;
          if (d.success && d.data && d.data.redirect_url) {
            if (window.mankaiPortalToast) {
              window.mankaiPortalToast.show({
                variant: "success",
                title: window.mankaiUsersAddClient.i18n.toastTitleDone,
                message: window.mankaiUsersAddClient.i18n.clientAdded
              });
            }
            setTimeout(function() {
              window.location.href = d.data.redirect_url;
            }, 400);
            return;
          }
          const msg = d.data && d.data.message ? d.data.message : d.message || window.mankaiUsersAddClient.i18n.couldNotCreateAccount;
          if (window.mankaiPortalToast) {
            window.mankaiPortalToast.show({
              variant: "error",
              title: window.mankaiUsersAddClient.i18n.toastTitleError,
              message: msg
            });
          }
          if (errClient) {
            errClient.innerHTML = msg;
            errClient.hidden = false;
          }
        }).catch(function() {
          btn.disabled = false;
          if (window.mankaiPortalToast) {
            window.mankaiPortalToast.show({
              variant: "error",
              title: window.mankaiUsersAddClient.i18n.toastTitleError,
              message: window.mankaiUsersAddClient.i18n.requestFailed
            });
          }
          if (errClient) {
            errClient.textContent = window.mankaiUsersAddClient.i18n.requestFailed;
            errClient.hidden = false;
          }
        });
      });
    }
    if (btnSubLead) {
      btnSubLead.addEventListener("click", function() {
        const btn = btnSubLead;
        const nm = lnName && lnName.value ? lnName.value.trim() : "";
        const em = lnEmail && lnEmail.value ? lnEmail.value.trim() : "";
        if (!nm) {
          if (errLead) {
            errLead.textContent = window.mankaiUsersAddClient.i18n.pleaseEnterName;
            errLead.hidden = false;
          }
          return;
        }
        if (!em) {
          if (errLead) {
            errLead.textContent = window.mankaiUsersAddClient.i18n.pleaseEnterEmail;
            errLead.hidden = false;
          }
          return;
        }
        btn.disabled = true;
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
          btn.disabled = false;
          if (d.success && d.data && d.data.lead_url) {
            if (window.mankaiPortalToast) {
              window.mankaiPortalToast.show({
                variant: "success",
                title: window.mankaiUsersAddClient.i18n.toastTitleDone,
                message: window.mankaiUsersAddClient.i18n.leadAdded
              });
            }
            setTimeout(function() {
              window.location.href = d.data.lead_url;
            }, 400);
            return;
          }
          let msg = window.mankaiUsersAddClient.i18n.couldNotCreateLead;
          if (d.data && d.data.message) {
            msg = d.data.message;
          } else if (typeof d.data === "string") {
            msg = d.data;
          }
          if (window.mankaiPortalToast) {
            window.mankaiPortalToast.show({
              variant: "error",
              title: window.mankaiUsersAddClient.i18n.toastTitleError,
              message: typeof msg === "string" ? msg : String(msg)
            });
          }
          if (errLead) {
            errLead.textContent = typeof msg === "string" ? msg : String(msg);
            errLead.hidden = false;
          }
        }).catch(function() {
          btn.disabled = false;
          if (window.mankaiPortalToast) {
            window.mankaiPortalToast.show({
              variant: "error",
              title: window.mankaiUsersAddClient.i18n.toastTitleError,
              message: window.mankaiUsersAddClient.i18n.requestFailed
            });
          }
          if (errLead) {
            errLead.textContent = window.mankaiUsersAddClient.i18n.requestFailed;
            errLead.hidden = false;
          }
        });
      });
    }
    if (autoOpen) {
      if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", openModal);
      } else {
        openModal();
      }
    }
  })();
}
