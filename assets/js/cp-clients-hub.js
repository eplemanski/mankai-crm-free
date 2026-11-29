(function() {
  "use strict";
  const cfg = window.mankaiClientsHub || {};
  const ajaxUrl = cfg.ajaxUrl || "";
  const nonce = cfg.nonce || "";
  const i18n = cfg.i18n || {};
  const root = document.getElementById("cp-cl-drawer-root");
  const addRoot = document.getElementById("cp-cl-add-root");
  const editRoot = document.getElementById("cp-cl-edit-root");
  if (!root || !addRoot || !editRoot) {
    return;
  }
  function hubTable() {
    return document.getElementById("cp-clients-hub-table");
  }
  const bodyEl = document.getElementById("cp-cl-drawer-body");
  const addBody = document.getElementById("cp-cl-add-body");
  const editBody = document.getElementById("cp-cl-edit-body");
  const titleEl = document.getElementById("cp-cl-drawer-title");
  const emailEl = document.getElementById("cp-cl-drawer-email");
  const phoneEl = document.getElementById("cp-cl-drawer-phone");
  const pillsEl = document.getElementById("cp-cl-drawer-pills");
  const photoEl = document.getElementById("cp-cl-drawer-photo");
  const foot = document.getElementById("cp-cl-foot");
  const newBtn = document.getElementById("cp-cl-new");
  let openKind = "";
  let openId = 0;
  let addOpen = false;
  let editOpen = false;
  let current = null;
  let paneNote = "";
  const ICO = {
    profile: '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
    reset: '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"></rect><path d="M7 11V7a5 5 0 0110 0v4"></path></svg>',
    mail: '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>',
    chevron: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg>'
  };
  function toast(message, variant) {
    if (window.mankaiPortalToast) {
      window.mankaiPortalToast.show({
        variant: variant || "success",
        title: variant === "error" ? i18n.failed || "Error" : "",
        message
      });
      return;
    }
    window.mankaiPortalDialog.alert({
      title: variant === "error" ? i18n.failed || "Error" : "",
      message,
      variant: variant === "error" ? "error" : "info"
    });
  }
  function esc(str) {
    return String(str == null ? "" : str).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");
  }
  function typedNotes(str) {
    const chars = { amp: "&", lt: "<", gt: ">", quot: '"', "#039": "'" };
    return String(str ?? "").replace(
      /&(amp|lt|gt|quot|#039);/g,
      (all, name) => chars[name]
    );
  }
  function post(action, extra) {
    const fd = new FormData();
    fd.append("action", action);
    fd.append("nonce", nonce);
    if (extra) {
      Object.keys(extra).forEach(function(k) {
        fd.append(k, extra[k] == null ? "" : extra[k]);
      });
    }
    return fetch(ajaxUrl, {
      method: "POST",
      body: fd,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json();
    });
  }
  function syncChrome() {
    document.body.classList.toggle(
      "is-cl-drawer-open",
      !!(openId || addOpen || editOpen)
    );
    document.body.classList.toggle(
      "is-cl-form-open",
      !!(addOpen || editOpen)
    );
    addRoot.classList.toggle("is-stacked", !!(addOpen && openId));
    editRoot.classList.toggle("is-stacked", !!(editOpen && openId));
    const table = hubTable();
    if (table) {
      table.querySelectorAll("tr.is-open").forEach(function(tr) {
        tr.classList.remove("is-open");
      });
      if (openId) {
        const row = table.querySelector(
          'tr[data-kind="' + openKind + '"][data-id="' + openId + '"]'
        );
        if (row) {
          row.classList.add("is-open");
        }
      }
    }
  }
  function typePill(type) {
    if (type === "client") {
      return '<span class="cp-admin-status cp-admin-status--year_round cp-admin-status--success cp-admin-status--solid">' + esc(i18n.client || "Client") + "</span>";
    }
    return '<span class="cp-admin-status cp-admin-status--booked cp-admin-status--info cp-admin-status--solid">' + esc(i18n.lead || "Lead") + "</span>";
  }
  function setPhoto(el, data) {
    if (!el) {
      return;
    }
    if (data.avatar_html) {
      el.innerHTML = data.avatar_html;
      return;
    }
    el.dataset.ini = data.initials || "";
    if (data.avatar) {
      el.innerHTML = '<img src="' + esc(data.avatar) + '" alt="" width="48" height="48" />';
    } else {
      el.innerHTML = "";
    }
  }
  function sessionLines(items) {
    if (!items || !items.length) {
      return '<div class="cp-cl-box"><p class="cp-cl-empty">' + esc(i18n.noSessions || "No sessions yet.") + "</p></div>";
    }
    const rows = items.slice(0, 5).map(function(i) {
      const detail = i.detail || i18n.noSessionDetail || "No date yet.";
      const inner = "<div><strong>" + esc(i.title) + "</strong><span>" + esc(detail) + "</span></div>";
      if (i.url) {
        return '<a class="cp-cl-link" href="' + esc(i.url) + '">' + inner + '<span class="cp-cl-chevron" aria-hidden="true">' + ICO.chevron + "</span></a>";
      }
      return '<div class="cp-cl-link">' + inner + "</div>";
    }).join("");
    return '<div class="cp-cl-box">' + rows + "</div>";
  }
  function setLine(el, value, placeholder) {
    if (!el) {
      return;
    }
    const has = !!(value && String(value).trim());
    el.hidden = false;
    el.textContent = has ? value : placeholder || "";
    el.classList.toggle("is-ph", !has);
  }
  function statusEl() {
    return document.getElementById("cp-cl-status");
  }
  function setStatus(message, isError) {
    const el = statusEl();
    if (!el) {
      return;
    }
    const has = !!(message && String(message).trim());
    el.classList.remove("is-confirm");
    el.hidden = !has;
    el.textContent = has ? message : "";
    el.classList.toggle("is-error", !!isError);
  }
  function iconBtn(attrs, label, svg) {
    return '<button type="button" class="cp-pane-iconbtn" ' + attrs + ' title="' + esc(label) + '" aria-label="' + esc(label) + '">' + svg + "</button>";
  }
  function iconLink(href, label, svg) {
    return '<a class="cp-pane-iconbtn" href="' + esc(href) + '" title="' + esc(label) + '" aria-label="' + esc(label) + '">' + svg + "</a>";
  }
  function showResetConfirm() {
    const el = statusEl();
    if (!el || !current) {
      return;
    }
    const email = (current.email || "").trim();
    const copy = email ? (i18n.resetConfirm || "Send a password reset to %s?").replace(
      "%s",
      email
    ) : i18n.resetConfirmNone || "Send a password reset email?";
    el.classList.remove("is-error");
    el.classList.add("is-confirm");
    el.hidden = false;
    el.innerHTML = "<span>" + esc(copy) + '</span><button type="button" class="cp-cl-status-go" data-cp-cl-reset-go>' + esc(i18n.sendReset || "Send") + '</button><button type="button" class="cp-cl-status-no" data-cp-cl-reset-cancel>' + esc(i18n.cancelReset || "Cancel") + "</button>";
    const btn = foot.querySelector("[data-cp-cl-reset]");
    if (btn) {
      btn.classList.add("is-on");
    }
  }
  function hideResetConfirm() {
    const btn = foot.querySelector("[data-cp-cl-reset]");
    if (btn) {
      btn.classList.remove("is-on");
    }
    setStatus("");
  }
  function sendPasswordReset(resetBtn) {
    if (!resetBtn || !current || current.kind !== "user" || resetBtn.disabled) {
      return;
    }
    resetBtn.disabled = true;
    resetBtn.classList.add("is-busy");
    resetBtn.classList.remove("is-on");
    setStatus(i18n.sendingReset || "Sending reset\u2026");
    const fd = new FormData();
    fd.append("action", "mankai_portal_send_password_reset");
    fd.append("nonce", cfg.resetNonce || "");
    fd.append("user_id", String(current.id));
    fetch(ajaxUrl, {
      method: "POST",
      body: fd,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json();
    }).then(function(d) {
      if (d && d.success) {
        setStatus(
          d.data && d.data.message || i18n.resetSent || "Password reset email sent."
        );
        resetBtn.classList.remove("is-busy");
        resetBtn.classList.add("is-sent");
        window.setTimeout(function() {
          resetBtn.disabled = false;
          resetBtn.classList.remove("is-sent");
        }, 8e3);
      } else {
        setStatus(
          d && d.data && d.data.message || i18n.failed,
          true
        );
        resetBtn.disabled = false;
        resetBtn.classList.remove("is-busy");
      }
    }).catch(function() {
      setStatus(i18n.failed, true);
      resetBtn.disabled = false;
      resetBtn.classList.remove("is-busy");
    });
  }
  function renderPane(data) {
    current = data;
    titleEl.textContent = data.name || "";
    setPhoto(photoEl, data);
    setLine(emailEl, data.email, i18n.noEmail || "No email");
    setLine(phoneEl, data.phone, i18n.noPhone || "No phone");
    pillsEl.innerHTML = typePill(data.type);
    const msgUrl = data.messages_url || cfg.conversationsUrl || "";
    let left = "";
    if (msgUrl) {
      left += iconLink(
        msgUrl,
        i18n.openMessages || "Open messages",
        ICO.mail
      );
    }
    if (data.login) {
      left += iconBtn(
        "data-cp-cl-wp",
        i18n.wpProfile || "WP profile",
        ICO.profile
      );
      left += iconBtn(
        "data-cp-cl-reset",
        i18n.resetPassword || "Reset password",
        ICO.reset
      );
    } else {
      left += '<button type="button" class="crm-btn crm-btn--secondary cp-cl-invite" data-cp-cl-login>' + esc(i18n.login || "Give portal access") + "</button>";
    }
    foot.classList.add("is-on");
    foot.innerHTML = '<p class="cp-cl-pane__status" id="cp-cl-status" role="status" aria-live="polite" hidden></p><div class="cp-pane-foot-row"><div class="cp-pane-foot-left">' + left + '</div><button type="button" class="crm-btn crm-btn--primary" id="cp-cl-open-edit">' + esc(i18n.edit || "Edit") + "</button></div>";
    const spent = data.spent || data.revenue || "";
    const tone = data.balance_tone || "";
    const bal = data.balance || i18n.noneNotes || "None yet.";
    const other = data.balance_other ? '<p class="cp-cl-spent-other">' + esc(data.balance_other) + "</p>" : "";
    const notes = data.notes && String(data.notes).trim() ? typedNotes(data.notes) : "";
    bodyEl.innerHTML = '<section class="cp-cl-sec cp-cl-sec--value"><h3>' + esc(i18n.clientValue || i18n.totalSpent || "Client value") + '</h3><p class="cp-cl-spent">' + esc(spent) + '</p><p class="cp-cl-spent-sub' + (tone ? " is-" + esc(tone) : "") + '">' + esc(bal) + "</p>" + other + '</section><section class="cp-cl-sec cp-cl-sec--notes"><h3>' + esc(i18n.notes || "Notes") + '</h3><p class="cp-cl-box ' + (notes ? "cp-cl-notes" : "cp-cl-empty") + '">' + esc(notes || i18n.noneNotes || "None yet.") + '</p></section><section class="cp-cl-sec cp-cl-sec--sessions"><h3>' + esc(i18n.sessions || "Session history") + "</h3>" + sessionLines(data.sessions) + "</section>";
    document.dispatchEvent(
      new CustomEvent("mankai:client-pane", { detail: data })
    );
    if (paneNote) {
      setStatus(paneNote);
      paneNote = "";
    }
  }
  function renderEdit(data) {
    document.getElementById("cp-cl-edit-title").textContent = (i18n.edit || "Edit") + (data.name ? " " + data.name.split(" ")[0] : "");
    const pass = data.login ? '<div class="cp-cl-field"><label>' + esc(i18n.newPassword || "New password") + '</label><input type="password" id="cp-cl-edit-password" placeholder="' + esc(i18n.newPassword || "New password") + '" autocomplete="new-password" /></div><p class="cp-cl-empty">' + esc(i18n.passwordHint || "") + "</p>" : '<p class="cp-cl-empty">' + esc(i18n.noLoginHint || "") + "</p>";
    editBody.innerHTML = '<section class="cp-cl-sec"><h3>' + esc(i18n.person || "Person") + '</h3><div class="cp-cl-row2"><div class="cp-cl-field"><label>' + esc(i18n.first || "First name") + '</label><input id="cp-cl-edit-first" value="' + esc(data.first) + '" placeholder="' + esc(i18n.phFirst || "e.g. Jane") + '" autocomplete="given-name" /></div><div class="cp-cl-field"><label>' + esc(i18n.last || "Last name") + '</label><input id="cp-cl-edit-last" value="' + esc(data.last) + '" placeholder="' + esc(i18n.phLast || "e.g. Smith") + '" autocomplete="family-name" /></div></div><div class="cp-cl-field"><label>' + esc(i18n.email || "Email") + '</label><input id="cp-cl-edit-email" type="email" value="' + esc(data.email) + '" placeholder="' + esc(i18n.phEmail || "jane@example.com") + '" autocomplete="email" /></div><div class="cp-cl-field"><label>' + esc(i18n.phone || "Phone") + '</label><input id="cp-cl-edit-phone" value="' + esc(data.phone) + '" placeholder="' + esc(i18n.phPhone || "(555) 123-4567") + '" autocomplete="tel" /></div></section><section class="cp-cl-sec"><h3>' + esc(i18n.internalNotes || "Internal notes") + '</h3><div class="cp-cl-field"><textarea id="cp-cl-edit-notes" placeholder="' + esc(i18n.phNotes || "Optional notes") + '">' + esc(typedNotes(data.notes)) + '</textarea></div></section><section class="cp-cl-sec"><h3>' + esc(i18n.password || "Password") + "</h3>" + pass + "</section>";
  }
  function renderAdd() {
    addBody.innerHTML = '<section class="cp-cl-sec"><h3>' + esc(i18n.person || "Person") + '</h3><div class="cp-cl-row2"><div class="cp-cl-field"><label>' + esc(i18n.first || "First name") + '</label><input id="cp-cl-add-first" placeholder="' + esc(i18n.phFirst || "e.g. Jane") + '" autocomplete="given-name" /></div><div class="cp-cl-field"><label>' + esc(i18n.last || "Last name") + '</label><input id="cp-cl-add-last" placeholder="' + esc(i18n.phLast || "e.g. Smith") + '" autocomplete="family-name" /></div></div><div class="cp-cl-field"><label>' + esc(i18n.email || "Email") + '</label><input id="cp-cl-add-email" type="email" placeholder="' + esc(i18n.phEmail || "jane@example.com") + '" autocomplete="email" /></div><div class="cp-cl-field"><label>' + esc(i18n.phone || "Phone") + '</label><input id="cp-cl-add-phone" placeholder="' + esc(i18n.phPhone || "(555) 123-4567") + '" autocomplete="tel" /></div></section><section class="cp-cl-sec"><h3>' + esc(i18n.type || "Type") + '</h3><div class="cp-cl-field"><label>' + esc(i18n.thisPerson || "This person is") + '</label><select id="cp-cl-add-type"><option value="client">' + esc(i18n.client || "Client") + '</option><option value="lead">' + esc(i18n.lead || "Lead") + '</option></select></div></section><section class="cp-cl-sec"><h3>' + esc(i18n.internalNotes || "Internal notes") + '</h3><div class="cp-cl-field"><textarea id="cp-cl-add-notes" placeholder="' + esc(i18n.phNotes || "Optional notes") + '"></textarea></div></section>';
  }
  function setUrl(kind, id, extra) {
    try {
      const url = new URL(window.location.href);
      url.searchParams.delete("cp_user_id");
      url.searchParams.delete("cp_view_lead");
      url.searchParams.delete("cp_edit_user");
      url.searchParams.delete("cp_open_add_client");
      if (kind === "user" && id) {
        url.searchParams.set("cp_user_id", String(id));
      }
      if (kind === "lead" && id) {
        url.searchParams.set("cp_view_lead", String(id));
      }
      if (extra === "add") {
        url.searchParams.set("cp_open_add_client", "1");
      }
      window.history.replaceState(
        window.history.state,
        "",
        url.toString()
      );
    } catch (e) {
    }
  }
  function openPerson(kind, id, thenEdit) {
    openKind = kind;
    openId = id;
    root.classList.add("is-on");
    root.setAttribute("aria-hidden", "false");
    syncChrome();
    setUrl(kind, id);
    post("mankai_portal_client_hub_get", { kind, id }).then(function(d) {
      if (!d || !d.success || !d.data) {
        toast(
          d && d.data && d.data.message || i18n.failed,
          "error"
        );
        return;
      }
      renderPane(d.data);
      if (thenEdit) {
        openEdit();
      }
    }).catch(function() {
      toast(i18n.failed, "error");
    });
  }
  function closeView() {
    if (editOpen || addOpen) {
      return;
    }
    openKind = "";
    openId = 0;
    current = null;
    root.classList.remove("is-on");
    root.setAttribute("aria-hidden", "true");
    syncChrome();
    setUrl("", 0);
  }
  function openAdd() {
    addOpen = true;
    addRoot.classList.add("is-on");
    addRoot.setAttribute("aria-hidden", "false");
    syncChrome();
    renderAdd();
    setUrl(openKind, openId, "add");
  }
  function closeAdd() {
    addOpen = false;
    addRoot.classList.remove("is-on");
    addRoot.setAttribute("aria-hidden", "true");
    syncChrome();
    setUrl(openKind, openId);
  }
  function openEdit() {
    if (!current) {
      return;
    }
    editOpen = true;
    editRoot.classList.add("is-on");
    editRoot.setAttribute("aria-hidden", "false");
    syncChrome();
    renderEdit(current);
  }
  function closeEdit() {
    editOpen = false;
    editRoot.classList.remove("is-on");
    editRoot.setAttribute("aria-hidden", "true");
    syncChrome();
  }
  function reloadTo(kind, id) {
    const url = new URL(window.location.href);
    url.searchParams.delete("cp_open_add_client");
    url.searchParams.delete("cp_edit_user");
    url.searchParams.delete("cp_user_id");
    url.searchParams.delete("cp_view_lead");
    if (kind === "user") {
      url.searchParams.set("cp_user_id", String(id));
    }
    if (kind === "lead") {
      url.searchParams.set("cp_view_lead", String(id));
    }
    window.location.href = url.toString();
  }
  document.addEventListener("click", function(e) {
    const tr = e.target instanceof Element ? e.target.closest(
      "#cp-clients-hub-table tr[data-kind][data-id]"
    ) : null;
    if (!tr) {
      return;
    }
    openPerson(
      tr.getAttribute("data-kind"),
      parseInt(tr.getAttribute("data-id"), 10) || 0
    );
  });
  document.addEventListener("cp:live-swap", syncChrome);
  const viewClose = document.getElementById("cp-cl-drawer-close");
  if (viewClose) {
    viewClose.addEventListener("click", function(e) {
      e.stopPropagation();
      closeView();
    });
  }
  document.getElementById("cp-cl-scrim").addEventListener("click", closeView);
  document.getElementById("cp-cl-add-scrim").addEventListener("click", closeAdd);
  document.getElementById("cp-cl-edit-scrim").addEventListener("click", closeEdit);
  document.getElementById("cp-cl-add-cancel").addEventListener("click", closeAdd);
  document.getElementById("cp-cl-edit-cancel").addEventListener("click", closeEdit);
  if (newBtn) {
    newBtn.addEventListener("click", function(e) {
      e.stopPropagation();
      openAdd();
    });
  }
  document.addEventListener(
    "click",
    function(e) {
      const trigger = e.target instanceof Element ? e.target.closest("[data-cp-open-add-client]") : null;
      if (!trigger) {
        return;
      }
      e.stopPropagation();
      if (!trigger.hasAttribute("href")) {
        e.preventDefault();
        openAdd();
      }
    },
    true
  );
  foot.addEventListener("click", function(e) {
    if (e.target.closest("#cp-cl-open-edit")) {
      openEdit();
      return;
    }
    if (e.target.closest("[data-cp-cl-wp]") && current && current.wp_profile_url) {
      window.open(current.wp_profile_url, "_blank", "noopener");
      return;
    }
    if (e.target.closest("[data-cp-cl-reset-cancel]")) {
      hideResetConfirm();
      return;
    }
    if (e.target.closest("[data-cp-cl-reset-go]")) {
      sendPasswordReset(foot.querySelector("[data-cp-cl-reset]"));
      return;
    }
    const resetBtn = e.target.closest("[data-cp-cl-reset]");
    if (resetBtn && current && current.kind === "user") {
      if (resetBtn.disabled) {
        return;
      }
      if (resetBtn.classList.contains("is-on")) {
        hideResetConfirm();
        return;
      }
      showResetConfirm();
      return;
    }
    if (e.target.closest("[data-cp-cl-login]") && current && current.kind === "lead") {
      givePortalAccess(current.id, false);
    }
  });
  function givePortalAccess(leadId, confirmed) {
    post("mankai_portal_client_hub_grant_login", {
      id: leadId,
      confirmed: confirmed ? "1" : ""
    }).then(function(d) {
      const data = d && d.data ? d.data : null;
      if (d && d.success && data && data.confirm) {
        return window.mankaiPortalDialog.confirm({
          title: data.confirm.title,
          message: data.confirm.message,
          confirmLabel: data.confirm.ok,
          cancelLabel: data.confirm.cancel
        }).then(function(ok) {
          if (ok) {
            givePortalAccess(leadId, true);
          }
        });
      }
      if (!d || !d.success || !data) {
        toast(data && data.message || i18n.failed, "error");
        return null;
      }
      toast(data.message);
      paneNote = data.message;
      openPerson(data.kind, data.id);
      return null;
    }).catch(function() {
      toast(i18n.failed, "error");
    });
  }
  document.getElementById("cp-cl-edit-save").addEventListener("click", function() {
    if (!current) {
      return;
    }
    post("mankai_portal_client_hub_save", {
      kind: current.kind,
      id: current.id,
      first: (document.getElementById("cp-cl-edit-first") || {}).value || "",
      last: (document.getElementById("cp-cl-edit-last") || {}).value || "",
      email: (document.getElementById("cp-cl-edit-email") || {}).value || "",
      phone: (document.getElementById("cp-cl-edit-phone") || {}).value || "",
      notes: (document.getElementById("cp-cl-edit-notes") || {}).value || "",
      password: (document.getElementById("cp-cl-edit-password") || {}).value || ""
    }).then(function(d) {
      if (!d || !d.success || !d.data) {
        toast(
          d && d.data && d.data.message || i18n.failed,
          "error"
        );
        return;
      }
      toast(i18n.saved);
      closeEdit();
      renderPane(d.data);
    }).catch(function() {
      toast(i18n.failed, "error");
    });
  });
  document.getElementById("cp-cl-add-save").addEventListener("click", function() {
    const first = (document.getElementById("cp-cl-add-first") || {}).value || "";
    const last = (document.getElementById("cp-cl-add-last") || {}).value || "";
    const email = (document.getElementById("cp-cl-add-email") || {}).value || "";
    if (!email || !(first + last).trim()) {
      toast(i18n.needNameEmail, "error");
      return;
    }
    post("mankai_portal_client_hub_create", {
      type: (document.getElementById("cp-cl-add-type") || {}).value || "client",
      first,
      last,
      email,
      phone: (document.getElementById("cp-cl-add-phone") || {}).value || "",
      notes: (document.getElementById("cp-cl-add-notes") || {}).value || ""
    }).then(function(d) {
      if (!d || !d.success || !d.data) {
        toast(
          d && d.data && d.data.message || i18n.failed,
          "error"
        );
        return;
      }
      toast(i18n.created);
      window.mankaiPortalUnsavedGuard.saved(addRoot);
      reloadTo(d.data.kind, d.data.id);
    }).catch(function() {
      toast(i18n.failed, "error");
    });
  });
  document.addEventListener("keydown", function(e) {
    if (e.key !== "Escape") {
      return;
    }
    if (editOpen) {
      closeEdit();
    } else if (addOpen) {
      closeAdd();
    } else if (openId) {
      closeView();
    }
  });
  if (cfg.openKind && cfg.openId) {
    openPerson(cfg.openKind, cfg.openId, !!cfg.openEdit);
  } else if (cfg.openAdd) {
    openAdd();
  }
})();
