(function() {
  const wrap = document.querySelector(".cp-lead-profile.cp-sv-wrap");
  if (!wrap) {
    return;
  }
  const panel = document.getElementById("cp-lead-side-panel");
  const backdrop = document.getElementById("cp-lead-side-panel-backdrop");
  const pTitle = document.getElementById("cp-lead-side-panel-title");
  const pBody = document.getElementById("cp-lead-side-panel-body");
  const pClose = panel ? panel.querySelector(".cp-sv-side-panel__close") : null;
  const statusTitle = window.mankaiLeadProfile.i18n.statusTitle;
  const notesTitle = window.mankaiLeadProfile.i18n.notesTitle;
  const iframeTitle = window.mankaiLeadProfile.i18n.composeTitle;
  const emailTitle = window.mankaiLeadProfile.i18n.emailTitle;
  const apptTitle = window.mankaiLeadProfile.i18n.appointmentTitle;
  function cpSvPanelLockBodyScroll() {
    if (window.matchMedia && window.matchMedia("(min-width: 1025px)").matches) {
      return;
    }
    document.body.style.overflow = "hidden";
  }
  function dismissActionSheet() {
    if (typeof window.mankaiCloseApActionSheet === "function") {
      window.mankaiCloseApActionSheet({ restoreFocus: false });
      return;
    }
    const sheet = document.getElementById("cp-ap-action-sheet");
    if (!sheet || sheet.hasAttribute("hidden")) {
      return;
    }
    sheet.classList.remove("is-open");
    sheet.setAttribute("hidden", "");
    sheet.setAttribute("aria-hidden", "true");
    document.querySelectorAll(
      ".cp-ap-action-sheet__open, .cp-ws-action-sheet__open"
    ).forEach(function(b) {
      b.setAttribute("aria-expanded", "false");
    });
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
    dismissActionSheet();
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
  function openStatusPanel() {
    if (!panel || !pBody) {
      return;
    }
    dismissActionSheet();
    const tpl = document.getElementById("cp-lead-status-form-template");
    pTitle.textContent = statusTitle;
    pBody.innerHTML = "";
    pBody.classList.remove("cp-sv-side-panel__body--email");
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
    const sel = pBody.querySelector("#cp-lead-status-select");
    if (sel) {
      setTimeout(function() {
        try {
          sel.focus();
        } catch {
        }
      }, 50);
    }
  }
  function openNotesPanel() {
    if (!panel || !pBody) {
      return;
    }
    dismissActionSheet();
    const tpl = document.getElementById("cp-lead-notes-form-template");
    pTitle.textContent = notesTitle;
    pBody.innerHTML = "";
    pBody.classList.remove("cp-sv-side-panel__body--email");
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
    const ta = pBody.querySelector("#cp-lead-notes-ta");
    if (ta) {
      setTimeout(function() {
        try {
          ta.focus();
        } catch {
        }
      }, 50);
    }
  }
  function openAppointmentPanel() {
    if (!panel || !pBody) {
      return;
    }
    dismissActionSheet();
    const tpl = document.getElementById("cp-lead-appt-form-template");
    pTitle.textContent = apptTitle;
    pBody.innerHTML = "";
    pBody.classList.remove("cp-sv-side-panel__body--email");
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
    const d = pBody.querySelector("#cp-lead-appt-date");
    if (d) {
      setTimeout(function() {
        try {
          d.focus();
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
    const fromShell = bar && bar.contains(tr) || sheet && sheet.contains(tr);
    const fromPage = wrap && wrap.contains(tr);
    if (!fromShell && !fromPage) {
      return;
    }
    const kind = tr.getAttribute("data-cp-panel");
    if (kind === "email") {
      e.preventDefault();
      openEmailPanel(tr);
      return;
    }
    if (kind === "status") {
      e.preventDefault();
      openStatusPanel();
      return;
    }
    if (kind === "notes") {
      e.preventDefault();
      openNotesPanel();
      return;
    }
    if (kind === "appointment") {
      e.preventDefault();
      openAppointmentPanel();
    }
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
