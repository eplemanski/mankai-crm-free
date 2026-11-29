(function() {
  if (window.mankaiInvoiceEditorBooted) {
    return;
  }
  const root = document.getElementById("cp-doc-editor");
  const form = document.getElementById("cp-doc-editor-form");
  if (!root || !form) {
    return;
  }
  window.mankaiInvoiceEditorBooted = true;
  const cfg = window.mankaiInvoiceEditor || {};
  const i18n = cfg.i18n || {};
  const locked = "1" === String(cfg.locked);
  const presets = Array.isArray(cfg.presets) ? cfg.presets : [];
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
  const clientInput = byId("cp-doc-editor-client");
  const clientSearch = byId("cp-doc-editor-client-search");
  const clientList = byId("cp-doc-editor-client-list");
  const clientClear = byId("cp-doc-editor-client-clear");
  const clientEmpty = byId("cp-doc-editor-client-empty");
  const dueInput = byId("cp-doc-editor-due");
  const dueClear = byId("cp-doc-editor-due-clear");
  const plan = byId("cp-doc-editor-plan");
  const presetSelect = byId("cp-doc-editor-preset");
  const startInput = byId("cp-doc-editor-start");
  const dueDayInput = byId("cp-doc-editor-due-day");
  const taxToggle = byId("cp-doc-editor-tax");
  const taxZero = byId("cp-doc-editor-tax-zero");
  const tabs = Array.from(root.querySelectorAll("[data-tab]"));
  const wide = window.matchMedia("(min-width: 901px)");
  let guard = null;
  let previewTimer = 0;
  let previewSeq = 0;
  let saving = false;
  let lastPanel = "items";
  let applyingPreset = false;
  let dueDayTouched = false;
  let activeOption = -1;
  function toast(variant, title, message) {
    if (window.mankaiPortalToast && "function" === typeof window.mankaiPortalToast.show) {
      window.mankaiPortalToast.show({ variant, title, message });
    }
  }
  function showAlert(message) {
    if (!alertBox) {
      return;
    }
    alertBox.textContent = message || "";
    alertBox.hidden = !message;
  }
  function setPreviewState(text, isError) {
    if (!previewState) {
      return;
    }
    previewState.textContent = text || "";
    previewState.classList.toggle("is-error", !!isError);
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
    if (index < 0) {
      return;
    }
    const moves = {
      ArrowRight: index + 1,
      ArrowLeft: index - 1,
      Home: 0,
      End: shown.length - 1
    };
    if (!(event.key in moves)) {
      return;
    }
    event.preventDefault();
    const next = shown[(moves[event.key] + shown.length) % shown.length];
    selectTab(next.getAttribute("data-tab"), true);
  }
  function post(action) {
    const body = new window.FormData(form);
    body.append("action", action);
    body.append("nonce", cfg.nonce || "");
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
  function addLine() {
    const index = parseInt(lines.getAttribute("data-next-row"), 10) || lines.children.length;
    lines.setAttribute("data-next-row", String(index + 1));
    const holder = document.createElement("div");
    holder.innerHTML = lineTemplate.innerHTML.replace(/__i__/g, String(index)).trim();
    const line = holder.firstElementChild;
    lines.appendChild(line);
    const description = line.querySelector('input[type="text"]');
    if (description) {
      description.focus();
    }
    changed();
  }
  function removeLine(line) {
    if (lines.querySelectorAll(".cp-doc-editor__line").length > 1) {
      line.remove();
    } else {
      line.querySelectorAll("input, textarea").forEach((field) => {
        field.value = /\[qty\]$/.test(field.name) ? "1" : "";
      });
    }
    changed();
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
    const option = clientInput.value ? byId("cp-doc-editor-client-" + clientInput.value) : null;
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
      const next = Math.max(
        0,
        Math.min(shown.length - 1, activeOption + step)
      );
      setActiveOption(next);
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
  function syncDue() {
    if (dueClear && dueInput) {
      dueClear.hidden = !dueInput.value;
    }
  }
  function syncMode() {
    const mode = form.querySelector(
      'input[name="cp_general_invoice_payment_mode"]:checked'
    );
    if (plan) {
      plan.hidden = !mode || "deposit_and_plan" !== mode.value;
    }
  }
  function syncTax() {
    if (taxZero && taxToggle) {
      taxZero.hidden = !taxToggle.checked;
    }
  }
  function startDay() {
    const parts = startInput ? String(startInput.value).split("-") : [];
    const day2 = 3 === parts.length ? parseInt(parts[2], 10) : NaN;
    return day2 >= 1 && day2 <= 31 ? day2 : null;
  }
  function setField(input, value) {
    if (input) {
      input.value = null === value || void 0 === value ? "" : value;
    }
  }
  function applyPreset(key) {
    const preset = presets.find((item) => String(item.key) === key);
    if (!preset) {
      return;
    }
    applyingPreset = true;
    setField(byId("cp-doc-editor-deposit"), preset.deposit_percent);
    setField(byId("cp-doc-editor-months"), preset.plan_months);
    setField(byId("cp-doc-editor-fee"), preset.finance_charge_percent);
    if (preset.billing_start_date) {
      setField(startInput, preset.billing_start_date);
    }
    const day2 = startDay();
    if (null !== day2) {
      setField(dueDayInput, day2);
    } else if (null !== preset.billing_due_day) {
      setField(dueDayInput, preset.billing_due_day || "");
    }
    dueDayTouched = false;
    applyingPreset = false;
  }
  function onPlanField(event) {
    const target = event.target;
    if (applyingPreset || !plan || !plan.contains(target)) {
      return;
    }
    if (target === presetSelect) {
      applyPreset(presetSelect.value);
      return;
    }
    if (presetSelect) {
      presetSelect.value = "";
    }
    if (target === startInput && !dueDayTouched) {
      setField(dueDayInput, startDay());
    }
    if (target === dueDayInput) {
      dueDayTouched = "" !== dueDayInput.value && parseInt(dueDayInput.value, 10) !== startDay();
    }
  }
  function setSaving(on) {
    saving = on;
    if (!saveButton) {
      return;
    }
    saveButton.disabled = on;
    const label = saveButton.querySelector(".cp-doc-editor__save-label");
    if (label) {
      label.textContent = on ? i18n.saving : i18n.save;
    }
  }
  function problemBeforeSave() {
    const draft = form.querySelector(
      'input[name="cp_general_invoice_save_as_draft"]:checked'
    );
    const opening = !draft || "1" !== draft.value;
    if (opening && clientInput && !clientInput.value) {
      return { code: "client_required", message: i18n.needClient };
    }
    return null;
  }
  function showProblem(problem) {
    const message = problem && problem.message || i18n.failed;
    showAlert(message);
    toast("error", i18n.failedTitle, message);
    if (problem && "client_required" === problem.code && clientSearch) {
      selectTab("details");
      clientSearch.focus();
    }
  }
  function markOpened() {
    const choices = byId("cp-doc-editor-status");
    if (choices) {
      choices.querySelectorAll("input").forEach((input) => {
        input.disabled = true;
      });
      choices.hidden = true;
    }
    const note = byId("cp-doc-editor-status-open");
    if (note) {
      note.hidden = false;
    }
  }
  function savedInvoice(data) {
    if (guard) {
      guard.markClean();
    }
    showAlert("");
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
    if ("open" === data.status) {
      markOpened();
    }
    toast("success", i18n.savedTitle, data.notice);
    schedulePreview();
  }
  function clientToEmail() {
    const draft = form.querySelector(
      'input[name="cp_general_invoice_save_as_draft"]:checked'
    );
    if ("1" !== cfg.readyEmail || !draft || "1" === draft.value || !clientInput || !clientInput.value) {
      return null;
    }
    const option = byId("cp-doc-editor-client-" + clientInput.value);
    const name = option && option.querySelector(".cp-doc-editor__option-name");
    return name && option.querySelector(".cp-doc-editor__option-email") ? name.textContent : null;
  }
  function confirmOpen(name) {
    const dialog = window.mankaiPortalDialog;
    if (!dialog || "function" !== typeof dialog.confirm) {
      return Promise.resolve(true);
    }
    return dialog.confirm({
      title: i18n.openTitle,
      message: String(i18n.openMessage).replace("%s", name),
      confirmLabel: i18n.openConfirm,
      cancelLabel: i18n.cancel
    });
  }
  function saveInvoice() {
    if (locked || saving || !saveButton) {
      return;
    }
    const problem = problemBeforeSave();
    if (problem) {
      showProblem(problem);
      return;
    }
    const name = clientToEmail();
    if (null === name) {
      sendSave();
      return;
    }
    confirmOpen(name).then((ok) => {
      if (ok) {
        sendSave();
      }
    });
  }
  function sendSave() {
    setSaving(true);
    post(cfg.saveAction).then((res) => {
      setSaving(false);
      if (res && res.success && res.data) {
        savedInvoice(res.data);
      } else {
        showProblem(res && res.data);
      }
    }).catch(() => {
      setSaving(false);
      showProblem(null);
    });
  }
  function bindForm() {
    form.addEventListener("submit", (event) => event.preventDefault());
    form.addEventListener("keydown", (event) => {
      const tag = event.target.tagName;
      if ("Enter" === event.key && "INPUT" === tag) {
        event.preventDefault();
      }
    });
    form.addEventListener("input", (event) => {
      if (event.target === clientSearch) {
        return;
      }
      onPlanField(event);
      if (event.target === dueInput) {
        syncDue();
      }
      changed();
    });
    form.addEventListener("change", (event) => {
      if (event.target === clientSearch) {
        return;
      }
      onPlanField(event);
      syncMode();
      syncTax();
      syncDue();
      changed();
    });
    form.addEventListener("click", (event) => {
      const remove = event.target.closest("[data-remove-line]");
      if (remove) {
        removeLine(remove.closest(".cp-doc-editor__line"));
      }
    });
    const add = byId("cp-doc-editor-add-line");
    if (add) {
      add.addEventListener("click", addLine);
    }
    if (dueClear) {
      dueClear.addEventListener("click", () => {
        dueInput.value = "";
        syncDue();
        changed();
        dueInput.focus();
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
      saveButton.addEventListener("click", saveInvoice);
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
  syncMode();
  syncDue();
  syncTax();
  const day = startDay();
  dueDayTouched = !!dueDayInput && "" !== dueDayInput.value && parseInt(dueDayInput.value, 10) !== day;
  fitPreview();
  if (frame.contentDocument && "complete" === frame.contentDocument.readyState) {
    measureSheet();
  }
})();
