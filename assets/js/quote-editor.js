(function() {
  if (window.mankaiQuoteEditorBooted) {
    return;
  }
  const root = document.getElementById("cp-doc-editor");
  const form = document.getElementById("cp-doc-editor-form");
  if (!root || !form) {
    return;
  }
  window.mankaiQuoteEditorBooted = true;
  const cfg = window.mankaiQuoteEditor || {};
  const i18n = cfg.i18n || {};
  const locked = "1" === String(cfg.locked);
  const types = cfg.sessionTypes || {};
  const byId = (id) => document.getElementById(id);
  const idInput = byId("cp-doc-editor-id");
  const lines = byId("cp-doc-editor-lines");
  const lineTemplate = byId("cp-doc-editor-line-tpl");
  const frame = byId("cp-doc-editor-frame");
  const paper = byId("cp-doc-editor-paper");
  const stage = byId("cp-doc-editor-stage");
  const previewState = byId("cp-doc-editor-preview-state");
  const alertBox = byId("cp-doc-editor-alert");
  const saveButton = byId("cp-doc-editor-save");
  const sendButton = byId("cp-doc-editor-send");
  const clientInput = byId("cp-doc-editor-client");
  const clientSearch = byId("cp-doc-editor-client-search");
  const clientList = byId("cp-doc-editor-client-list");
  const clientClear = byId("cp-doc-editor-client-clear");
  const clientEmpty = byId("cp-doc-editor-client-empty");
  const validInput = byId("cp-doc-editor-valid");
  const validClear = byId("cp-doc-editor-valid-clear");
  const typeSelect = byId("cp-doc-editor-type");
  const tabs = Array.from(root.querySelectorAll("[data-tab]"));
  const wide = window.matchMedia("(min-width: 901px)");
  let guard = null;
  let previewTimer = 0;
  let previewSeq = 0;
  let saving = false;
  let status = String(cfg.status || "draft");
  let lastPanel = "items";
  let activeOption = -1;
  function toast(variant, title, message) {
    if (window.mankaiPortalToast && "function" === typeof window.mankaiPortalToast.show) {
      window.mankaiPortalToast.show({ variant, title, message });
    }
  }
  function showAlert(message) {
    if (alertBox) {
      alertBox.textContent = message || "";
      alertBox.hidden = !message;
    }
  }
  function setPreviewState(text, isError) {
    if (previewState) {
      previewState.textContent = text || "";
      previewState.classList.toggle("is-error", !!isError);
    }
  }
  function selectTab(key, focus) {
    const isPreview = "preview" === key;
    root.classList.toggle("is-preview", isPreview);
    tabs.forEach((tab) => {
      const on = tab.getAttribute("data-tab") === key;
      tab.classList.toggle("is-active", on);
      tab.setAttribute("aria-selected", on ? "true" : "false");
      tab.tabIndex = on ? 0 : -1;
      if (on && focus) {
        tab.focus();
      }
    });
    if (isPreview) {
      measureSheet();
      return;
    }
    lastPanel = key;
    root.querySelectorAll(".cp-doc-editor__panel").forEach((panel) => {
      const on = panel.getAttribute("data-panel") === key;
      panel.hidden = !on;
      panel.classList.toggle("is-active", on);
    });
  }
  function onTabKey(event) {
    const shown = tabs.filter((tab) => null !== tab.offsetParent);
    const index = shown.indexOf(event.target);
    const moves = {
      ArrowRight: index + 1,
      ArrowLeft: index - 1,
      Home: 0,
      End: shown.length - 1
    };
    if (index < 0 || !(event.key in moves)) {
      return;
    }
    event.preventDefault();
    const next = shown[(moves[event.key] + shown.length) % shown.length];
    selectTab(next.getAttribute("data-tab"), true);
  }
  function post(action, extra) {
    const body = new window.FormData(form);
    body.append("action", action);
    body.append("nonce", cfg.nonce || "");
    Object.keys(extra || {}).forEach(
      (key) => body.append(key, extra[key])
    );
    return window.fetch(cfg.ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      body
    }).then((response) => response.json().catch(() => null));
  }
  const sheetOptions = {
    paper,
    stage,
    scaleVar: "--cp-doc-editor-scale",
    heightVar: "--cp-doc-editor-h"
  };
  function fitPreview() {
    if (window.mankaiInvoiceSheetFrame) {
      window.mankaiInvoiceSheetFrame.fit(frame, sheetOptions);
    }
  }
  function measureSheet() {
    if (window.mankaiInvoiceSheetFrame) {
      window.mankaiInvoiceSheetFrame.measure(frame, sheetOptions);
    }
  }
  function requestPreview() {
    const seq = ++previewSeq;
    post(cfg.previewAction).then((res) => {
      if (seq !== previewSeq) {
        return;
      }
      if (!res || !res.success || !res.data) {
        const failed = res && res.data && res.data.message;
        setPreviewState(failed || i18n.previewFailed, true);
        return;
      }
      frame.srcdoc = res.data.html;
      setPreviewState("");
    }).catch(() => {
      if (seq === previewSeq) {
        setPreviewState(i18n.previewFailed, true);
      }
    });
  }
  function schedulePreview() {
    if (locked) {
      return;
    }
    window.clearTimeout(previewTimer);
    setPreviewState(i18n.updating);
    previewTimer = window.setTimeout(requestPreview, 300);
  }
  function changed() {
    if (guard) {
      guard.markDirty();
    }
    schedulePreview();
  }
  function addLine(values) {
    const index = parseInt(lines.getAttribute("data-next-row"), 10) || lines.children.length;
    lines.setAttribute("data-next-row", String(index + 1));
    const holder = document.createElement("div");
    holder.innerHTML = lineTemplate.innerHTML.replace(/__i__/g, String(index)).trim();
    const line = holder.firstElementChild;
    lines.appendChild(line);
    const description = line.querySelector('input[type="text"]');
    if (values) {
      fillLine(line, values);
    } else if (description) {
      description.focus();
    }
    changed();
    return line;
  }
  function fillLine(line, values) {
    const desc = line.querySelector('input[name$="[description]"]');
    const price = line.querySelector('input[name$="[unit_price]"]');
    if (desc) {
      desc.value = values.description || "";
    }
    if (price) {
      price.value = values.price > 0 ? Number(values.price).toFixed(2) : "";
    }
  }
  function removeLine(line) {
    if (lines.querySelectorAll(".cp-doc-editor__line").length > 1) {
      line.remove();
    } else {
      line.querySelectorAll("input, textarea").forEach((field) => {
        if ("checkbox" === field.type) {
          field.checked = false;
        } else if ("hidden" !== field.type) {
          field.value = /\[qty\]$/.test(field.name) ? "1" : "";
        }
      });
      syncAddon(line);
    }
    changed();
  }
  function syncAddon(line) {
    const toggle = line.querySelector("[data-addon-toggle]");
    const extra = line.querySelector("[data-addon-default]");
    if (toggle && extra) {
      extra.hidden = !toggle.checked;
    }
  }
  function emptyLine() {
    return Array.from(
      lines.querySelectorAll(".cp-doc-editor__line")
    ).find((line) => {
      const desc = line.querySelector('input[name$="[description]"]');
      const price = line.querySelector('input[name$="[unit_price]"]');
      return (!desc || !desc.value) && (!price || !price.value);
    });
  }
  function clientOptions() {
    return Array.from(clientList.querySelectorAll('[role="option"]'));
  }
  function shownOptions() {
    return clientOptions().filter((option) => !option.hidden);
  }
  function setActiveOption(index) {
    const shown = shownOptions();
    activeOption = index;
    shown.forEach((option, n) => {
      option.classList.toggle("is-active", n === index);
      option.setAttribute(
        "aria-selected",
        n === index ? "true" : "false"
      );
    });
    if (shown[index]) {
      clientSearch.setAttribute(
        "aria-activedescendant",
        shown[index].id
      );
      shown[index].scrollIntoView({ block: "nearest" });
    } else {
      clientSearch.removeAttribute("aria-activedescendant");
    }
  }
  function openClients() {
    clientList.hidden = false;
    clientSearch.setAttribute("aria-expanded", "true");
  }
  function closeClients() {
    clientList.hidden = true;
    clientSearch.setAttribute("aria-expanded", "false");
    setActiveOption(-1);
  }
  function filterClients(query) {
    let shown = 0;
    clientOptions().forEach((option) => {
      const label = String(option.getAttribute("data-label"));
      const hit = !query || label.toLowerCase().includes(query);
      option.hidden = !hit;
      shown += hit ? 1 : 0;
    });
    clientEmpty.hidden = shown > 0;
    setActiveOption(-1);
  }
  function currentClientLabel() {
    const option = clientInput.value ? byId(
      "cp-doc-editor-client-" + clientInput.value.replace(":", "-")
    ) : null;
    return option ? option.getAttribute("data-label") : "";
  }
  function pickClient(option) {
    clientInput.value = option ? option.getAttribute("data-id") : "";
    clientSearch.value = option ? option.getAttribute("data-label") : "";
    clientClear.hidden = !option;
    closeClients();
    changed();
  }
  function onClientKey(event) {
    const shown = shownOptions();
    if ("ArrowDown" === event.key || "ArrowUp" === event.key) {
      event.preventDefault();
      openClients();
      const step = "ArrowDown" === event.key ? 1 : -1;
      setActiveOption(
        Math.max(0, Math.min(shown.length - 1, activeOption + step))
      );
    } else if ("Enter" === event.key) {
      event.preventDefault();
      if (!clientList.hidden && shown[activeOption]) {
        pickClient(shown[activeOption]);
      }
    } else if ("Escape" === event.key && !clientList.hidden) {
      event.preventDefault();
      closeClients();
    }
  }
  function bindClientPicker() {
    if (!clientInput || !clientSearch || !clientList) {
      return;
    }
    clientSearch.addEventListener("focus", () => {
      clientSearch.select();
      filterClients("");
      openClients();
    });
    clientSearch.addEventListener("input", () => {
      filterClients(clientSearch.value.trim().toLowerCase());
      openClients();
    });
    clientSearch.addEventListener("keydown", onClientKey);
    clientSearch.addEventListener("blur", () => {
      window.setTimeout(() => {
        if (clientSearch === clientSearch.ownerDocument.activeElement) {
          return;
        }
        closeClients();
        clientSearch.value = currentClientLabel();
      }, 150);
    });
    clientList.addEventListener(
      "mousedown",
      (event) => event.preventDefault()
    );
    clientList.addEventListener("click", (event) => {
      const option = event.target.closest('[role="option"]');
      if (option) {
        pickClient(option);
      }
    });
    if (clientClear) {
      clientClear.addEventListener("click", () => {
        pickClient(null);
        clientSearch.focus();
      });
    }
  }
  function syncValid() {
    if (validClear && validInput) {
      validClear.hidden = !validInput.value;
    }
  }
  function setIfEmpty(input, value) {
    if (input && !input.value && value) {
      input.value = String(value);
    }
  }
  function fillIn(text, type) {
    return String(text || "").replace("%1$s", type.label).replace("%2$s", type.price_text || "");
  }
  function hasLine(test) {
    return Array.from(
      lines.querySelectorAll(".cp-doc-editor__line")
    ).some(test);
  }
  function addTypeLine(type) {
    const values = { description: type.label, price: type.price };
    const line = emptyLine();
    if (line) {
      fillLine(line, values);
      changed();
    } else {
      addLine(values);
    }
    toast(
      "success",
      i18n.typeLineDone,
      fillIn(i18n.typeLineAdded, type)
    );
  }
  function applyType() {
    const type = typeSelect ? types[typeSelect.value] : null;
    if (!type) {
      return;
    }
    setIfEmpty(byId("cp-doc-editor-duration"), type.duration);
    setIfEmpty(
      byId("cp-doc-editor-retainer"),
      type.retainer > 0 ? Number(type.retainer).toFixed(2) : ""
    );
    const named = (line) => {
      const desc = line.querySelector('input[name$="[description]"]');
      return !!desc && desc.value.trim() === type.label;
    };
    if (!(type.price > 0) || hasLine(named)) {
      return;
    }
    const priced = (line) => {
      const price = line.querySelector('input[name$="[unit_price]"]');
      return !!price && parseFloat(price.value) > 0;
    };
    if (!hasLine(priced)) {
      addTypeLine(type);
      return;
    }
    const dialog = window.mankaiPortalDialog;
    if (!dialog || "function" !== typeof dialog.confirm) {
      return;
    }
    dialog.confirm({
      title: i18n.typeLineTitle,
      message: fillIn(i18n.typeLineAsk, type),
      confirmLabel: i18n.typeLineAdd,
      cancelLabel: i18n.typeLineSkip
    }).then((ok) => {
      if (ok) {
        addTypeLine(type);
      }
    });
  }
  function setSaving(on, sending) {
    saving = on;
    [saveButton, sendButton].forEach((button) => {
      if (button) {
        button.disabled = on;
      }
    });
    const label = saveButton ? saveButton.querySelector(".cp-doc-editor__save-label") : null;
    if (label) {
      label.textContent = on && !sending ? i18n.saving : i18n.save;
    }
    if (sendButton && on && sending) {
      sendButton.textContent = i18n.sending;
    }
  }
  function showProblem(problem, title) {
    const message = problem && problem.message || i18n.failed;
    showAlert(message);
    toast("error", title || i18n.failedTitle, message);
    if (problem && "client_required" === problem.code && clientSearch) {
      selectTab("details");
      clientSearch.focus();
    }
  }
  function savedQuote(data) {
    if (guard) {
      guard.markClean();
    }
    showAlert(data.send_fail ? data.notice : "");
    const id = parseInt(data.id, 10) || 0;
    if (id && idInput) {
      idInput.value = String(id);
    }
    if (data.edit_url && window.history && window.history.replaceState) {
      window.history.replaceState(null, "", data.edit_url);
    }
    const close = document.querySelector("a.cp-nav-back");
    if (close && data.view_url) {
      close.href = data.view_url;
    }
    const heading = document.querySelector(
      ".cp-ap-context-command-bar__edit-heading-text"
    );
    if (heading && data.heading) {
      heading.textContent = data.heading;
    }
    status = String(data.status || status);
    if (data.send_fail) {
      toast("error", i18n.notSentTitle, data.notice);
    } else {
      toast(
        "success",
        data.sent ? i18n.sentTitle : i18n.savedTitle,
        data.notice
      );
    }
    schedulePreview();
  }
  function save(send) {
    if (locked || saving || !saveButton) {
      return;
    }
    if (send && clientInput && !clientInput.value) {
      showProblem({
        code: "client_required",
        message: i18n.needClient
      });
      return;
    }
    setSaving(true, send);
    post(cfg.saveAction, send ? { send: "1" } : {}).then((res) => {
      setSaving(false, send);
      if (res && res.success && res.data) {
        savedQuote(res.data);
      } else {
        showProblem(res && res.data);
      }
    }).catch(() => {
      setSaving(false, send);
      showProblem(null);
    }).finally(syncSendLabel);
  }
  function syncSendLabel() {
    if (sendButton) {
      sendButton.textContent = "sent" === status ? i18n.resend : sendButton.dataset.label;
    }
  }
  function confirmSend() {
    const dialog = window.mankaiPortalDialog;
    if (!dialog || "function" !== typeof dialog.confirm) {
      save(true);
      return;
    }
    dialog.confirm({
      title: i18n.sendTitle,
      message: "sent" === status ? i18n.resendMessage : i18n.sendMessage,
      confirmLabel: i18n.sendConfirm,
      cancelLabel: i18n.cancel
    }).then((ok) => {
      if (ok) {
        save(true);
      }
    });
  }
  function onFieldEvent(event) {
    const target = event.target;
    if (target === clientSearch) {
      return;
    }
    if (target.matches("[data-addon-toggle]")) {
      syncAddon(target.closest(".cp-doc-editor__line"));
    }
    if (target === validInput) {
      syncValid();
    }
    if (target === typeSelect && "change" === event.type) {
      applyType();
    }
    changed();
  }
  function bindForm() {
    form.addEventListener("submit", (event) => event.preventDefault());
    form.addEventListener("keydown", (event) => {
      if ("Enter" === event.key && "INPUT" === event.target.tagName) {
        event.preventDefault();
      }
    });
    form.addEventListener("input", onFieldEvent);
    form.addEventListener("change", onFieldEvent);
    form.addEventListener("click", (event) => {
      const remove = event.target.closest("[data-remove-line]");
      if (remove) {
        removeLine(remove.closest(".cp-doc-editor__line"));
      }
    });
    const add = byId("cp-doc-editor-add-line");
    if (add) {
      add.addEventListener("click", () => addLine());
    }
    if (validClear) {
      validClear.addEventListener("click", () => {
        validInput.value = "";
        syncValid();
        changed();
        validInput.focus();
      });
    }
  }
  function bindShell() {
    tabs.forEach(
      (tab) => tab.addEventListener(
        "click",
        () => selectTab(tab.getAttribute("data-tab"), false)
      )
    );
    const tablist = root.querySelector('[role="tablist"]');
    if (tablist) {
      tablist.addEventListener("keydown", onTabKey);
    }
    wide.addEventListener("change", () => {
      if (wide.matches && root.classList.contains("is-preview")) {
        selectTab(lastPanel, false);
      }
      measureSheet();
    });
    if (window.ResizeObserver && stage) {
      new window.ResizeObserver(fitPreview).observe(stage);
    } else {
      window.addEventListener("resize", fitPreview);
    }
    frame.addEventListener("load", measureSheet);
    if (saveButton) {
      saveButton.addEventListener("click", () => save(false));
    }
    if (sendButton) {
      sendButton.dataset.label = sendButton.textContent;
      sendButton.addEventListener("click", confirmSend);
    }
  }
  function bindGuard() {
    if (locked || !window.mankaiPortalUnsavedGuard || "function" !== typeof window.mankaiPortalUnsavedGuard.init) {
      return;
    }
    guard = window.mankaiPortalUnsavedGuard.init({
      root: form,
      exitSelector: "a.cp-nav-back",
      saveSelector: "",
      ignoreSelector: '[role="combobox"]',
      guardLinks: true
    });
  }
  bindShell();
  bindGuard();
  if (!locked) {
    bindForm();
    bindClientPicker();
  }
  syncValid();
  fitPreview();
  if (frame.contentDocument && "complete" === frame.contentDocument.readyState) {
    measureSheet();
  }
})();
