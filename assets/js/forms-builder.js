window.mankaiFormBuilderStart = function(C, hooks) {
  "use strict";
  let stopped = false;
  let statusTimer = null;
  const fieldPlugins = window.MANKAI_FB_FIELD_PLUGINS || [];
  function fieldPlugin(type) {
    for (let i = 0; i < fieldPlugins.length; i++) {
      if (fieldPlugins[i] && fieldPlugins[i].type === type) {
        return fieldPlugins[i];
      }
    }
    return null;
  }
  const extensions = (window.MANKAI_FB_BUILDER_EXTENSIONS || []).slice();
  function extensionEach(hook, ...args) {
    extensions.forEach(function(ext) {
      if (ext && typeof ext[hook] === "function") {
        ext[hook](...args);
      }
    });
  }
  function extensionHtml(hook, ...args) {
    for (let i = 0; i < extensions.length; i++) {
      const ext = extensions[i];
      if (ext && typeof ext[hook] === "function") {
        const html = ext[hook](...args);
        if (typeof html === "string") {
          return html;
        }
      }
    }
    return null;
  }
  const FS = C.fbStrings || {};
  const form = C.form;
  let activeStepIdx = 0;
  let selectedFieldId = null;
  let settingsRendered = false;
  let dragState = { type: null, data: null };
  const paletteGroupOpen = {};
  const $canvas = document.getElementById("cp-fb-canvas");
  const $emptyMsg = document.getElementById("cp-fb-empty-msg");
  const $stepNav = document.getElementById("cp-fb-step-nav");
  const $stepsList = document.getElementById("cp-fb-steps-list");
  const $palette = document.getElementById("cp-fb-field-palette");
  const $inspector = document.getElementById("cp-fb-inspector");
  const $inspectorBody = document.getElementById("cp-fb-inspector-body");
  const $layout = document.querySelector(".cp-fb-layout");
  const $saveBtns = document.querySelectorAll(".cp-fb-btn-save");
  const $saveStatus = document.getElementById("cp-fb-save-status");
  const $searchInput = document.getElementById("cp-fb-field-search");
  const { genId, el, escHtml, choiceOptionLabel } = window.mankaiFbParts;
  function getStep(idx) {
    return form.steps[idx] || null;
  }
  function getActiveStep() {
    return getStep(activeStepIdx);
  }
  function getAllFields() {
    const all = [];
    form.steps.forEach(function(s) {
      (s.fields || []).forEach(function(f) {
        all.push(f);
      });
    });
    return all;
  }
  function findFieldById(id) {
    const all = getAllFields();
    for (let i = 0; i < all.length; i++) {
      if (all[i].id === id) {
        return all[i];
      }
    }
    return null;
  }
  function getField(id) {
    return findFieldById(id);
  }
  function defaultField(type) {
    const field = {
      id: genId("f"),
      type,
      label: "",
      placeholder: "",
      help_text: "",
      required: false,
      width: "full",
      default: "",
      options: [],
      min: "",
      max: "",
      step: "",
      accept: "",
      max_size_mb: 10,
      multiple: false,
      content: "",
      conditions: { match_type: "all", rules: [] }
    };
    const plug = fieldPlugin(type);
    if (plug && plug.defaults) {
      for (const k in plug.defaults) {
        if (Object.prototype.hasOwnProperty.call(plug.defaults, k)) {
          field[k] = plug.defaults[k];
        }
      }
    }
    return field;
  }
  const ICONS = Object.assign({}, window.mankaiFbParts.ICONS);
  fieldPlugins.forEach(function(p) {
    if (p && p.iconSvg) {
      if (p.icon) {
        ICONS[p.icon] = p.iconSvg;
      }
      if (p.type) {
        ICONS[p.type] = p.iconSvg;
      }
    }
  });
  function icon(name) {
    return ICONS[name] || ICONS.text;
  }
  const FIELD_HINTS = FS.fieldHints || {};
  function renderPalette(filter) {
    $palette.innerHTML = "";
    filter = (filter || "").toLowerCase();
    const filterActive = filter.length > 0;
    const groups = C.fieldGroups;
    const types = C.fieldTypes;
    const grouped = {};
    Object.keys(types).forEach(function(key) {
      const ft = types[key];
      if (ft.group === "special") {
        return;
      }
      if (filter && ft.label.toLowerCase().indexOf(filter) === -1 && key.indexOf(filter) === -1 && (FIELD_HINTS[key] || "").toLowerCase().indexOf(filter) === -1) {
        return;
      }
      const g = ft.group || "text";
      if (!grouped[g]) {
        grouped[g] = [];
      }
      grouped[g].push({ key, label: ft.label, icon: ft.icon });
    });
    let firstVisible = true;
    Object.keys(groups).forEach(function(gk) {
      if (gk === "special") {
        return;
      }
      if (!grouped[gk]) {
        return;
      }
      let open;
      if (filterActive) {
        open = true;
      } else if (paletteGroupOpen.hasOwnProperty(gk)) {
        open = paletteGroupOpen[gk];
      } else {
        open = firstVisible;
        firstVisible = false;
        paletteGroupOpen[gk] = open;
      }
      var div = el("div", "cp-fb-pgroup" + (open ? " is-open" : ""));
      div.dataset.groupKey = gk;
      const bodyId = "cp-fb-pgroup-body-" + gk;
      const headId = "cp-fb-pgroup-head-" + gk;
      const head = el("button", "cp-fb-pgroup__head");
      head.type = "button";
      head.id = headId;
      head.setAttribute("aria-controls", bodyId);
      head.setAttribute("aria-expanded", open ? "true" : "false");
      head.innerHTML = '<span class="cp-fb-pgroup__head-text">' + escHtml(groups[gk]) + '</span><span class="cp-fb-pgroup__chev" aria-hidden="true"></span>';
      const body = el("div", "cp-fb-pgroup__body");
      body.id = bodyId;
      body.setAttribute("role", "region");
      body.setAttribute("aria-labelledby", headId);
      head.addEventListener("click", function() {
        const nowOpen = !div.classList.contains("is-open");
        paletteGroupOpen[gk] = nowOpen;
        div.classList.toggle("is-open", nowOpen);
        head.setAttribute(
          "aria-expanded",
          nowOpen ? "true" : "false"
        );
      });
      grouped[gk].forEach(function(ft) {
        const btn = el("button", "cp-fb-pfield");
        btn.type = "button";
        btn.setAttribute("draggable", "true");
        btn.dataset.fieldType = ft.key;
        const hint = FIELD_HINTS[ft.key] || fieldPlugin(ft.key) && fieldPlugin(ft.key).hint || "";
        btn.innerHTML = '<span class="cp-fb-pfield__icon">' + icon(ft.icon) + '</span><span class="cp-fb-pfield__text"><span class="cp-fb-pfield__name">' + escHtml(ft.label) + "</span>" + (hint ? '<span class="cp-fb-pfield__hint">' + escHtml(hint) + "</span>" : "") + "</span>";
        btn.addEventListener("dragstart", function(e) {
          dragState = { type: "new", data: ft.key };
          btn.classList.add("dragging");
          e.dataTransfer.effectAllowed = "copy";
          e.dataTransfer.setData("text/plain", ft.key);
        });
        btn.addEventListener("dragend", function() {
          btn.classList.remove("dragging");
          dragState = { type: null, data: null };
          clearDropIndicators();
        });
        btn.addEventListener("click", function() {
          addFieldToStep(ft.key, activeStepIdx);
        });
        body.appendChild(btn);
      });
      div.appendChild(head);
      div.appendChild(body);
      $palette.appendChild(div);
    });
    extensionEach("renderPalette", $palette, filter, filterActive);
  }
  function renderStepNav() {
    $stepNav.innerHTML = "";
    form.steps.forEach(function(step, idx) {
      const btn = el(
        "button",
        "cp-fb-step-tab" + (idx === activeStepIdx ? " active" : "")
      );
      btn.textContent = step.label || FS.stepPrefix + (idx + 1);
      btn.addEventListener("click", function() {
        activeStepIdx = idx;
        render();
      });
      $stepNav.appendChild(btn);
    });
  }
  function renderStepsList() {
    $stepsList.innerHTML = "";
    form.steps.forEach(function(step, idx) {
      const row = el(
        "div",
        "cp-fb-step-item" + (idx === activeStepIdx ? " active" : "")
      );
      const num = el("span", "cp-fb-step-item__num", "" + (idx + 1));
      row.appendChild(num);
      const lbl = document.createElement("input");
      lbl.className = "cp-fb-step-item__label";
      lbl.type = "text";
      lbl.value = step.label || "";
      lbl.placeholder = FS.stepPrefix + (idx + 1);
      lbl.addEventListener("input", function() {
        step.label = lbl.value;
        renderStepNav();
      });
      lbl.addEventListener("click", function(e) {
        e.stopPropagation();
        if (activeStepIdx !== idx) {
          activeStepIdx = idx;
          renderCanvas();
          renderStepNav();
          row.classList.add("active");
        }
      });
      lbl.addEventListener("mousedown", function(e) {
        e.stopPropagation();
      });
      row.appendChild(lbl);
      const cnt = el(
        "span",
        "cp-fb-step-item__count",
        (step.fields || []).length + ""
      );
      row.appendChild(cnt);
      if (form.steps.length > 1) {
        const del = el("button", "cp-fb-step-item__del", "&times;");
        del.setAttribute("aria-label", FS.removeStep);
        del.addEventListener("click", function(e) {
          e.stopPropagation();
          const dlg = window.mankaiPortalDialog;
          if (!dlg || !dlg.confirm) {
            return;
          }
          dlg.confirm({
            title: FS.removeStep,
            message: FS.removeStepMessage,
            confirmLabel: FS.removeStep,
            cancelLabel: FS.cancel,
            danger: true
          }).then(function(ok) {
            if (!ok) {
              return;
            }
            form.steps.splice(idx, 1);
            if (activeStepIdx >= form.steps.length) {
              activeStepIdx = form.steps.length - 1;
            }
            render();
          });
        });
        row.appendChild(del);
      }
      row.addEventListener("click", function() {
        if (activeStepIdx === idx) {
          return;
        }
        activeStepIdx = idx;
        render();
      });
      $stepsList.appendChild(row);
    });
  }
  function renderCanvas() {
    const step = getActiveStep();
    if (!step) {
      return;
    }
    const old = $canvas.querySelectorAll(
      ".cp-fb-cfield,.cp-fb-drop-indicator"
    );
    old.forEach(function(n) {
      n.remove();
    });
    const fields = step.fields || [];
    $emptyMsg.style.display = fields.length ? "none" : "flex";
    fields.forEach(function(field, idx) {
      const card = buildFieldCard(field, idx);
      $canvas.insertBefore(card, $emptyMsg);
    });
    $canvas.addEventListener("dragover", handleCanvasDragOver);
    $canvas.addEventListener("drop", handleCanvasDrop);
    $canvas.addEventListener("dragleave", handleCanvasDragLeave);
  }
  function fieldWidthKey(field) {
    if (!field || ["heading", "paragraph", "divider"].indexOf(field.type) >= 0) {
      return "full";
    }
    const plug = fieldPlugin(field.type);
    if (plug && plug.forceFullWidth) {
      return "full";
    }
    const w = String(field.width || "full");
    if (w === "half" || w === "third") {
      return w;
    }
    return "full";
  }
  function buildFieldCard(field, idx) {
    const ft = C.fieldTypes[field.type] || {};
    const wKey = fieldWidthKey(field);
    const card = el(
      "div",
      "cp-fb-cfield" + (wKey !== "full" ? " cp-fb-cfield--" + wKey : "") + (field.id === selectedFieldId ? " selected" : "")
    );
    card.dataset.fieldId = field.id;
    card.dataset.fieldIdx = idx;
    card.setAttribute("draggable", "true");
    card.appendChild(el("div", "cp-fb-cfield__grip", "&#8942;&#8942;"));
    const body = el("div", "cp-fb-cfield__body");
    let typeHtml = escHtml(ft.label || field.type);
    if (field.conditions && field.conditions.rules && field.conditions.rules.length) {
      typeHtml += '<span class="cp-fb-cfield__cond">' + escHtml(FS.conditional) + "</span>";
    }
    body.appendChild(el("div", "cp-fb-cfield__type", typeHtml));
    let labelHtml = field.label ? '<span class="cp-fb-cfield__label">' + escHtml(field.label) + "</span>" : '<span class="cp-fb-cfield__label cp-fb-cfield__label--empty">' + escHtml(FS.noLabelSet) + "</span>";
    if (field.required) {
      labelHtml += '<span class="cp-fb-cfield__req">*</span>';
    }
    const labelDiv = el("div", "", labelHtml);
    body.appendChild(labelDiv);
    const plug = fieldPlugin(field.type);
    if (plug && typeof plug.renderCanvasPreview === "function") {
      const previewHtml = plug.renderCanvasPreview(field);
      if (previewHtml) {
        body.appendChild(
          el("div", "cp-fb-cfield__preview", previewHtml)
        );
      }
    }
    const subParts = [];
    if (field.placeholder) {
      subParts.push(FS.examplePrefix + " " + field.placeholder);
    }
    if (field.help_text) {
      subParts.push(FS.helpPrefix + " " + field.help_text);
    }
    if (field.options && field.options.length) {
      subParts.push(field.options.length + " " + FS.choices);
    }
    if (subParts.length) {
      body.appendChild(
        el(
          "div",
          "cp-fb-cfield__sub",
          escHtml(subParts.join(" \xB7 "))
        )
      );
    }
    card.appendChild(body);
    const actions = el("div", "cp-fb-cfield__actions");
    extensionEach("cardActions", field, actions);
    const dupBtn = el("button", "cp-fb-cfield__btn", "&#x2398;");
    dupBtn.title = FS.duplicate;
    dupBtn.addEventListener("click", function(e) {
      e.stopPropagation();
      duplicateField(field.id);
    });
    actions.appendChild(dupBtn);
    if (!field.system) {
      const delBtn = el("button", "cp-fb-cfield__btn", "&#x2715;");
      delBtn.title = FS.deleteField;
      delBtn.addEventListener("click", function(e) {
        e.stopPropagation();
        removeField(field.id);
      });
      actions.appendChild(delBtn);
    }
    card.appendChild(actions);
    card.addEventListener("dragstart", function(e) {
      dragState = { type: "move", data: field.id };
      card.style.opacity = ".4";
      e.dataTransfer.effectAllowed = "move";
      e.dataTransfer.setData("text/plain", field.id);
    });
    card.addEventListener("dragend", function() {
      card.style.opacity = "";
      dragState = { type: null, data: null };
      clearDropIndicators();
    });
    card.addEventListener("click", function() {
      selectField(field.id);
    });
    card.addEventListener("dragover", function(e) {
      e.preventDefault();
      e.dataTransfer.dropEffect = dragState.type === "move" ? "move" : "copy";
      showDropIndicator(card, e);
    });
    return card;
  }
  function widthSegBtn(val, cur, label, barsHtml) {
    return '<button type="button" class="cp-fb-width-seg__btn' + (val === cur ? " is-active" : "") + '" data-width="' + val + '" aria-pressed="' + (val === cur ? "true" : "false") + '"><span class="cp-fb-width-seg__bars" aria-hidden="true">' + barsHtml + "</span><span>" + escHtml(label) + "</span></button>";
  }
  function showDropIndicator(card, e) {
    clearDropIndicators();
    const rect = card.getBoundingClientRect();
    const isRow = card.classList.contains("cp-fb-cfield--half") || card.classList.contains("cp-fb-cfield--third");
    const before = isRow ? e.clientX < rect.left + rect.width / 2 : e.clientY < rect.top + rect.height / 2;
    const indicator = el("div", "cp-fb-drop-indicator");
    if (before) {
      card.parentNode.insertBefore(indicator, card);
    } else {
      card.parentNode.insertBefore(indicator, card.nextSibling);
    }
  }
  function clearDropIndicators() {
    const inds = $canvas.querySelectorAll(".cp-fb-drop-indicator");
    inds.forEach(function(n) {
      n.remove();
    });
    const overs = $canvas.querySelectorAll(".drag-over");
    overs.forEach(function(n) {
      n.classList.remove("drag-over");
    });
  }
  function handleCanvasDragOver(e) {
    e.preventDefault();
    e.dataTransfer.dropEffect = dragState.type === "move" ? "move" : "copy";
    const cards = $canvas.querySelectorAll(".cp-fb-cfield");
    if (!cards.length) {
      $canvas.classList.add("drag-over");
    }
  }
  function handleCanvasDrop(e) {
    e.preventDefault();
    $canvas.classList.remove("drag-over");
    const step = getActiveStep();
    if (!step) {
      clearDropIndicators();
      return;
    }
    let insertIdx = step.fields.length;
    const indicator = $canvas.querySelector(".cp-fb-drop-indicator");
    if (indicator) {
      const nextCard = indicator.nextElementSibling;
      if (nextCard && nextCard.dataset && nextCard.dataset.fieldIdx !== void 0) {
        insertIdx = parseInt(nextCard.dataset.fieldIdx, 10);
      }
    }
    clearDropIndicators();
    if (dragState.type === "new") {
      const f = defaultField(dragState.data);
      step.fields.splice(insertIdx, 0, f);
      selectedFieldId = f.id;
    } else if (dragState.type === "factory") {
      const made = dragState.data();
      if (made) {
        step.fields.splice(insertIdx, 0, made);
        selectedFieldId = made.id;
      }
    } else if (dragState.type === "move") {
      const fid = dragState.data;
      let fromIdx = -1;
      for (let i = 0; i < step.fields.length; i++) {
        if (step.fields[i].id === fid) {
          fromIdx = i;
          break;
        }
      }
      if (fromIdx >= 0) {
        const moved = step.fields.splice(fromIdx, 1)[0];
        if (insertIdx > fromIdx) {
          insertIdx--;
        }
        step.fields.splice(insertIdx, 0, moved);
      }
    }
    dragState = { type: null, data: null };
    render();
    openInspector();
  }
  function handleCanvasDragLeave() {
    $canvas.classList.remove("drag-over");
  }
  function addFieldToStep(type, stepIdx) {
    if (!C.fieldTypes || !C.fieldTypes[type]) {
      return;
    }
    const step = getStep(stepIdx);
    if (!step) {
      return;
    }
    const f = defaultField(type);
    step.fields.push(f);
    selectedFieldId = f.id;
    render();
    openInspector();
  }
  function duplicateField(fieldId) {
    const step = getActiveStep();
    if (!step) {
      return;
    }
    for (let i = 0; i < step.fields.length; i++) {
      if (step.fields[i].id === fieldId) {
        const dup = JSON.parse(JSON.stringify(step.fields[i]));
        dup.id = genId("f");
        dup.label = (dup.label || "") + FS.copySuffix;
        step.fields.splice(i + 1, 0, dup);
        selectedFieldId = dup.id;
        render();
        openInspector();
        return;
      }
    }
  }
  function removeField(fieldId) {
    const step = getActiveStep();
    if (!step) {
      return;
    }
    step.fields = step.fields.filter(function(f) {
      return f.id !== fieldId;
    });
    if (selectedFieldId === fieldId) {
      selectedFieldId = null;
      closeInspector();
    }
    render();
  }
  function selectField(fieldId) {
    selectedFieldId = fieldId;
    render();
    openInspector();
  }
  function openInspector() {
    if (!selectedFieldId) {
      return;
    }
    const field = findFieldById(selectedFieldId);
    if (!field) {
      return;
    }
    $inspector.style.display = "";
    $layout.classList.add("inspector-open");
    renderInspectorContent(field);
  }
  function closeInspector() {
    selectedFieldId = null;
    $inspector.style.display = "none";
    $layout.classList.remove("inspector-open");
    renderCanvas();
  }
  function renderInspectorContent(field) {
    const ft = C.fieldTypes[field.type] || {};
    const plug = fieldPlugin(field.type);
    const isLayout = ["heading", "paragraph", "divider"].indexOf(field.type) >= 0;
    const isChoice = ["select", "radio", "checkbox"].indexOf(field.type) >= 0 || !!(plug && plug.isChoice);
    let html = "";
    document.getElementById("cp-fb-inspector-title").textContent = (ft.label || field.type) + FS.settingsSuffix;
    const hasVisualSection = !isLayout || field.type === "heading" || field.type === "paragraph";
    if (hasVisualSection) {
      html += '<details class="cp-fb-isection" open><summary class="cp-fb-isection__summary"><span class="cp-fb-isection__title">' + escHtml(FS.whatClientsSee) + '</span></summary><div class="cp-fb-isection__body">';
    }
    if (!isLayout || field.type === "heading") {
      html += '<div class="cp-fb-ifield">';
      html += "<label>" + escHtml(FS.questionOrLabel) + "</label>";
      html += '<input type="text" data-prop="label" value="' + escAttr(field.label) + '" placeholder="' + escAttr(FS.labelPlaceholder) + '" />';
      html += "</div>";
    }
    if (field.type === "heading" || field.type === "paragraph") {
      html += '<div class="cp-fb-ifield">';
      html += "<label>" + escHtml(FS.textToDisplay) + "</label>";
      html += '<textarea data-prop="content" placeholder="' + escAttr(FS.contentTypePlaceholder) + '">' + escHtml(field.content || "") + "</textarea>";
      html += "</div>";
    }
    if (!isLayout && field.type !== "checkbox" && field.type !== "radio" && field.type !== "file_upload" && !(plug && plug.hidePlaceholder)) {
      html += '<div class="cp-fb-ifield">';
      html += "<label>" + escHtml(FS.placeholderExample) + "</label>";
      html += '<input type="text" data-prop="placeholder" value="' + escAttr(field.placeholder || "") + '" placeholder="' + escAttr(FS.placeholderExampleValue) + '" />';
      html += "</div>";
    }
    if (!isLayout) {
      html += '<div class="cp-fb-ifield">';
      html += "<label>" + escHtml(FS.helpNote) + "</label>";
      html += '<input type="text" data-prop="help_text" value="' + escAttr(field.help_text || "") + '" placeholder="' + escAttr(FS.helpNotePlaceholder) + '" />';
      html += "</div>";
    }
    if (hasVisualSection) {
      html += "</div></details>";
    }
    if (!isLayout) {
      if (!(plug && plug.forceFullWidth)) {
        html += '<details class="cp-fb-isection" open><summary class="cp-fb-isection__summary"><span class="cp-fb-isection__title">' + escHtml(FS.layout) + '</span></summary><div class="cp-fb-isection__body">';
        html += '<div class="cp-fb-ifield">';
        html += "<label>" + escHtml(FS.fieldWidth) + "</label>";
        const curW = field.width === "half" || field.width === "third" ? field.width : "full";
        html += '<div class="cp-fb-width-seg" role="radiogroup" aria-label="' + escAttr(FS.fieldWidth) + '">';
        html += widthSegBtn(
          "full",
          curW,
          FS.fullWidth || "Full width",
          "<i></i>"
        );
        html += widthSegBtn(
          "half",
          curW,
          FS.halfWidth || "Half width",
          "<i></i><i></i>"
        );
        html += widthSegBtn(
          "third",
          curW,
          FS.thirdWidth || "One third",
          "<i></i><i></i><i></i>"
        );
        html += "</div>";
        html += "</div>";
        html += "</div></details>";
      }
      html += '<details class="cp-fb-isection"><summary class="cp-fb-isection__summary"><span class="cp-fb-isection__title">' + escHtml(FS.validation) + '</span></summary><div class="cp-fb-isection__body">';
      html += '<div class="cp-fb-itoggle cp-fb-itoggle--card">';
      html += '<input type="checkbox" data-prop="required" ' + (field.required ? "checked" : "") + " />";
      html += "<span>" + escHtml(FS.requiredHelp) + "</span>";
      html += "</div>";
      if (field.type === "number") {
        html += '<div class="cp-fb-ifield-grid">';
        html += '<div class="cp-fb-ifield"><label>' + escHtml(FS.minimum) + '</label><input type="number" data-prop="min" value="' + escAttr(field.min || "") + '" placeholder="' + escAttr(FS.noMin) + '" /></div>';
        html += '<div class="cp-fb-ifield"><label>' + escHtml(FS.maximum) + '</label><input type="number" data-prop="max" value="' + escAttr(field.max || "") + '" placeholder="' + escAttr(FS.noMax) + '" /></div>';
        html += '<div class="cp-fb-ifield"><label>' + escHtml(FS.step) + '</label><input type="number" data-prop="step" value="' + escAttr(field.step || "") + '" placeholder="' + escAttr(FS.stepPlaceholder) + '" /></div>';
        html += "</div>";
      }
      html += "</div></details>";
      if (field.type !== "file_upload" && !(plug && (plug.hideDefault || plug.replaceOptionsEditor))) {
        html += '<details class="cp-fb-isection"><summary class="cp-fb-isection__summary"><span class="cp-fb-isection__title">' + escHtml(FS.defaultValue) + '</span></summary><div class="cp-fb-isection__body">';
        html += '<div class="cp-fb-ifield">';
        html += "<label>" + escHtml(FS.preFilledValue) + "</label>";
        html += '<input type="text" data-prop="default" value="' + escAttr(field.default || "") + '" placeholder="' + escAttr(FS.leaveEmptyForDefault) + '" />';
        html += "</div>";
        html += "</div></details>";
      }
      if (field.type === "file_upload") {
        html += '<details class="cp-fb-isection"><summary class="cp-fb-isection__summary"><span class="cp-fb-isection__title">' + escHtml(FS.fileUploads) + '</span></summary><div class="cp-fb-isection__body">';
        html += '<div class="cp-fb-ifield">';
        html += "<label>" + escHtml(FS.allowedFileTypes) + "</label>";
        html += '<input type="text" data-prop="accept" value="' + escAttr(field.accept || "") + '" placeholder="' + escAttr(FS.allowedTypesPlaceholder) + '" />';
        html += '<div class="cp-fb-help">' + escHtml(FS.fileAcceptHelp) + "</div>";
        html += "</div>";
        html += '<div class="cp-fb-ifield">';
        html += "<label>" + escHtml(FS.maxFileSize) + "</label>";
        html += '<input type="number" data-prop="max_size_mb" value="' + escAttr(field.max_size_mb || 10) + '" min="1" />';
        html += "</div>";
        html += '<div class="cp-fb-itoggle cp-fb-itoggle--card">';
        html += '<input type="checkbox" data-prop="multiple" ' + (field.multiple ? "checked" : "") + " />";
        html += "<span>" + escHtml(FS.allowMultiple) + "</span>";
        html += "</div>";
        html += "</div></details>";
      }
    }
    if (plug && plug.replaceOptionsEditor && typeof plug.renderInspector === "function") {
      html += plug.renderInspector(field, {
        escHtml,
        escAttr,
        FS
      });
    } else if (isChoice) {
      html += '<details class="cp-fb-isection"><summary class="cp-fb-isection__summary"><span class="cp-fb-isection__title">' + escHtml(FS.answerChoices) + '</span></summary><div class="cp-fb-isection__body">';
      html += '<div class="cp-fb-ifield">';
      html += '<div class="cp-fb-opts" id="cp-fb-opts-list"></div>';
      html += '<button type="button" class="cp-fb-cond-add" id="cp-fb-add-opt">' + escHtml(FS.addChoice) + "</button>";
      html += "</div>";
      html += "</div></details>";
    }
    const conditionsHtml = isLayout ? null : extensionHtml("conditionsEditor", field);
    if (conditionsHtml !== null) {
      html += '<details class="cp-fb-isection"><summary class="cp-fb-isection__summary"><span class="cp-fb-isection__title">' + escHtml(FS.showHideLogic) + '</span></summary><div class="cp-fb-isection__body">' + conditionsHtml + "</div></details>";
    }
    $inspectorBody.innerHTML = html;
    if (isChoice && !(plug && plug.replaceOptionsEditor)) {
      renderOptionsEditor(field);
      const addOpt = document.getElementById("cp-fb-add-opt");
      if (addOpt) {
        addOpt.addEventListener("click", function() {
          if (!field.options) {
            field.options = [];
          }
          field.options.push({
            label: FS.optionPrefix + (field.options.length + 1),
            value: ""
          });
          renderOptionsEditor(field);
          renderCanvas();
        });
      }
    }
    extensionEach("bindConditionsEditor", field);
    $inspectorBody.querySelectorAll("[data-prop]").forEach(function(input) {
      const prop = input.dataset.prop;
      input.addEventListener("change", function() {
        if (input.type === "checkbox") {
          field[prop] = input.checked;
        } else {
          field[prop] = input.value;
        }
        renderCanvas();
      });
      input.addEventListener("input", function() {
        if (input.type !== "checkbox") {
          field[prop] = input.value;
        }
      });
    });
    $inspectorBody.querySelectorAll(".cp-fb-width-seg__btn").forEach(function(btn) {
      btn.addEventListener("click", function() {
        field.width = btn.getAttribute("data-width") || "full";
        $inspectorBody.querySelectorAll(".cp-fb-width-seg__btn").forEach(function(b) {
          const on = b === btn;
          b.classList.toggle("is-active", on);
          b.setAttribute(
            "aria-pressed",
            on ? "true" : "false"
          );
        });
        renderCanvas();
      });
    });
    if (plug && typeof plug.bindInspector === "function") {
      plug.bindInspector(field, $inspectorBody);
    }
  }
  window.mankaiFbRefreshInspector = function() {
    const f = getField(selectedFieldId);
    if (f) {
      renderInspectorContent(f);
    }
    renderCanvas();
  };
  window.mankaiFbRefreshCanvas = function() {
    renderCanvas();
  };
  let canvasRefreshTimer = null;
  function onFieldChanged() {
    if (canvasRefreshTimer) {
      clearTimeout(canvasRefreshTimer);
    }
    canvasRefreshTimer = setTimeout(function() {
      canvasRefreshTimer = null;
      renderCanvas();
    }, 40);
  }
  document.addEventListener("cp-fb-field-changed", onFieldChanged);
  function renderOptionsEditor(field) {
    const list = document.getElementById("cp-fb-opts-list");
    if (!list) {
      return;
    }
    if (!field.options) {
      field.options = [];
    }
    field.options = field.options.map(function(opt) {
      if (typeof opt === "string" || typeof opt === "number") {
        const s = String(opt);
        return { label: s, value: s };
      }
      if (!opt || typeof opt !== "object") {
        return { label: "", value: "" };
      }
      let lb = opt.label !== null && opt.label !== void 0 ? String(opt.label) : "";
      const vl = opt.value !== null && opt.value !== void 0 ? String(opt.value) : lb;
      if (!lb && vl) {
        lb = vl;
      }
      return { label: lb, value: vl };
    });
    list.innerHTML = "";
    (field.options || []).forEach(function(opt, idx) {
      const row = el("div", "cp-fb-opt-row");
      const shell = el("div", "cp-fb-opt-row__field");
      const inp = document.createElement("input");
      inp.type = "text";
      inp.value = choiceOptionLabel(opt);
      inp.placeholder = FS.optionLabel;
      inp.addEventListener("input", function() {
        field.options[idx].label = inp.value;
        if (!field.options[idx].value) {
          field.options[idx].value = inp.value;
        }
      });
      shell.appendChild(inp);
      const del = document.createElement("button");
      del.type = "button";
      del.className = "cp-fb-opt-row__remove";
      del.setAttribute("aria-label", FS.removeOption);
      del.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6L6 18M6 6l12 12"/></svg>';
      del.addEventListener("click", function() {
        field.options.splice(idx, 1);
        renderOptionsEditor(field);
        renderCanvas();
      });
      shell.appendChild(del);
      row.appendChild(shell);
      list.appendChild(row);
    });
  }
  const escAttr = escHtml;
  function setFbSaveDisabled(dis) {
    $saveBtns.forEach(function(b) {
      b.disabled = dis;
    });
  }
  function sendSave() {
    if (hooks && "function" === typeof hooks.save) {
      return hooks.save(form, C);
    }
    const body = new FormData();
    body.append("action", "mankai_fb_save_form");
    body.append("nonce", C.nonce);
    body.append("form_data", JSON.stringify(form));
    body.append("session_type_key", C.sessionTypeKey);
    body.append("form_post_id", C.formPostId);
    return fetch(C.ajaxUrl, {
      method: "POST",
      body,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json();
    });
  }
  if ($saveBtns.length) {
    $saveBtns.forEach(function($saveBtn) {
      $saveBtn.addEventListener("click", function() {
        if (typeof syncSettings === "function") {
          syncSettings();
        }
        setFbSaveDisabled(true);
        $saveStatus.textContent = FS.saving;
        sendSave().then(function(resp) {
          if (stopped) {
            return;
          }
          setFbSaveDisabled(false);
          if (resp.success) {
            window.mankaiPortalUnsavedGuard.saved($layout);
            if (window.mankaiPortalToast) {
              window.mankaiPortalToast.show({
                variant: "success",
                title: FS.toastSavedTitle,
                message: FS.toastSavedMessage
              });
            }
            $saveStatus.textContent = FS.savedBang;
            $saveStatus.style.color = "#16a34a";
            if (resp.data && resp.data.post_id) {
              C.formPostId = resp.data.post_id;
            }
            syncHeaderTitle();
            const $settingsTitle = document.getElementById(
              "cp-fb-settings-title"
            );
            if ($settingsTitle && typeof form.title === "string" && $settingsTitle.ownerDocument.activeElement !== $settingsTitle) {
              $settingsTitle.value = form.title;
            }
          } else {
            const em = resp.data && resp.data.message;
            if (window.mankaiPortalToast) {
              window.mankaiPortalToast.show({
                variant: "error",
                title: FS.toastErrorTitle,
                message: em || FS.toastSaveErrorMessage,
                suggestion: FS.toastSaveErrorSuggestion
              });
            }
            $saveStatus.textContent = FS.errorPrefix + (em || FS.saveFailed);
            $saveStatus.style.color = "#dc2626";
          }
          statusTimer = setTimeout(function() {
            $saveStatus.textContent = "";
            $saveStatus.style.color = "";
          }, 3e3);
        }).catch(function() {
          setFbSaveDisabled(false);
          if (window.mankaiPortalToast) {
            window.mankaiPortalToast.show({
              variant: "error",
              title: FS.toastErrorTitle,
              message: FS.toastSaveErrorMessage,
              suggestion: FS.toastNetworkSuggestion
            });
          }
          $saveStatus.textContent = FS.networkError;
          $saveStatus.style.color = "#dc2626";
        });
      });
    });
  }
  function renderSettingsPanel() {
    const s = form.settings || {};
    const isPh = C.mode === "photographer";
    const st = C.sessionType || {};
    const hasSessionType = isPh && st && typeof st === "object" && Object.keys(st).length > 0;
    const docs = C.docTemplates || [];
    let html = "";
    function factRow(label, valueHtml) {
      return '<div class="cp-fb-readonly-row"><span class="cp-fb-readonly-row__label">' + escHtml(label) + '</span><span class="cp-fb-readonly-row__value">' + valueHtml + "</span></div>";
    }
    html += '<div class="cp-fb-settings">';
    if (hasSessionType) {
      html += '<label class="cp-fb-switch-row" for="cp-fs-golden-hour-helper">';
      html += '<span class="cp-fb-switch-row__copy">';
      html += '<span class="cp-fb-switch-row__title">' + escHtml(FS.goldenHourShort || "Golden hour") + "</span>";
      html += '<span class="cp-fb-switch-row__hint">' + escHtml(FS.goldenHourHint || "Show on the booking calendar") + "</span>";
      html += "</span>";
      html += '<span class="cp-fb-switch">';
      html += '<input type="checkbox" class="cp-fb-switch__input" id="cp-fs-golden-hour-helper" role="switch" ' + (s.golden_hour_helper_enabled ? "checked" : "") + " />";
      html += '<span class="cp-fb-switch__track" aria-hidden="true"></span>';
      html += "</span></label>";
    }
    html += '<div class="cp-fb-ifield" id="cp-fb-sec-form-name"><label for="cp-fb-settings-title">' + escHtml(FS.formName) + "</label>";
    html += '<input type="text" id="cp-fb-settings-title" value="' + escAttr(form.title || "") + '" placeholder="' + escAttr(FS.formNamePlaceholder) + '" autocomplete="off" /></div>';
    if (hasSessionType) {
      const durLabel = String(st.duration_label || "");
      const retAmt = parseFloat(st.retainer_amount || 0);
      const retReq = !!st.retainer_required;
      const retVal = retReq ? escHtml(FS.yes || "Yes") + " \xB7 $" + retAmt.toFixed(2) : escHtml(FS.no || "No");
      const tplId = String(st.preset_contract_template_id || "").trim();
      let tplTitle = "";
      if (tplId) {
        docs.forEach(function(d) {
          if (String(d.id || "") === tplId) {
            tplTitle = String(d.title || "").trim();
          }
        });
        if (!tplTitle) {
          tplTitle = tplId;
        }
      }
      const contractVal = tplId && tplTitle ? escHtml(tplTitle) : escHtml(FS.noneShort || "None");
      html += '<div class="cp-fb-settings__facts" id="cp-fb-sec-session">';
      html += factRow(
        FS.appt_duration || "Duration",
        escHtml(durLabel)
      );
      html += factRow(
        FS.basePrice || "Base price",
        // rules-allow: file-size the price shows the site currency (symbol and decimals from PHP); splitting the file is in docs/BACKLOG.md.
        (FS.currencySymbol || "$") + parseFloat(st.base_price || 0).toFixed(
          typeof FS.currencyDecimals === "number" ? FS.currencyDecimals : 2
        )
      );
      html += factRow(
        FS.retainer || FS.retainerRequired || "Retainer",
        retVal
      );
      html += factRow(FS.contract || "Contract", contractVal);
      html += "</div>";
    }
    html += '<div class="cp-fb-settings__block" id="cp-fb-sec-confirmation">';
    html += '<div class="cp-fb-field-grid cp-fb-field-grid--2">';
    html += '<div class="cp-fb-ifield"><label>' + escHtml(FS.submitButtonText) + '</label><input type="text" id="cp-fs-btn-text" value="' + escAttr(s.button_text || FS.submit) + '" /></div>';
    html += '<div class="cp-fb-ifield"><label>' + escHtml(FS.redirectUrl) + '</label><input type="url" id="cp-fs-redirect" value="' + escAttr(s.redirect_url || "") + '" placeholder="' + escAttr(FS.redirectPlaceholder) + '" /></div>';
    html += "</div>";
    html += '<div class="cp-fb-ifield"><label>' + escHtml(FS.confirmationMessage) + '</label><textarea id="cp-fs-confirm-msg" rows="2" placeholder="' + escAttr(FS.confirmationPlaceholder) + '">' + escHtml(s.confirmation_msg || "") + "</textarea></div>";
    html += "</div>";
    (function() {
      const wfs = C.workflows || [];
      if (!wfs.length) {
        return;
      }
      html += '<div class="cp-fb-settings__block" id="cp-fb-sec-automation">';
      html += '<div class="cp-fb-ifield"><label>' + escHtml(FS.workflowLabel) + "</label>";
      html += '<select id="cp-fs-workflow">';
      html += '<option value="">' + escHtml(FS.noneWorkflow) + "</option>";
      wfs.forEach(function(w) {
        const sel = (s.on_submit_workflow || "") === w.id ? " selected" : "";
        html += '<option value="' + escAttr(w.id) + '"' + sel + ">" + escHtml(w.title) + "</option>";
      });
      html += "</select></div></div>";
    })();
    html += "</div>";
    document.getElementById("cp-fb-settings-body").innerHTML = html;
    const titleEl = document.getElementById("cp-fb-settings-title");
    if (titleEl && !titleEl.dataset.cpFbBound) {
      titleEl.dataset.cpFbBound = "1";
      titleEl.addEventListener("input", function() {
        form.title = titleEl.value;
        syncHeaderTitle();
      });
      titleEl.addEventListener("change", function() {
        form.title = (titleEl.value || "").trim();
        titleEl.value = form.title;
        syncHeaderTitle();
      });
    }
  }
  function syncSettings() {
    if (!settingsRendered) {
      return;
    }
    const s = form.settings;
    const v = function(id) {
      const e = document.getElementById(id);
      return e ? e.value : "";
    };
    s.redirect_url = v("cp-fs-redirect");
    s.confirmation_msg = v("cp-fs-confirm-msg");
    s.button_text = v("cp-fs-btn-text");
    s.jet_service_id = 0;
    s.jet_provider_id = 0;
    const wfEl = document.getElementById("cp-fs-workflow");
    if (wfEl) {
      s.on_submit_workflow = wfEl.value.trim();
    }
    const ghEl = document.getElementById("cp-fs-golden-hour-helper");
    if (ghEl) {
      s.golden_hour_helper_enabled = ghEl.checked;
    }
    const titleEl = document.getElementById("cp-fb-settings-title");
    if (titleEl) {
      form.title = (titleEl.value || "").trim();
      if (titleEl.ownerDocument.activeElement !== titleEl) {
        titleEl.value = form.title;
      }
    }
    syncHeaderTitle();
  }
  document.querySelectorAll(".cp-fb-sidebar__tab").forEach(function(tab) {
    tab.addEventListener("click", function() {
      const tabName = tab.getAttribute("data-tab") || "";
      document.querySelectorAll(".cp-fb-sidebar__tab").forEach(function(t) {
        t.classList.remove("is-active");
      });
      tab.classList.add("is-active");
      if (tabName === "settings") {
        renderSettingsPanel();
        settingsRendered = true;
      } else if (settingsRendered) {
        syncSettings();
        settingsRendered = false;
      }
      document.querySelectorAll(".cp-fb-sidebar__panel").forEach(function(p) {
        p.style.display = "none";
      });
      const panelEl = document.getElementById(
        "cp-fb-panel-" + tabName
      );
      if (panelEl) {
        panelEl.style.display = "";
      }
    });
  });
  $searchInput.addEventListener("input", function() {
    renderPalette($searchInput.value);
  });
  document.getElementById("cp-fb-inspector-close").addEventListener("click", closeInspector);
  (function() {
    const tog = document.getElementById("cp-fb-palette-toggle");
    const sb = document.getElementById("cp-fb-sidebar");
    if (!tog || !sb) {
      return;
    }
    tog.addEventListener("click", function() {
      const open = sb.classList.toggle("is-expanded");
      tog.classList.toggle("is-open", open);
      tog.setAttribute("aria-expanded", open ? "true" : "false");
    });
  })();
  function syncHeaderTitle() {
    const shellTitle = document.getElementById("cp-fb-shell-title-text");
    if (!shellTitle) {
      return;
    }
    const title = (form.title || "").trim() || FS.untitledForm;
    const tpl = FS.editingTitle || "Editing: %s";
    shellTitle.textContent = tpl.replace("%s", title);
  }
  function render() {
    renderPalette($searchInput ? $searchInput.value : "");
    renderStepNav();
    renderStepsList();
    renderCanvas();
    if (selectedFieldId) {
      openInspector();
    }
    syncHeaderTitle();
  }
  const builderApi = {
    config: C,
    strings: FS,
    form,
    el,
    escHtml,
    escAttr,
    genId,
    icon,
    defaultField,
    getAllFields,
    findFieldById,
    render,
    refreshPalette() {
      renderPalette($searchInput ? $searchInput.value : "");
    },
    setActiveStep(idx) {
      activeStepIdx = idx;
    },
    // Drag something onto the canvas: type 'factory' with a function that makes the field on drop.
    setDrag(type, data) {
      dragState = { type, data };
    },
    endDrag() {
      dragState = { type: null, data: null };
      clearDropIndicators();
    },
    // Adds a ready-made field to the end of the open step and opens its settings.
    addField(field) {
      const step = getActiveStep();
      if (!step) {
        return;
      }
      step.fields.push(field);
      selectedFieldId = field.id;
      render();
      openInspector();
    }
  };
  extensionEach("init", builderApi);
  render();
  return {
    stop() {
      stopped = true;
      document.removeEventListener(
        "cp-fb-field-changed",
        onFieldChanged
      );
      clearTimeout(canvasRefreshTimer);
      clearTimeout(statusTimer);
      delete window.mankaiFbRefreshInspector;
      delete window.mankaiFbRefreshCanvas;
      extensionEach("stop");
      fieldPlugins.forEach(function(p) {
        if (p && "function" === typeof p.stop) {
          p.stop();
        }
      });
    }
  };
};
(function() {
  "use strict";
  if (window.mankaiFormBuilderBooted || !document.getElementById("cp-fb-app") || !window.MANKAI_FB_CONFIG) {
    return;
  }
  window.mankaiFormBuilderBooted = true;
  window.mankaiFormBuilderStart(window.MANKAI_FB_CONFIG);
})();
