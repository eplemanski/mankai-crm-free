window.MankaiConvPageHost.register("workspace", function(host) {
  "use strict";
  const root = document.querySelector("[data-cp-conv-workspace]");
  const rowsEl = root ? root.querySelector("[data-cp-conv-rows]") : null;
  const detail = root ? root.querySelector("[data-cp-conv-detail]") : null;
  let poller = null;
  const tokenRe = /\{[a-z0-9_]+\}/i;
  let qrDocBound = false;
  function cw(key, fallback) {
    const words = window.mankaiConversationWords || {};
    return words[key] || fallback;
  }
  if (!root) {
    return;
  }
  host.keep({ stop: () => stopPoller(true) });
  function restRoot() {
    const poll = window.mankaiConversationPoll || {};
    return String(
      poll.restRoot || root.getAttribute("data-rest") || ""
    );
  }
  function nonce() {
    const poll = window.mankaiConversationPoll || {};
    return String(poll.nonce || root.getAttribute("data-nonce") || "");
  }
  function headers(json) {
    const h = { "X-WP-Nonce": nonce() };
    if (json) {
      h["Content-Type"] = "application/json";
    }
    return h;
  }
  function join(path, query) {
    const base = restRoot().replace(/\/?$/, "/");
    let url = base + String(path || "").replace(/^\//, "");
    if (query) {
      url += (url.indexOf("?") === -1 ? "?" : "&") + query;
    }
    return url;
  }
  function selectedId() {
    return parseInt(root.getAttribute("data-selected") || "0", 10) || 0;
  }
  function bucket() {
    return String(root.getAttribute("data-bucket") || "needs_reply");
  }
  function search() {
    return String(root.getAttribute("data-search") || "");
  }
  function listUrl() {
    return String(root.getAttribute("data-list-url") || "");
  }
  function isAdminStaffHost(href) {
    try {
      const u = href instanceof URL ? href : new URL(
        href || window.location.href,
        window.location.href
      );
      if ((u.searchParams.get("page") || "") === "mankai") {
        return true;
      }
      return /admin\.php$/i.test(u.pathname || "");
    } catch (e) {
      return false;
    }
  }
  function conversationIdFromLocation(href) {
    try {
      const u = new URL(
        href || window.location.href,
        window.location.href
      );
      let route = "";
      try {
        route = decodeURIComponent(
          u.searchParams.get("route") || ""
        );
      } catch (e2) {
        route = String(u.searchParams.get("route") || "");
      }
      const rm = String(route).match(/^conversations\/(\d+)/);
      if (rm) {
        return parseInt(rm[1], 10) || 0;
      }
      const q = parseInt(u.searchParams.get("conversation") || "0", 10) || 0;
      if (q) {
        return q;
      }
      const m = String(u.pathname || "").match(
        /\/conversations\/(\d+)/
      );
      return m ? parseInt(m[1], 10) : 0;
    } catch (e) {
      return 0;
    }
  }
  function stopPoller(leave) {
    if (leave && poller && typeof poller.leave === "function") {
      poller.leave();
    }
    if (poller && typeof poller.stop === "function") {
      poller.stop();
    }
    poller = null;
  }
  function bindThread() {
    if (!root || !root.isConnected) {
      return;
    }
    stopPoller();
    const thread = root.querySelector("[data-cp-conv-thread]");
    if (!thread) {
      return;
    }
    let csrf = "";
    const pane = root.querySelector(".cp-conv-workspace__pane");
    if (pane) {
      csrf = String(pane.getAttribute("data-csrf") || "");
    }
    if (window.mankaiConversationPoll) {
      window.mankaiConversationPoll.csrf = csrf;
      window.mankaiConversationPoll.conversationId = parseInt(
        thread.getAttribute("data-conversation-id") || "0",
        10
      ) || 0;
    }
    if (window.mankaiConversationPoller && typeof window.mankaiConversationPoller.bindStaffThread === "function") {
      poller = window.mankaiConversationPoller.bindStaffThread(thread);
    }
    bindComposer();
    bindCardComposer();
    bindDrawer();
  }
  function setMode(form, mode) {
    mode = mode === "note" ? "note" : "message";
    form.setAttribute("data-composer-mode", mode);
    form.classList.toggle("is-note", mode === "note");
    form.classList.toggle("is-reply", mode === "message");
    const banner = form.querySelector(
      ".composer__note-banner, .composer__notehint"
    );
    if (banner && banner.classList.contains("composer__note-banner")) {
      banner.hidden = mode !== "note";
    }
    const input = form.querySelector("#cp-conv-reply-body");
    if (input) {
      const replyPh = input.getAttribute("data-placeholder-reply") || "Write a reply\u2026";
      const notePh = input.getAttribute("data-placeholder-note") || "Write an internal note\u2026";
      input.placeholder = mode === "note" ? notePh : replyPh;
    }
    const send = form.querySelector("[data-cp-conv-kind]");
    if (send) {
      send.setAttribute(
        "data-cp-conv-kind",
        mode === "note" ? "note" : "message"
      );
      send.setAttribute(
        "aria-label",
        mode === "note" ? cw("addNote", "Add note") : cw("sendReply", "Send reply")
      );
    }
    const buttons = form.querySelectorAll(".composer__mode");
    let i;
    for (i = 0; i < buttons.length; i++) {
      const on = buttons[i].getAttribute("data-composer-mode") === mode;
      buttons[i].classList.toggle("is-active", on);
      buttons[i].setAttribute("aria-pressed", on ? "true" : "false");
    }
  }
  function bindComposer() {
    const form = document.getElementById("cp-conv-reply");
    if (!form || form.getAttribute("data-cp-ws-bound") === "1") {
      return;
    }
    form.setAttribute("data-cp-ws-bound", "1");
    form.addEventListener("click", function(ev) {
      const btn = ev.target && ev.target.closest ? ev.target.closest(".composer__mode") : null;
      if (!btn) {
        return;
      }
      ev.preventDefault();
      setMode(form, btn.getAttribute("data-composer-mode"));
    });
    form.addEventListener(
      "submit",
      function(ev) {
        const input = document.getElementById("cp-conv-reply-body");
        const text = input ? String(input.value || "") : "";
        if (tokenRe.test(text)) {
          ev.preventDefault();
          ev.stopImmediatePropagation();
          const err = document.getElementById(
            "cp-conv-reply-error"
          );
          if (err) {
            err.hidden = false;
            err.textContent = cw(
              "replyToken",
              "This reply still contains an unresolved {token}. Resolve or remove it before sending."
            );
          }
        }
      },
      true
    );
    function showComposerError(msg) {
      const err = document.getElementById("cp-conv-reply-error");
      if (!err) {
        return;
      }
      err.hidden = !msg;
      err.textContent = msg || "";
    }
    function closeQrMenu() {
      const menu = form.querySelector("[data-cp-conv-qr-menu]");
      const toggle = form.querySelector("[data-cp-conv-qr-toggle]");
      if (menu) {
        menu.hidden = true;
      }
      if (toggle) {
        toggle.setAttribute("aria-expanded", "false");
      }
    }
    function insertQuickResponse(id) {
      id = String(id || "");
      if (!id) {
        return;
      }
      const input = document.getElementById("cp-conv-reply-body");
      showComposerError("");
      fetch(
        join("conversations/" + selectedId() + "/quick-response"),
        {
          method: "POST",
          credentials: "same-origin",
          headers: headers(true),
          body: JSON.stringify({ template: id })
        }
      ).then(function(res) {
        return res.json().then(function(data) {
          return { res, data };
        });
      }).then(function(got) {
        const data = got && got.data ? got.data : {};
        const body = String(data.body || "");
        if (data.unresolved || tokenRe.test(body)) {
          if (input) {
            input.value = "";
          }
          showComposerError(
            cw(
              "templateToken",
              "That template still has an unresolved token and was not inserted."
            )
          );
          return;
        }
        if (input && body) {
          input.value = body;
          input.focus();
          input.dispatchEvent(
            new Event("input", { bubbles: true })
          );
        }
      }).catch(function() {
      });
    }
    form.addEventListener("click", function(ev) {
      const toggle = ev.target && ev.target.closest ? ev.target.closest("[data-cp-conv-qr-toggle]") : null;
      if (toggle && form.contains(toggle)) {
        ev.preventDefault();
        const menu = form.querySelector("[data-cp-conv-qr-menu]");
        if (!menu) {
          return;
        }
        const open = menu.hidden;
        menu.hidden = !open;
        toggle.setAttribute("aria-expanded", open ? "true" : "false");
        return;
      }
      const item = ev.target && ev.target.closest ? ev.target.closest("[data-cp-conv-qr]") : null;
      if (item && form.contains(item)) {
        ev.preventDefault();
        closeQrMenu();
        insertQuickResponse(item.getAttribute("data-cp-conv-qr"));
        return;
      }
      const nudge = ev.target && ev.target.closest ? ev.target.closest("[data-cp-conv-nudge-open]") : null;
      if (nudge && form.contains(nudge)) {
        ev.preventDefault();
        const cards = root.querySelectorAll(
          "[data-cp-conv-card-nudge]"
        );
        const last = cards.length ? cards[cards.length - 1] : null;
        if (last && !last.disabled) {
          last.click();
          return;
        }
        showComposerError(
          last ? cw(
            "nudgeAgain",
            "That action cannot be nudged again yet."
          ) : cw("nudgeNone", "No open action to nudge.")
        );
      }
    });
    if (!qrDocBound) {
      qrDocBound = true;
      host.on(document, "pointerdown", function(ev) {
        const live = document.getElementById("cp-conv-reply");
        if (!live) {
          return;
        }
        const wrap = live.querySelector(".composer__qr-wrap");
        if (wrap && ev.target && !wrap.contains(ev.target)) {
          const menu = live.querySelector("[data-cp-conv-qr-menu]");
          const toggle = live.querySelector(
            "[data-cp-conv-qr-toggle]"
          );
          if (menu) {
            menu.hidden = true;
          }
          if (toggle) {
            toggle.setAttribute("aria-expanded", "false");
          }
        }
      });
    }
  }
  function bindCardComposer() {
    const panel = root.querySelector("[data-cp-conv-card-composer]");
    const openBtn = root.querySelector("[data-cp-conv-add-action]");
    if (!panel || !openBtn || panel.getAttribute("data-bound") === "1") {
      return;
    }
    panel.setAttribute("data-bound", "1");
    const objectEl = panel.querySelector("[data-cp-card-object]");
    const milestoneWrap = panel.querySelector(
      "[data-cp-card-milestone-wrap]"
    );
    const milestoneEl = panel.querySelector("[data-cp-card-milestone]");
    const milestonePrompt = () => new Option(
      cw("milestoneOption", "Choose which milestone invoice\u2026"),
      ""
    );
    const invoiceWrap = panel.querySelector(
      "[data-cp-card-invoice-wrap]"
    );
    const invoiceList = panel.querySelector("[data-cp-card-invoices]");
    const stateEl = panel.querySelector("[data-cp-card-state]");
    const authEl = panel.querySelector("[data-cp-card-auth]");
    const sendEl = panel.querySelector("[data-cp-card-send]");
    const nextEl = panel.querySelector("[data-cp-card-next]");
    const urlWrap = panel.querySelector("[data-cp-card-url-wrap]");
    const stepsRoot = panel.querySelector("[data-cp-card-steps]");
    const step2Title = panel.querySelector("[data-cp-card-step2-title]");
    let objectBag = {};
    let currentStep = 1;
    function stepEl(n) {
      return panel.querySelector('[data-cp-card-step="' + n + '"]');
    }
    function setStepTitle(n, text) {
      if (n === 2 && step2Title && text) {
        step2Title.textContent = text;
      }
    }
    function showStep(n, open) {
      const el = stepEl(n);
      if (!el) {
        return;
      }
      if (open) {
        el.hidden = false;
        el.classList.add("is-open");
        el.classList.remove("is-done");
      } else if (!el.classList.contains("is-done")) {
        el.hidden = true;
        el.classList.remove("is-open");
      }
    }
    function completeStep(n, summary) {
      const el = stepEl(n);
      const sum = panel.querySelector(
        '[data-cp-card-step-summary="' + n + '"]'
      );
      const edit = panel.querySelector(
        '[data-cp-card-edit-step="' + n + '"]'
      );
      if (el) {
        el.hidden = false;
        el.classList.remove("is-open");
        el.classList.add("is-done");
      }
      if (sum) {
        sum.hidden = !summary;
        sum.textContent = summary || "";
      }
      if (edit) {
        edit.hidden = false;
      }
    }
    function reopenStep(n) {
      let i;
      for (i = n; i <= 3; i++) {
        const el = stepEl(i);
        const sum = panel.querySelector(
          '[data-cp-card-step-summary="' + i + '"]'
        );
        const edit = panel.querySelector(
          '[data-cp-card-edit-step="' + i + '"]'
        );
        if (sum) {
          sum.hidden = true;
          sum.textContent = "";
        }
        if (edit) {
          edit.hidden = true;
        }
        if (el) {
          el.classList.remove("is-done");
          if (i === n) {
            el.hidden = false;
            el.classList.add("is-open");
          } else {
            el.hidden = true;
            el.classList.remove("is-open");
          }
        }
      }
      currentStep = n;
      if (stepsRoot) {
        stepsRoot.setAttribute("data-step", String(n));
      }
      syncFooter();
      if (n < 3) {
        setSend(false, "");
      }
    }
    function syncFooter() {
      if (nextEl) {
        nextEl.hidden = currentStep !== 2;
      }
      if (sendEl) {
        sendEl.hidden = currentStep !== 3;
      }
    }
    function goToStep(n) {
      currentStep = n;
      if (stepsRoot) {
        stepsRoot.setAttribute("data-step", String(n));
      }
      showStep(n, true);
      syncFooter();
      if (n === 3) {
        preview();
      }
    }
    function actionLabel() {
      const el = selectedTypeEl();
      if (!el) {
        return "";
      }
      const lab = el.closest("label");
      const text = lab ? lab.querySelector(".cp-conv-card-modal__choice-label") : null;
      return text ? String(text.textContent || "").trim() : selectedType();
    }
    function selectedInvoiceLabel() {
      const checked = panel.querySelector(
        "[data-cp-card-invoices] input:checked"
      );
      if (!checked) {
        return "";
      }
      const lab = checked.closest("label");
      const text = lab ? lab.querySelector(".cp-conv-card-modal__choice-label") : null;
      return text ? String(text.textContent || "").trim() : "";
    }
    function sessionId() {
      const fromPanel = parseInt(
        panel.getAttribute("data-cp-card-session") || "0",
        10
      ) || 0;
      if (fromPanel) {
        return fromPanel;
      }
      const chat = document.getElementById("cp-job-chat");
      return chat ? parseInt(
        chat.getAttribute("data-cp-session-id") || "0",
        10
      ) || 0 : 0;
    }
    function isSessionMode() {
      return sessionId() > 0 || panel.classList.contains("cp-conv-card-modal--session");
    }
    function selectedType() {
      const checked = panel.querySelector(
        "[data-cp-card-types] input:checked"
      );
      return checked ? String(checked.value || "") : "";
    }
    function selectedTypeEl() {
      return panel.querySelector("[data-cp-card-types] input:checked");
    }
    function selectedNotify() {
      const checked = panel.querySelector(
        "[data-cp-card-notify-list] input:checked"
      );
      return checked ? String(checked.value || "now") : "now";
    }
    function decodeHtml(value) {
      const box = document.createElement("textarea");
      box.innerHTML = String(value || "");
      return box.value;
    }
    function parseObjects(el) {
      if (!el) {
        return [];
      }
      const raw = el.getAttribute("data-objects") || "[]";
      try {
        const parsed = JSON.parse(raw);
        return parsed && parsed.length ? parsed : [];
      } catch (err) {
        return [];
      }
    }
    function setSend(on, reason) {
      if (!sendEl) {
        return;
      }
      sendEl.disabled = !on;
      sendEl.title = reason || "";
    }
    function selectedObject() {
      const id = objectEl ? parseInt(objectEl.value || "0", 10) : 0;
      return id && objectBag[id] ? objectBag[id] : null;
    }
    function hideMilestone() {
      if (milestoneWrap) {
        milestoneWrap.hidden = true;
      }
      if (milestoneEl) {
        milestoneEl.replaceChildren(milestonePrompt());
        milestoneEl.value = "";
      }
    }
    function hideInvoices() {
      if (invoiceWrap) {
        invoiceWrap.hidden = true;
      }
      if (invoiceList) {
        invoiceList.innerHTML = "";
      }
    }
    function resolvedObjectId() {
      const obj = selectedObject();
      if (obj && obj.needs_milestone) {
        return milestoneEl ? parseInt(milestoneEl.value || "0", 10) : 0;
      }
      return objectEl ? parseInt(objectEl.value || "0", 10) : 0;
    }
    function resolvedProjectId() {
      const obj = selectedObject();
      if (obj && obj.needs_milestone) {
        return parseInt(objectEl.value || "0", 10) || 0;
      }
      return isSessionMode() ? sessionId() : 0;
    }
    function rememberObjects(list) {
      objectBag = {};
      let i;
      for (i = 0; i < list.length; i++) {
        objectBag[list[i].id] = list[i];
      }
    }
    function usableObjects(list) {
      return (list || []).filter(function(row) {
        return row && row.usable !== false;
      });
    }
    function setObjectId(id) {
      if (objectEl) {
        objectEl.value = id ? String(id) : "";
      }
    }
    function renderInvoiceChoices(list) {
      hideMilestone();
      if (!invoiceWrap || !invoiceList) {
        return;
      }
      invoiceList.innerHTML = "";
      const usable = usableObjects(list);
      if (!usable.length) {
        invoiceWrap.hidden = true;
        setObjectId(0);
        return;
      }
      invoiceWrap.hidden = false;
      let i;
      for (i = 0; i < usable.length; i++) {
        const label = document.createElement("label");
        label.className = "cp-conv-card-modal__choice";
        const input = document.createElement("input");
        input.type = "radio";
        input.name = "cp-card-invoice";
        input.value = String(usable[i].id);
        if (usable.length === 1) {
          input.checked = true;
          setObjectId(usable[i].id);
        }
        input.addEventListener("change", function() {
          setObjectId(parseInt(this.value || "0", 10) || 0);
          completeStep(2, selectedInvoiceLabel() || "Invoice");
          goToStep(3);
        });
        const ui = document.createElement("span");
        ui.className = "cp-conv-card-modal__choice-ui";
        ui.innerHTML = '<span class="cp-conv-card-modal__choice-dot" aria-hidden="true"></span><span class="cp-conv-card-modal__choice-label"></span>';
        ui.querySelector(
          ".cp-conv-card-modal__choice-label"
        ).textContent = decodeHtml(
          usable[i].label || "Invoice #" + usable[i].id
        );
        label.appendChild(input);
        label.appendChild(ui);
        invoiceList.appendChild(label);
      }
      if (usable.length !== 1) {
        setObjectId(0);
      }
    }
    function applySessionObjects(list) {
      rememberObjects(list);
      hideMilestone();
      const type = selectedType();
      const usable = usableObjects(list);
      completeStep(1, actionLabel());
      if (type === "pay_invoice") {
        setStepTitle(
          2,
          cw("whichInvoice", "Which invoice do you want to pay?")
        );
        renderInvoiceChoices(usable);
        if (usable.length === 1) {
          completeStep(
            2,
            decodeHtml(usable[0].label || "Invoice")
          );
          goToStep(3);
          return;
        }
        if (usable.length > 1) {
          goToStep(2);
          return;
        }
        hideInvoices();
        setObjectId(0);
        goToStep(3);
        return;
      }
      hideInvoices();
      setObjectId(usable.length ? usable[0].id : 0);
      goToStep(3);
    }
    function syncMilestone() {
      const obj = selectedObject();
      if (!obj || !obj.needs_milestone) {
        hideMilestone();
        preview();
        return;
      }
      const list = obj.milestone_invoices || [];
      if (milestoneWrap) {
        milestoneWrap.hidden = false;
      }
      if (milestoneEl) {
        milestoneEl.replaceChildren(milestonePrompt());
        for (let i = 0; i < list.length; i++) {
          const opt = document.createElement("option");
          opt.value = String(list[i].id);
          opt.textContent = list[i].usable ? list[i].label : cw(
            "milestoneUnavailable",
            "%s, not available"
          ).replace("%s", list[i].label);
          opt.disabled = !list[i].usable;
          milestoneEl.appendChild(opt);
        }
      }
      preview();
    }
    function preview() {
      const type = selectedType();
      if (!type) {
        setSend(false, "");
        return;
      }
      const objectId = resolvedObjectId();
      if (isSessionMode() && type === "pay_invoice" && !objectId) {
        if (stateEl) {
          stateEl.hidden = false;
          stateEl.textContent = cw(
            "whichInvoice",
            "Which invoice do you want to pay?"
          );
        }
        setSend(
          false,
          cw("whichInvoice", "Which invoice do you want to pay?")
        );
        return;
      }
      const obj = selectedObject();
      if (obj && obj.needs_milestone && !objectId) {
        if (stateEl) {
          stateEl.hidden = false;
          stateEl.textContent = obj.milestone_invoices && obj.milestone_invoices.length ? cw(
            "milestoneChoose",
            "Choose which milestone invoice."
          ) : cw(
            "milestoneNone",
            "This job has no milestone invoices yet."
          );
        }
        setSend(
          false,
          cw("milestoneChoose", "Choose which milestone invoice.")
        );
        return;
      }
      const url = panel.querySelector("[data-cp-card-url]");
      const body = {
        action_type: type,
        object_id: objectId,
        project_id: resolvedProjectId(),
        cta_url: url ? String(url.value || "") : ""
      };
      if (sessionId()) {
        body.session_id = sessionId();
      }
      fetch(join("conversations/" + selectedId() + "/card-preview"), {
        method: "POST",
        credentials: "same-origin",
        headers: headers(true),
        body: JSON.stringify(body)
      }).then(function(res) {
        return res.json();
      }).then(function(data) {
        data = data || {};
        if (stateEl) {
          stateEl.hidden = true;
          stateEl.textContent = "";
        }
        if (authEl) {
          authEl.hidden = !data.auth_message;
          authEl.textContent = data.auth_message || "";
        }
        setSend(
          !!data.ok,
          data.reason || data.auth_message || ""
        );
      }).catch(function() {
        setSend(
          false,
          cw("previewFail", "Could not preview this action.")
        );
      });
    }
    function onTypeChange() {
      const type = selectedType();
      if (urlWrap) {
        urlWrap.hidden = type !== "custom";
      }
      if (isSessionMode()) {
        applySessionObjects(parseObjects(selectedTypeEl()));
        return;
      }
      completeStep(1, actionLabel());
      if (type === "custom") {
        setStepTitle(2, cw("destinationUrl", "Destination URL"));
        hideMilestone();
        hideInvoices();
        if (objectEl) {
          objectEl.value = "";
        }
        goToStep(2);
        preview();
        return;
      }
      if (!objectEl) {
        goToStep(3);
        return;
      }
      setStepTitle(2, cw("whatFor", "What is it for?"));
      objectEl.disabled = true;
      if (objectEl.tagName === "SELECT") {
        objectEl.innerHTML = '<option value="">' + cw("chooseOne", "Choose one\u2026") + "</option>";
      } else {
        objectEl.value = "";
      }
      objectBag = {};
      hideMilestone();
      hideInvoices();
      if (!type) {
        preview();
        return;
      }
      let qs = "type=" + encodeURIComponent(type);
      if (sessionId()) {
        qs += "&session_id=" + encodeURIComponent(String(sessionId()));
      }
      goToStep(2);
      fetch(
        join("conversations/" + selectedId() + "/card-objects?" + qs),
        {
          credentials: "same-origin",
          headers: headers(false)
        }
      ).then(function(res) {
        return res.json();
      }).then(function(data) {
        const list = data && data.objects || [];
        let i;
        rememberObjects(list);
        if (objectEl.tagName === "SELECT") {
          for (i = 0; i < list.length; i++) {
            const opt = document.createElement("option");
            opt.value = String(list[i].id);
            opt.textContent = list[i].usable ? list[i].label : cw(
              "milestoneUnavailable",
              "%s, not available"
            ).replace("%s", list[i].label);
            opt.disabled = !list[i].usable;
            objectEl.appendChild(opt);
          }
          objectEl.disabled = false;
        }
        syncMilestone();
      }).catch(function() {
        preview();
      });
    }
    function resetForm() {
      const radios = panel.querySelectorAll(
        "[data-cp-card-types] input"
      );
      let r;
      for (r = 0; r < radios.length; r++) {
        radios[r].checked = false;
      }
      const notifyNow = panel.querySelector(
        '[data-cp-card-notify-list] input[value="now"]'
      );
      if (notifyNow) {
        notifyNow.checked = true;
      }
      const title = panel.querySelector("[data-cp-card-title]");
      if (title) {
        title.value = "";
      }
      const body = panel.querySelector("[data-cp-card-body]");
      if (body) {
        body.value = "";
      }
      const due = panel.querySelector("[data-cp-card-due]");
      if (due) {
        due.value = "";
      }
      const url = panel.querySelector("[data-cp-card-url]");
      if (url) {
        url.value = "";
      }
      setObjectId(0);
      hideMilestone();
      hideInvoices();
      reopenStep(1);
      if (stateEl) {
        stateEl.hidden = true;
        stateEl.textContent = "";
      }
      if (authEl) {
        authEl.hidden = true;
        authEl.textContent = "";
      }
      setSend(false, "");
    }
    function openPanel() {
      resetForm();
      panel.hidden = false;
      const first = panel.querySelector(
        "[data-cp-card-types] input, [data-cp-card-empty]"
      );
      if (first) {
        window.setTimeout(function() {
          if (first.focus) {
            first.focus();
          }
        }, 0);
      }
    }
    function closePanel() {
      panel.hidden = true;
      hideMilestone();
      hideInvoices();
      if (openBtn) {
        openBtn.focus();
      }
    }
    openBtn.addEventListener("click", function() {
      if (panel.hidden) {
        openPanel();
      } else {
        closePanel();
      }
    });
    const cancels = panel.querySelectorAll("[data-cp-card-cancel]");
    panel.addEventListener("click", function(ev) {
      if (ev.target === panel) {
        closePanel();
      }
    });
    let c;
    for (c = 0; c < cancels.length; c++) {
      cancels[c].addEventListener("click", function() {
        closePanel();
      });
    }
    panel.addEventListener("keydown", function(ev) {
      if (ev.key === "Escape") {
        ev.stopPropagation();
        closePanel();
      }
    });
    const typeInputs = panel.querySelectorAll(
      "[data-cp-card-types] input"
    );
    let t;
    for (t = 0; t < typeInputs.length; t++) {
      typeInputs[t].addEventListener("change", onTypeChange);
    }
    const edits = panel.querySelectorAll("[data-cp-card-edit-step]");
    let e;
    for (e = 0; e < edits.length; e++) {
      edits[e].addEventListener("click", function() {
        const n = parseInt(
          this.getAttribute("data-cp-card-edit-step") || "1",
          10
        ) || 1;
        reopenStep(n);
      });
    }
    if (objectEl) {
      objectEl.addEventListener("change", function() {
        syncMilestone();
        if (!isSessionMode() && resolvedObjectId()) {
          const opt = objectEl.options && objectEl.options[objectEl.selectedIndex];
          completeStep(
            2,
            opt ? String(opt.textContent || "").trim() : ""
          );
          goToStep(3);
        }
      });
    }
    if (milestoneEl) {
      milestoneEl.addEventListener("change", function() {
        preview();
        if (resolvedObjectId()) {
          const mopt = milestoneEl.options && milestoneEl.options[milestoneEl.selectedIndex];
          completeStep(
            2,
            mopt ? String(mopt.textContent || "").trim() : ""
          );
          goToStep(3);
        }
      });
    }
    const urlEl = panel.querySelector("[data-cp-card-url]");
    if (urlEl) {
      urlEl.addEventListener("input", preview);
    }
    if (nextEl) {
      nextEl.addEventListener("click", function() {
        const type = selectedType();
        if (type === "custom") {
          const url = panel.querySelector("[data-cp-card-url]");
          completeStep(
            2,
            url && url.value ? String(url.value) : cw("customLink", "Custom link")
          );
          goToStep(3);
          return;
        }
        if (resolvedObjectId()) {
          completeStep(2, selectedInvoiceLabel() || actionLabel());
          goToStep(3);
        }
      });
    }
    try {
      const addType = new URLSearchParams(window.location.search).get(
        "cp_conv_add"
      );
      if (addType === "custom") {
        openPanel();
        const custom = panel.querySelector(
          '[data-cp-card-types] input[value="custom"]'
        );
        if (custom) {
          custom.checked = true;
          onTypeChange();
        }
      }
    } catch (e2) {
    }
    if (sendEl) {
      sendEl.addEventListener("click", function() {
        if (sendEl.disabled) {
          return;
        }
        const url = panel.querySelector("[data-cp-card-url]");
        const payload = {
          action_type: selectedType(),
          object_id: resolvedObjectId(),
          project_id: resolvedProjectId(),
          title: (panel.querySelector("[data-cp-card-title]") || {}).value || "",
          body: (panel.querySelector("[data-cp-card-body]") || {}).value || "",
          cta_label: "",
          cta_url: url ? String(url.value || "") : "",
          due_at: (panel.querySelector("[data-cp-card-due]") || {}).value || "",
          notify_mode: selectedNotify()
        };
        if (sessionId()) {
          payload.session_id = sessionId();
        }
        fetch(join("conversations/" + selectedId() + "/cards"), {
          method: "POST",
          credentials: "same-origin",
          headers: headers(true),
          body: JSON.stringify(payload)
        }).then(function(res) {
          return res.json();
        }).then(function(data) {
          if (!data || !data.ok) {
            const why = data && (data.message || data.preview && data.preview.auth_message || data.reason) || cw(
              "sendActionFail",
              "Could not send that action."
            );
            setSend(false, why);
            if (authEl && data && data.preview && data.preview.auth_message) {
              authEl.hidden = false;
              authEl.textContent = data.preview.auth_message;
            }
            return;
          }
          panel.hidden = true;
          if (poller && typeof poller.poke === "function") {
            poller.poke();
          }
        }).catch(function() {
          setSend(
            false,
            cw(
              "sendActionFail",
              "Could not send that action."
            )
          );
        });
      });
    }
  }
  function bindDrawer() {
    if (!root) {
      return;
    }
    const pane = root.querySelector(".cp-conv-workspace__pane");
    if (!pane || pane.getAttribute("data-cp-ws-bound") === "1") {
      return;
    }
    pane.setAttribute("data-cp-ws-bound", "1");
    const drawer = pane.querySelector("[data-cp-conv-context-drawer]");
    function open(on) {
      if (!drawer) {
        return;
      }
      drawer.hidden = !on;
    }
    pane.addEventListener("click", function(ev) {
      if (ev.target.closest("[data-cp-conv-drawer]")) {
        open(true);
      }
      if (ev.target.closest("[data-cp-conv-drawer-close]")) {
        open(false);
      }
    });
  }
  function markSelected(id) {
    const links = root.querySelectorAll(".conversation-list-row");
    let i;
    for (i = 0; i < links.length; i++) {
      const rowId = parseInt(links[i].getAttribute("data-id") || "0", 10) || 0;
      links[i].classList.toggle("is-selected", rowId === id);
    }
  }
  function conversationUrl(id) {
    const href = listUrl();
    let path;
    try {
      path = href ? new URL(href, window.location.href) : new URL(window.location.href);
    } catch (e) {
      path = new URL(window.location.href);
    }
    if (isAdminStaffHost(path) || isAdminStaffHost(window.location.href)) {
      if (!/admin\.php$/i.test(path.pathname || "")) {
        path.pathname = new URL(window.location.href).pathname;
      }
      path.searchParams.set("page", "mankai");
      if (id) {
        path.searchParams.set(
          "route",
          "conversations/" + String(id)
        );
        path.searchParams.set("conversation", String(id));
      } else {
        path.searchParams.set("route", "conversations");
        path.searchParams.delete("conversation");
      }
    } else if (id) {
      if (/\/conversations\/?$/.test(path.pathname)) {
        path.pathname = path.pathname.replace(/\/?$/, "/") + String(id) + "/";
      } else if (/\/conversations\/\d+\/?$/.test(path.pathname)) {
        path.pathname = path.pathname.replace(
          /\/conversations\/\d+\/?$/,
          "/conversations/" + String(id) + "/"
        );
      } else {
        path.searchParams.set("conversation", String(id));
      }
    } else if (/\/conversations\/\d+\/?$/.test(path.pathname)) {
      path.pathname = path.pathname.replace(
        /\/conversations\/\d+\/?$/,
        "/conversations/"
      );
      path.searchParams.delete("conversation");
    } else {
      path.searchParams.delete("conversation");
    }
    path.searchParams.set("bucket", bucket());
    if (search()) {
      path.searchParams.set("cp_conv_search", search());
    } else {
      path.searchParams.delete("cp_conv_search");
    }
    try {
      const hereSid = new URLSearchParams(window.location.search).get(
        "cp_session_id"
      );
      if (hereSid && id && conversationIdFromLocation(window.location.href) === id) {
        path.searchParams.set("cp_session_id", hereSid);
        const hereAdd = new URLSearchParams(
          window.location.search
        ).get("cp_conv_add");
        if (hereAdd) {
          path.searchParams.set("cp_conv_add", hereAdd);
        }
      }
    } catch (e) {
    }
    return path.pathname + path.search;
  }
  function showDetail(on) {
    root.classList.toggle("is-detail", !!on);
  }
  function loadPane(id, push) {
    id = parseInt(id, 10) || 0;
    if (!id || !detail) {
      return;
    }
    root.setAttribute("data-selected", String(id));
    markSelected(id);
    showDetail(true);
    let paneQuery = "";
    try {
      const locSid = parseInt(
        new URLSearchParams(window.location.search).get(
          "cp_session_id"
        ) || "0",
        10
      ) || 0;
      if (locSid && conversationIdFromLocation(window.location.href) === id) {
        paneQuery = "session_id=" + locSid;
      }
    } catch (e) {
    }
    if (push !== false && window.history && history.pushState) {
      history.pushState(
        { conversation: id, bucket: bucket(), search: search() },
        "",
        conversationUrl(id)
      );
    }
    detail.setAttribute("aria-busy", "true");
    fetch(join("conversations/" + id + "/workspace-pane", paneQuery), {
      credentials: "same-origin",
      headers: headers(false)
    }).then(function(res) {
      return res.json();
    }).then(function(data) {
      detail.setAttribute("aria-busy", "false");
      if (!data || !data.html) {
        return;
      }
      detail.innerHTML = data.html;
      if (window.mankaiConversationPoll && data.csrf) {
        window.mankaiConversationPoll.csrf = data.csrf;
      }
      bindThread();
    }).catch(function() {
      detail.setAttribute("aria-busy", "false");
    });
  }
  function applyList(data) {
    if (!rowsEl || !data) {
      return;
    }
    if (data.counts) {
      const keys = Object.keys(data.counts);
      for (let i = 0; i < keys.length; i++) {
        const link = root.querySelector(
          '.cp-conv-workspace__bucket[data-bucket="' + keys[i] + '"] .cp-conv-workspace__bucket-count'
        );
        if (link) {
          link.textContent = String(data.counts[keys[i]]);
        }
      }
    }
    rowsEl.innerHTML = data.html || '<div class="cp-conv-workspace__list-empty empty-state" role="status"><p></p></div>';
    if (!data.html) {
      rowsEl.querySelector("p").textContent = cw(
        "bucketEmpty",
        "No conversations in this bucket."
      );
    }
    markSelected(selectedId());
  }
  function loadList(nextBucket, nextSearch, push) {
    const b = nextBucket || bucket();
    const q = typeof nextSearch === "string" ? nextSearch : search();
    root.setAttribute("data-bucket", b);
    root.setAttribute("data-search", q);
    const query = "bucket=" + encodeURIComponent(b) + "&search=" + encodeURIComponent(q);
    if (push !== false && window.history && history.pushState) {
      const url = conversationUrl(selectedId());
      history.pushState(
        { conversation: selectedId(), bucket: b, search: q },
        "",
        url
      );
    }
    const active = root.querySelectorAll(".cp-conv-workspace__bucket");
    for (let i = 0; i < active.length; i++) {
      active[i].classList.toggle(
        "is-active",
        active[i].getAttribute("data-bucket") === b
      );
    }
    if (typeof revealActiveBucket === "function") {
      revealActiveBucket();
    }
    const hidden = root.querySelector(
      '.cp-conv-workspace__search input[name="bucket"]'
    );
    if (hidden) {
      hidden.value = b;
    }
    fetch(join("conversations/workspace", query), {
      credentials: "same-origin",
      headers: headers(false)
    }).then(function(res) {
      return res.json();
    }).then(applyList).catch(function() {
    });
  }
  function togglePin(pinEl) {
    const id = parseInt(pinEl.getAttribute("data-cp-conv-pin") || "0", 10) || 0;
    if (!id) {
      return;
    }
    const next = pinEl.getAttribute("aria-pressed") !== "true";
    pinEl.setAttribute("aria-pressed", next ? "true" : "false");
    fetch(join("conversations/" + id + "/pin"), {
      method: "POST",
      credentials: "same-origin",
      headers: headers(true),
      body: JSON.stringify({ pinned: next })
    }).then(function(res) {
      return res.json();
    }).then(function(data) {
      if (!data || !data.ok) {
        pinEl.setAttribute(
          "aria-pressed",
          next ? "false" : "true"
        );
        return;
      }
      loadList(bucket(), search(), false);
    }).catch(function() {
      pinEl.setAttribute("aria-pressed", next ? "false" : "true");
    });
  }
  function postCardLifecycle(btn, action) {
    const attr = action === "cancel" ? "data-cp-conv-card-cancel" : "data-cp-conv-card-complete";
    const cardId = parseInt(btn.getAttribute(attr) || "0", 10) || 0;
    if (!cardId) {
      return;
    }
    const fn = poller && (action === "cancel" ? poller.cancelCard : poller.completeCard);
    btn.disabled = true;
    const done = function() {
      btn.disabled = false;
      if (poller && typeof poller.poke === "function") {
        poller.poke();
      }
    };
    if (typeof fn === "function") {
      fn(cardId).then(done, done);
      return;
    }
    const cid = selectedId();
    if (!cid) {
      btn.disabled = false;
      return;
    }
    fetch(
      join("conversations/" + cid + "/cards/" + cardId + "/" + action),
      {
        method: "POST",
        credentials: "same-origin",
        headers: headers(true),
        body: JSON.stringify({})
      }
    ).then(done, done);
  }
  root.addEventListener("click", function(ev) {
    const completeBtn = ev.target.closest("[data-cp-conv-card-complete]");
    if (completeBtn && root.contains(completeBtn)) {
      ev.preventDefault();
      postCardLifecycle(completeBtn, "complete");
      return;
    }
    const cancelBtn = ev.target.closest("[data-cp-conv-card-cancel]");
    if (cancelBtn && root.contains(cancelBtn)) {
      ev.preventDefault();
      postCardLifecycle(cancelBtn, "cancel");
      return;
    }
    const pin = ev.target.closest("[data-cp-conv-pin]");
    if (pin && root.contains(pin)) {
      ev.preventDefault();
      ev.stopPropagation();
      togglePin(pin);
      return;
    }
    const back = ev.target.closest("[data-cp-conv-back]");
    if (back) {
      ev.preventDefault();
      showDetail(false);
      root.setAttribute("data-selected", "0");
      markSelected(0);
      if (window.history && history.pushState) {
        history.pushState(
          { conversation: 0, bucket: bucket(), search: search() },
          "",
          conversationUrl(0)
        );
      }
      return;
    }
    const bucketLink = ev.target.closest(".cp-conv-workspace__bucket");
    if (bucketLink && root.contains(bucketLink)) {
      ev.preventDefault();
      if (root.getAttribute("data-cp-conv-slider-dragged") === "1") {
        return;
      }
      loadList(
        bucketLink.getAttribute("data-bucket"),
        search(),
        true
      );
      return;
    }
    const row = ev.target.closest(".conversation-list-row");
    if (row && rowsEl && rowsEl.contains(row)) {
      ev.preventDefault();
      loadPane(row.getAttribute("data-id"), true);
    }
  });
  root.addEventListener("keydown", function(ev) {
    if (ev.key !== "Enter" && ev.key !== " ") {
      return;
    }
    const pin = ev.target.closest ? ev.target.closest("[data-cp-conv-pin]") : null;
    if (pin && root.contains(pin)) {
      ev.preventDefault();
      ev.stopPropagation();
      togglePin(pin);
    }
  });
  const searchForm = root.querySelector(".cp-conv-workspace__search");
  if (searchForm) {
    searchForm.addEventListener("submit", function(ev) {
      ev.preventDefault();
      const input = searchForm.querySelector(
        'input[name="cp_conv_search"]'
      );
      loadList(
        bucket(),
        input ? String(input.value || "") : "",
        true
      );
    });
  }
  host.on(window, "popstate", function(ev) {
    if (!host.onMessagesAddress()) {
      return;
    }
    const state = ev.state || {};
    let id = parseInt(state.conversation, 10);
    if (!id) {
      id = conversationIdFromLocation(window.location.href);
    }
    if (state.bucket) {
      root.setAttribute("data-bucket", String(state.bucket));
    }
    if (typeof state.search === "string") {
      root.setAttribute("data-search", state.search);
    }
    if (id) {
      loadPane(id, false);
    } else {
      showDetail(false);
      root.setAttribute("data-selected", "0");
      markSelected(0);
    }
  });
  (function composeDialog() {
    const dialog = document.getElementById("cp-conv-compose");
    const openBtn = document.querySelector("[data-cp-conv-compose-open]");
    if (!dialog || !openBtn) {
      return;
    }
    const picker = dialog.querySelector("[data-cp-client-picker]");
    const input = dialog.querySelector(".cp-client-picker__input");
    const body = dialog.querySelector("[data-cp-conv-compose-body]");
    const errEl = dialog.querySelector("[data-cp-conv-compose-error]");
    const sendBtn = dialog.querySelector("[data-cp-conv-compose-send]");
    let words = {};
    try {
      words = JSON.parse(
        dialog.getAttribute("data-cp-conv-compose-i18n") || "{}"
      );
    } catch {
      words = {};
    }
    let contact = null;
    let request = 0;
    let aborter = null;
    function setError(msg) {
      errEl.hidden = !msg;
      errEl.textContent = msg || "";
    }
    function syncSend() {
      sendBtn.disabled = !contact;
    }
    function show(term, results) {
      const typed = term.length >= 2;
      let note = { text: "" };
      if (!results.length) {
        note = typed ? {
          text: words.noMatch.replace("%s", term),
          empty: "search"
        } : { text: words.none };
      }
      window.MankaiClientPicker.setRows(
        picker,
        results.map(function(item) {
          return {
            id: String(item.id),
            name: item.name,
            email: item.email || "",
            kind: "client" === item.kind ? "client" : "lead",
            type_label: item.kind_label || "",
            avatar_url: item.avatar_url || ""
          };
        }),
        { label: typed ? words.matches : words.recent, note }
      );
    }
    function load(term) {
      const mine = ++request;
      if (aborter) {
        aborter.abort();
      }
      aborter = new window.AbortController();
      window.MankaiClientPicker.wait(picker, true);
      window.MankaiClientPicker.setState(picker, {
        text: words.searching,
        loading: true
      });
      fetch(
        join(
          "conversations/contact-search",
          "q=" + encodeURIComponent(term.length >= 2 ? term : "")
        ),
        {
          credentials: "same-origin",
          headers: headers(false),
          signal: aborter.signal
        }
      ).then(function(res) {
        return res.json();
      }).then(function(data) {
        if (mine === request) {
          show(term, data && data.results || []);
        }
      }).catch(function(error) {
        if (error && "AbortError" === error.name || mine !== request) {
          return;
        }
        window.MankaiClientPicker.wait(picker, false);
        window.MankaiClientPicker.setState(picker, {
          text: words.failed,
          retry: words.tryAgain
        });
      });
    }
    function reset() {
      contact = null;
      input.value = "";
      window.MankaiClientPicker.clear(picker, { silent: true });
      window.MankaiClientPicker.setRows(picker, [], {});
      body.value = "";
      setError("");
      syncSend();
      load("");
    }
    let wasOpen = false;
    function onToggle() {
      const isOpen = dialog.classList.contains("is-open");
      if (isOpen && !wasOpen) {
        reset();
      }
      wasOpen = isOpen;
    }
    host.observe(
      dialog,
      { attributes: true, attributeFilter: ["class"] },
      onToggle
    );
    host.on(document, "cp-client-picker:query", function(ev) {
      if (ev.target === picker) {
        load(ev.detail.term);
      }
    });
    host.on(document, "cp-client-picker:retry", function(ev) {
      if (ev.target === picker) {
        load(input.value.trim());
      }
    });
    host.on(document, "cp-client-picker:pick", function(ev) {
      if (ev.target !== picker) {
        return;
      }
      contact = ev.detail.row;
      setError("");
      syncSend();
      if (contact) {
        body.focus();
      }
    });
    sendBtn.addEventListener("click", function() {
      if (!contact || sendBtn.disabled) {
        return;
      }
      sendBtn.disabled = true;
      setError("");
      fetch(join("conversations/compose"), {
        method: "POST",
        credentials: "same-origin",
        headers: headers(true),
        body: JSON.stringify({
          contact_id: Number(contact.id),
          body: String(body.value || "")
        })
      }).then(function(res) {
        return res.json();
      }).then(function(data) {
        if (!data || !data.ok || !data.conversation_id) {
          setError(words.couldNot);
          syncSend();
          return;
        }
        dialog.querySelector(".cp-choice-dialog__close").click();
        if (data.url) {
          host.go(String(data.url));
          return;
        }
        loadList(bucket(), search(), false);
        loadPane(data.conversation_id, true);
      }).catch(function() {
        setError(words.couldNot);
        syncSend();
      });
    });
  })();
  var revealActiveBucket = function() {
  };
  (function bindBucketSlider() {
    const strip = root.querySelector(".cp-conv-workspace__buckets");
    if (!strip) {
      return;
    }
    const wrap = root.querySelector(".cp-conv-workspace__buckets-wrap");
    let dragging = false;
    let moved = false;
    let startX = 0;
    let startScroll = 0;
    function syncOverflow() {
      if (!wrap) {
        return;
      }
      const max = strip.scrollWidth - strip.clientWidth;
      const sl = strip.scrollLeft;
      const noOverflow = max <= 1;
      wrap.classList.toggle("is-at-start", noOverflow || sl <= 1);
      wrap.classList.toggle("is-at-end", noOverflow || sl >= max - 1);
    }
    function prefersReduce() {
      return window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    }
    revealActiveBucket = function() {
      const active = strip.querySelector(
        ".cp-conv-workspace__bucket.is-active"
      );
      if (active) {
        const stripBox = strip.getBoundingClientRect();
        const pillBox = active.getBoundingClientRect();
        const next = strip.scrollLeft + (pillBox.left + pillBox.width / 2) - (stripBox.left + stripBox.width / 2);
        if (prefersReduce() || typeof strip.scrollTo !== "function") {
          strip.scrollLeft = next;
        } else {
          strip.scrollTo({ left: next, behavior: "smooth" });
        }
      }
      window.requestAnimationFrame(syncOverflow);
    };
    strip.addEventListener("pointerdown", function(ev) {
      if (ev.pointerType === "touch" || ev.button !== 0) {
        return;
      }
      dragging = true;
      moved = false;
      startX = ev.clientX;
      startScroll = strip.scrollLeft;
    });
    strip.addEventListener("pointermove", function(ev) {
      if (!dragging) {
        return;
      }
      const dx = ev.clientX - startX;
      if (!moved && Math.abs(dx) > 5) {
        moved = true;
        strip.classList.add("is-dragging");
        try {
          strip.setPointerCapture(ev.pointerId);
        } catch (err) {
        }
      }
      if (moved) {
        strip.scrollLeft = startScroll - dx;
      }
    });
    function endDrag() {
      if (!dragging) {
        return;
      }
      dragging = false;
      strip.classList.remove("is-dragging");
      syncOverflow();
      if (moved) {
        root.setAttribute("data-cp-conv-slider-dragged", "1");
        window.setTimeout(function() {
          root.removeAttribute("data-cp-conv-slider-dragged");
        }, 0);
      }
    }
    strip.addEventListener("pointerup", endDrag);
    strip.addEventListener("pointercancel", endDrag);
    strip.addEventListener("lostpointercapture", endDrag);
    strip.addEventListener("scroll", syncOverflow, { passive: true });
    strip.addEventListener(
      "wheel",
      function(ev) {
        if (strip.scrollWidth <= strip.clientWidth + 1) {
          return;
        }
        if (Math.abs(ev.deltaY) <= Math.abs(ev.deltaX)) {
          return;
        }
        strip.scrollLeft += ev.deltaY;
        ev.preventDefault();
      },
      { passive: false }
    );
    host.on(window, "resize", syncOverflow);
    revealActiveBucket();
  })();
  if (selectedId()) {
    showDetail(true);
    bindThread();
  }
});
window.MankaiConvPageHost.auto();
