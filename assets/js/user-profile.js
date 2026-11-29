if (!window.mankaiUserProfileBooted) {
  window.mankaiUserProfileBooted = true;
  (function() {
    const wrap = document.querySelector(".cp-up-profile.cp-sv-wrap");
    if (!wrap) {
      return;
    }
    const panel = document.getElementById("cp-sv-side-panel");
    const backdrop = document.getElementById("cp-sv-side-panel-backdrop");
    const pTitle = document.getElementById("cp-sv-side-panel-title");
    const pBody = document.getElementById("cp-sv-side-panel-body");
    const pClose = panel ? panel.querySelector(".cp-sv-side-panel__close") : null;
    const iframeTitle = window.mankaiUserProfile.i18n.composeEmail;
    const emailTitle = window.mankaiUserProfile.i18n.emailPerson;
    const notesTitle = window.mankaiUserProfile.i18n.internalNotes;
    function cpSvPanelLockBodyScroll() {
      if (window.matchMedia && window.matchMedia("(min-width: 1025px)").matches) {
        return;
      }
      document.body.style.overflow = "hidden";
    }
    function closePanel() {
      if (!panel || !pBody) {
        return;
      }
      panel.classList.remove("is-open");
      panel.setAttribute("aria-hidden", "true");
      pBody.classList.remove("cp-sv-side-panel__body--email");
      if (backdrop) {
        backdrop.classList.remove("is-visible");
        backdrop.setAttribute("aria-hidden", "true");
      }
      pBody.innerHTML = "";
      document.body.style.overflow = "";
      window.mankaiPortalUnsavedGuard.reset(panel);
    }
    function openEmailPanel(el) {
      if (!panel || !pBody || !el) {
        return;
      }
      let src = el.getAttribute("data-cp-compose-url");
      if (!src) {
        return;
      }
      if (src.indexOf("cp_comm_embed") === -1) {
        src += (src.indexOf("?") > -1 ? "&" : "?") + "cp_comm_embed=1";
      }
      pTitle.textContent = emailTitle;
      pBody.innerHTML = "";
      pBody.classList.add("cp-sv-side-panel__body--email");
      const ifr = document.createElement("iframe");
      ifr.className = "cp-sv-compose-iframe";
      ifr.setAttribute("title", iframeTitle);
      ifr.setAttribute("scrolling", "no");
      ifr.src = src;
      pBody.appendChild(ifr);
      panel.classList.add("is-open");
      panel.setAttribute("aria-hidden", "false");
      if (backdrop) {
        backdrop.classList.add("is-visible");
        backdrop.setAttribute("aria-hidden", "false");
      }
      cpSvPanelLockBodyScroll();
    }
    function openNotesPanel() {
      if (!panel || !pBody) {
        return;
      }
      const tpl = document.getElementById("cp-up-notes-form-template");
      pTitle.textContent = notesTitle;
      pBody.classList.remove("cp-sv-side-panel__body--email");
      pBody.innerHTML = "";
      if (tpl && tpl.content) {
        pBody.appendChild(tpl.content.cloneNode(true));
      }
      panel.classList.add("is-open");
      panel.setAttribute("aria-hidden", "false");
      if (backdrop) {
        backdrop.classList.add("is-visible");
        backdrop.setAttribute("aria-hidden", "false");
      }
      cpSvPanelLockBodyScroll();
      const ta = pBody.querySelector("#cp-up-notes-ta");
      if (ta) {
        setTimeout(function() {
          try {
            ta.focus();
          } catch {
          }
        }, 50);
      }
    }
    document.addEventListener("click", function(e) {
      const tr = e.target.closest(".cp-sv-panel-trigger");
      if (!tr) {
        return;
      }
      const bar = document.getElementById("cp-ap-context-command-bar");
      const sheet = document.getElementById("cp-ap-action-sheet");
      if (!(bar && bar.contains(tr) || sheet && sheet.contains(tr))) {
        return;
      }
      const kind = tr.getAttribute("data-cp-panel");
      if (kind === "email") {
        e.preventDefault();
        openEmailPanel(tr);
        return;
      }
      if (kind === "notes") {
        e.preventDefault();
        openNotesPanel();
      }
    });
    const ratingsTitle = window.mankaiUserProfile.i18n.chatRatings;
    const ratingsAjaxUrl = window.mankaiUserProfile.ajaxUrl;
    document.addEventListener("click", function(e) {
      const tr = e.target.closest('[data-cp-panel="ratings"]');
      if (!tr || window.mankaiSvGetEntityCtx || !wrap.contains(tr) || !panel || !pBody) {
        return;
      }
      e.preventDefault();
      pTitle.textContent = ratingsTitle;
      pBody.classList.remove("cp-sv-side-panel__body--email");
      pBody.innerHTML = '<div class="cp-sv-side-panel__loading">' + window.mankaiUserProfile.i18n.loading + "</div>";
      panel.classList.add("is-open");
      panel.setAttribute("aria-hidden", "false");
      if (backdrop) {
        backdrop.classList.add("is-visible");
        backdrop.setAttribute("aria-hidden", "false");
      }
      cpSvPanelLockBodyScroll();
      const fd = new FormData();
      fd.append("action", "mankai_portal_entity_panel_html");
      fd.append(
        "nonce",
        wrap.getAttribute("data-cp-entity-panel-nonce") || ""
      );
      fd.append("entity_type", "user");
      fd.append(
        "entity_id",
        wrap.getAttribute("data-cp-entity-id") || ""
      );
      fd.append("panel", "ratings");
      fetch(ratingsAjaxUrl, {
        method: "POST",
        body: fd,
        credentials: "same-origin"
      }).then(function(r) {
        return r.json();
      }).then(function(d) {
        if (!panel.classList.contains("is-open")) {
          return;
        }
        pBody.innerHTML = d && d.success && d.data && d.data.html ? d.data.html : '<p class="description">' + window.mankaiUserProfile.i18n.ratingsFailed + "</p>";
      }).catch(function() {
        pBody.innerHTML = '<p class="description">' + window.mankaiUserProfile.i18n.ratingsFailed + "</p>";
      });
    });
    const cpPwResetAjaxUrl = window.mankaiUserProfile.ajaxUrl;
    let cpPwResetBusy = false;
    function sendPasswordReset(btn, uid, nonce) {
      const i18n = window.mankaiUserProfile.i18n;
      window.mankaiPortalDialog.confirm({
        title: i18n.resetConfirmTitle,
        message: i18n.resetConfirm,
        confirmLabel: i18n.resetConfirmOk
      }).then(function(yes) {
        if (yes) {
          postPasswordReset(btn, uid, nonce);
        }
      });
    }
    function postPasswordReset(btn, uid, nonce) {
      cpPwResetBusy = true;
      btn.setAttribute("disabled", "disabled");
      const fd = new FormData();
      fd.append("action", "mankai_portal_send_password_reset");
      fd.append("nonce", nonce);
      fd.append("user_id", uid);
      fetch(cpPwResetAjaxUrl, {
        method: "POST",
        body: fd,
        credentials: "same-origin"
      }).then(function(r) {
        return r.json();
      }).then(function(d) {
        cpPwResetBusy = false;
        btn.removeAttribute("disabled");
        const ok = d && d.success;
        let msg = ok ? window.mankaiUserProfile.i18n.resetSent : window.mankaiUserProfile.i18n.resetFailed;
        if (d && d.data && d.data.message) {
          msg = d.data.message;
        }
        if (window.mankaiPortalToast) {
          window.mankaiPortalToast.show({
            variant: ok ? "success" : "error",
            title: ok ? window.mankaiUserProfile.i18n.done : window.mankaiUserProfile.i18n.error,
            message: msg
          });
        } else {
          window.mankaiPortalDialog.alert({
            title: ok ? window.mankaiUserProfile.i18n.done : window.mankaiUserProfile.i18n.error,
            message: msg,
            variant: ok ? "info" : "error"
          });
        }
      }).catch(function() {
        cpPwResetBusy = false;
        btn.removeAttribute("disabled");
        if (window.mankaiPortalToast) {
          window.mankaiPortalToast.show({
            variant: "error",
            title: window.mankaiUserProfile.i18n.error,
            message: window.mankaiUserProfile.i18n.requestFailed
          });
        }
      });
    }
    document.addEventListener("click", function(e) {
      const btn = e.target.closest(".cp-up-pw-reset-btn");
      if (!btn) {
        return;
      }
      e.preventDefault();
      if (cpPwResetBusy) {
        return;
      }
      const uid = btn.getAttribute("data-cp-user-id");
      const nonce = btn.getAttribute("data-cp-nonce");
      if (!uid || !nonce) {
        return;
      }
      sendPasswordReset(btn, uid, nonce);
    });
    if (pClose) {
      pClose.addEventListener("click", closePanel);
    }
    document.addEventListener("keydown", function(e) {
      if (e.key !== "Escape" || !panel || !panel.classList.contains("is-open")) {
        return;
      }
      closePanel();
    });
    window.addEventListener("message", function(ev) {
      if (ev.origin !== window.location.origin) {
        return;
      }
      if (!ev.data || ev.data.type !== "cp_comm_compose_sent" || !ev.data.success) {
        return;
      }
      if (!panel || !panel.classList.contains("is-open") || !pBody || !pBody.querySelector(".cp-sv-compose-iframe")) {
        return;
      }
      closePanel();
    });
  })();
}
