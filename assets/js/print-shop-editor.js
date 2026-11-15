(function() {
  "use strict";
  const cfg = window.cpPrintShopEditor || {};
  const i18n = cfg.i18n || {};
  let dirty = false;
  let mediaFrame = null;
  let saving = false;
  let guard = null;
  function toast(opts) {
    if (window.mankaiPortalToast && typeof window.mankaiPortalToast.show === "function") {
      window.mankaiPortalToast.show(opts);
      return;
    }
    if (opts && opts.message && window.console) {
      console.log((opts.title || "") + " " + opts.message);
    }
  }
  function confirmDialog(opts) {
    if (window.mankaiPortalDialog && typeof window.mankaiPortalDialog.confirm === "function") {
      return window.mankaiPortalDialog.confirm(opts);
    }
    return Promise.resolve(
      window.confirm(opts && (opts.message || opts.title) || "")
    );
  }
  function $(id) {
    return document.getElementById(id);
  }
  function fmt(tpl, who) {
    return String(tpl || "%s").replace("%s", who);
  }
  function sizeWho(w, h) {
    const wi = parseInt(w, 10);
    const hi = parseInt(h, 10);
    if (wi >= 1 && hi >= 1) {
      return wi + "x" + hi;
    }
    return i18n.newSize || "new size";
  }
  function setDirty(on) {
    dirty = !!on;
    if (guard) {
      if (dirty) {
        guard.markDirty();
      } else {
        guard.markClean();
      }
    }
    var save2 = $("psp-save");
    if (save2) {
      save2.disabled = !dirty || saving;
    }
  }
  function markDirty() {
    setDirty(true);
  }
  function hideErrors() {
    const box = $("psp-errors");
    if (!box) {
      return;
    }
    box.hidden = true;
    box.textContent = "";
  }
  function showErrors(messages) {
    const box = $("psp-errors");
    if (!box) {
      return;
    }
    box.textContent = "";
    (messages || []).forEach(function(msg) {
      const p = document.createElement("p");
      p.textContent = String(msg);
      box.appendChild(p);
    });
    box.hidden = !box.childNodes.length;
  }
  function closeCommon() {
    const menu = $("psp-common-menu");
    const btn = $("psp-add-common");
    if (menu) {
      menu.hidden = true;
    }
    if (btn) {
      btn.setAttribute("aria-expanded", "false");
    }
  }
  function presentSizes() {
    const out = {};
    const rows = document.querySelectorAll(
      '#psp-sizes tr[data-kind="size"]'
    );
    rows.forEach(function(tr) {
      const w = tr.querySelector('[data-k="w"]');
      const h = tr.querySelector('[data-k="h"]');
      const who = sizeWho(w && w.value, h && h.value);
      if (who !== (i18n.newSize || "new size")) {
        out[who] = true;
      }
    });
    return out;
  }
  function moneyHtml(dataK, aria) {
    const prefix = document.createElement("span");
    prefix.className = "cp-print-catalog-editor__money";
    const sym = document.createElement("span");
    sym.className = "crm-field__money-prefix";
    sym.setAttribute("aria-hidden", "true");
    sym.textContent = cfg.currency || "$";
    const input = document.createElement("input");
    input.type = "number";
    input.min = "0";
    input.step = "0.01";
    input.setAttribute("data-k", dataK);
    input.setAttribute("aria-label", aria);
    input.placeholder = i18n.moneyPlaceholder || "0.00";
    prefix.appendChild(sym);
    prefix.appendChild(input);
    return prefix;
  }
  function onSwitch(who, checked) {
    const lab = document.createElement("label");
    lab.className = "cp-print-catalog-editor__switch";
    const on = document.createElement("input");
    on.type = "checkbox";
    on.setAttribute("data-k", "enabled");
    on.checked = checked !== false;
    on.setAttribute("aria-label", fmt(i18n.onFor, who));
    const track = document.createElement("span");
    track.className = "cp-print-catalog-editor__switch-track";
    lab.appendChild(on);
    lab.appendChild(track);
    return lab;
  }
  function removeBtn(kind, who) {
    const rm = document.createElement("button");
    rm.type = "button";
    rm.className = "cp-print-catalog-editor__remove";
    rm.setAttribute("data-remove", kind);
    rm.setAttribute("aria-label", fmt(i18n.removeFor, who));
    const icon = document.createElement("span");
    icon.className = "dashicons dashicons-trash";
    icon.setAttribute("aria-hidden", "true");
    rm.appendChild(icon);
    return rm;
  }
  function addSizeRow(w, h, price, enabled) {
    const tbody = $("psp-sizes");
    if (!tbody) {
      return;
    }
    const who = sizeWho(w, h);
    const tr = document.createElement("tr");
    tr.setAttribute("data-kind", "size");
    tr.setAttribute("data-id", "");
    const tdSize = document.createElement("td");
    tdSize.className = "cp-print-catalog-editor__size-cell";
    const wrap = document.createElement("span");
    wrap.className = "cp-print-catalog-editor__wh";
    const wIn = document.createElement("input");
    wIn.type = "number";
    wIn.min = "1";
    wIn.step = "1";
    wIn.setAttribute("data-k", "w");
    wIn.placeholder = "W";
    if (w) {
      wIn.value = String(w);
    }
    wIn.setAttribute("aria-label", fmt(i18n.widthFor, who));
    const x = document.createElement("span");
    x.className = "cp-print-catalog-editor__wh-x";
    x.setAttribute("aria-hidden", "true");
    x.textContent = "x";
    const hIn = document.createElement("input");
    hIn.type = "number";
    hIn.min = "1";
    hIn.step = "1";
    hIn.setAttribute("data-k", "h");
    hIn.placeholder = "H";
    if (h) {
      hIn.value = String(h);
    }
    hIn.setAttribute("aria-label", fmt(i18n.heightFor, who));
    wrap.appendChild(wIn);
    wrap.appendChild(x);
    wrap.appendChild(hIn);
    tdSize.appendChild(wrap);
    const tdPrice = document.createElement("td");
    const money = moneyHtml("price", fmt(i18n.priceFor, who));
    if (price) {
      money.querySelector("input").value = String(price);
    }
    tdPrice.appendChild(money);
    const tdOn = document.createElement("td");
    tdOn.className = "cp-print-catalog-editor__on-cell";
    tdOn.appendChild(onSwitch(who, enabled));
    const tdRm = document.createElement("td");
    tdRm.appendChild(removeBtn("size", who));
    tr.appendChild(tdSize);
    tr.appendChild(tdPrice);
    tr.appendChild(tdOn);
    tr.appendChild(tdRm);
    tbody.appendChild(tr);
    relabelSizeRow(tr);
    markDirty();
  }
  function addFinishRow() {
    const tbody = $("psp-finishes");
    if (!tbody) {
      return;
    }
    const who = i18n.newFinish || "new finish";
    const tr = document.createElement("tr");
    tr.setAttribute("data-kind", "finish");
    tr.setAttribute("data-id", "");
    const tdName = document.createElement("td");
    const name = document.createElement("input");
    name.type = "text";
    name.setAttribute("data-k", "name");
    name.placeholder = i18n.finishPlaceholder || "Matte";
    name.setAttribute("aria-label", fmt(i18n.finishNameFor, who));
    tdName.appendChild(name);
    const tdExtra = document.createElement("td");
    tdExtra.appendChild(moneyHtml("extra", fmt(i18n.extraFor, who)));
    const tdRm = document.createElement("td");
    tdRm.appendChild(removeBtn("finish", who));
    tr.appendChild(tdName);
    tr.appendChild(tdExtra);
    tr.appendChild(tdRm);
    tbody.appendChild(tr);
    markDirty();
  }
  function addFrameRow() {
    const tbody = $("psp-frames");
    if (!tbody) {
      return;
    }
    const who = i18n.newFrame || "new frame";
    const tr = document.createElement("tr");
    tr.setAttribute("data-kind", "frame");
    tr.setAttribute("data-id", "");
    const tdName = document.createElement("td");
    const name = document.createElement("input");
    name.type = "text";
    name.setAttribute("data-k", "name");
    name.placeholder = i18n.framePlaceholder || "Wood";
    name.setAttribute("aria-label", fmt(i18n.frameNameFor, who));
    tdName.appendChild(name);
    const tdExtra = document.createElement("td");
    tdExtra.appendChild(moneyHtml("extra", fmt(i18n.extraFor, who)));
    const tdColor = document.createElement("td");
    tdColor.className = "cp-print-catalog-editor__color-cell";
    const color = document.createElement("input");
    color.type = "color";
    color.setAttribute("data-k", "color");
    color.value = "#1a1a1a";
    color.setAttribute("aria-label", fmt(i18n.colorFor, who));
    tdColor.appendChild(color);
    const tdPrev = document.createElement("td");
    tdPrev.className = "cp-print-catalog-editor__preview-cell";
    const width = document.createElement("input");
    width.type = "number";
    width.min = "0";
    width.max = "20";
    width.step = "1";
    width.setAttribute("data-k", "width");
    width.value = "0";
    width.placeholder = "0";
    width.setAttribute("aria-label", fmt(i18n.previewFor, who));
    tdPrev.appendChild(width);
    const tdRm = document.createElement("td");
    tdRm.appendChild(removeBtn("frame", who));
    tr.appendChild(tdName);
    tr.appendChild(tdExtra);
    tr.appendChild(tdColor);
    tr.appendChild(tdPrev);
    tr.appendChild(tdRm);
    tbody.appendChild(tr);
    markDirty();
  }
  function relabelSizeRow(tr) {
    const w = tr.querySelector('[data-k="w"]');
    const h = tr.querySelector('[data-k="h"]');
    const who = sizeWho(w && w.value, h && h.value);
    if (w) {
      w.setAttribute("aria-label", fmt(i18n.widthFor, who));
    }
    if (h) {
      h.setAttribute("aria-label", fmt(i18n.heightFor, who));
    }
    const price = tr.querySelector('[data-k="price"]');
    if (price) {
      price.setAttribute("aria-label", fmt(i18n.priceFor, who));
    }
    const on = tr.querySelector('[data-k="enabled"]');
    if (on) {
      on.setAttribute("aria-label", fmt(i18n.onFor, who));
    }
    const rm = tr.querySelector("[data-remove]");
    if (rm) {
      rm.setAttribute("aria-label", fmt(i18n.removeFor, who));
    }
  }
  function relabelNamedRow(tr, nameKey, extras) {
    const nameIn = tr.querySelector('[data-k="name"]');
    const who = nameIn && nameIn.value.trim() ? nameIn.value.trim() : extras.fallback;
    if (nameIn) {
      nameIn.setAttribute("aria-label", fmt(extras.nameTpl, who));
    }
    const extra = tr.querySelector('[data-k="extra"]');
    if (extra) {
      extra.setAttribute("aria-label", fmt(i18n.extraFor, who));
    }
    const color = tr.querySelector('[data-k="color"]');
    if (color) {
      color.setAttribute("aria-label", fmt(i18n.colorFor, who));
    }
    const width = tr.querySelector('[data-k="width"]');
    if (width) {
      width.setAttribute("aria-label", fmt(i18n.previewFor, who));
    }
    const rm = tr.querySelector("[data-remove]");
    if (rm) {
      rm.setAttribute("aria-label", fmt(i18n.removeFor, who));
    }
  }
  function renderCommon() {
    const menu = $("psp-common-menu");
    if (!menu) {
      return;
    }
    const used = presentSizes();
    const sizes = cfg.commonSizes || [];
    menu.textContent = "";
    sizes.forEach(function(pair) {
      const w = pair[0];
      const h = pair[1];
      const key = w + "x" + h;
      const btn = document.createElement("button");
      btn.type = "button";
      btn.className = "cp-print-catalog-editor__common-item";
      btn.setAttribute("data-common", key);
      if (used[key]) {
        btn.disabled = true;
      }
      btn.appendChild(document.createTextNode(key));
      const tag = document.createElement("span");
      tag.className = "cp-print-catalog-editor__common-hint";
      tag.textContent = used[key] ? i18n.added || "Added" : i18n.add || "Add";
      btn.appendChild(tag);
      menu.appendChild(btn);
    });
  }
  function numOrZero(el) {
    if (!el || el.value === "" || el.value === null) {
      return 0;
    }
    const n = parseFloat(el.value);
    return isNaN(n) ? 0 : n;
  }
  function collectShop() {
    const sizes = [];
    document.querySelectorAll('#psp-sizes tr[data-kind="size"]').forEach(function(tr) {
      const w = tr.querySelector('[data-k="w"]');
      const h = tr.querySelector('[data-k="h"]');
      const price = tr.querySelector('[data-k="price"]');
      const on = tr.querySelector('[data-k="enabled"]');
      sizes.push({
        id: tr.getAttribute("data-id") || "",
        w: w && w.value !== "" ? parseInt(w.value, 10) : 0,
        h: h && h.value !== "" ? parseInt(h.value, 10) : 0,
        price: numOrZero(price),
        enabled: !!(on && on.checked)
      });
    });
    const finishes = [];
    document.querySelectorAll('#psp-finishes tr[data-kind="finish"]').forEach(function(tr) {
      const name = tr.querySelector('[data-k="name"]');
      const extra = tr.querySelector('[data-k="extra"]');
      finishes.push({
        id: tr.getAttribute("data-id") || "",
        name: name ? name.value : "",
        extra: numOrZero(extra)
      });
    });
    const frames = [];
    document.querySelectorAll('#psp-frames tr[data-kind="frame"]').forEach(function(tr) {
      const name = tr.querySelector('[data-k="name"]');
      const extra = tr.querySelector('[data-k="extra"]');
      const color = tr.querySelector('[data-k="color"]');
      const width = tr.querySelector('[data-k="width"]');
      frames.push({
        id: tr.getAttribute("data-id") || "",
        name: name ? name.value : "",
        extra: numOrZero(extra),
        color: color && color.value ? color.value : "#1a1a1a",
        width: width && width.value !== "" ? parseInt(width.value, 10) : 0
      });
    });
    return {
      id: $("psp-id") && $("psp-id").value || "",
      name: $("psp-name") && $("psp-name").value || "",
      logo: $("psp-logo") && $("psp-logo").value || "",
      eta: $("psp-eta") && $("psp-eta").value || "",
      base: numOrZero($("psp-base")),
      note: $("psp-note") && $("psp-note").value || "",
      enabled: !!($("psp-enabled") && $("psp-enabled").checked),
      sizes,
      finishes,
      frames
    };
  }
  function editorUrl(id) {
    try {
      const u = new URL(window.location.href);
      u.searchParams.set("shop", id);
      return u.toString();
    } catch (e) {
      return (cfg.editUrl || "").replace(
        "SHOP_ID",
        encodeURIComponent(id)
      );
    }
  }
  function goGrid() {
    window.location.href = cfg.gridUrl || "/";
  }
  function requestClose() {
    if (!dirty) {
      goGrid();
      return;
    }
    window.cpPortalUnsavedGuard.ask().then(function(ok) {
      if (!ok) {
        return;
      }
      if (guard) {
        guard.markClean();
        guard.disable();
      }
      goGrid();
    });
  }
  function fieldHasFocus() {
    var el = document.activeElement;
    if (!el) {
      return false;
    }
    const tag = (el.tagName || "").toLowerCase();
    if (tag === "input" || tag === "select" || tag === "textarea") {
      return true;
    }
    if (el.closest && (el.closest(".wp-picker-container") || el.closest(".iris-picker"))) {
      return true;
    }
    return false;
  }
  function post(action, extra) {
    const body = new URLSearchParams();
    body.set("action", action);
    body.set("nonce", cfg.nonce || "");
    Object.keys(extra || {}).forEach(function(k) {
      body.set(k, extra[k]);
    });
    return fetch(cfg.ajaxUrl || "/wp-admin/admin-ajax.php", {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8"
      },
      body: body.toString()
    }).then(function(res) {
      return res.json();
    });
  }
  function save() {
    if (saving || !dirty) {
      return;
    }
    saving = true;
    const saveBtn = $("psp-save");
    if (saveBtn) {
      saveBtn.disabled = true;
    }
    hideErrors();
    post("mankai_portal_save_print_shop", {
      shop: JSON.stringify(collectShop())
    }).then(function(res) {
      saving = false;
      if (!res || !res.success) {
        const data = res && res.data;
        const msgs = data && data.messages ? data.messages : data ? [String(data)] : [i18n.saveFailed || "Save failed."];
        showErrors(msgs);
        toast({
          variant: "error",
          title: i18n.saveFailedTitle || "Not saved",
          message: msgs[0] || i18n.saveFailed || "Save failed."
        });
        setDirty(true);
        return;
      }
      const id = res.data && res.data.id ? String(res.data.id) : "";
      const isNew = $("psp-is-new") && $("psp-is-new").value === "1";
      toast({
        variant: "success",
        title: i18n.savedTitle || "Saved",
        message: i18n.savedMessage || "Print shop saved."
      });
      if (isNew && id) {
        setDirty(false);
        if (guard) {
          guard.disable();
        }
        window.location.href = editorUrl(id);
        return;
      }
      if (id && $("psp-id")) {
        $("psp-id").value = id;
      }
      setDirty(false);
    }).catch(function() {
      saving = false;
      showErrors([i18n.saveFailed || "Save failed."]);
      toast({
        variant: "error",
        title: i18n.saveFailedTitle || "Not saved",
        message: i18n.saveFailed || "Save failed."
      });
      setDirty(true);
    });
  }
  function openMedia() {
    if (typeof window.wp === "undefined" || !window.wp.media) {
      return;
    }
    if (mediaFrame) {
      mediaFrame.open();
      return;
    }
    mediaFrame = window.wp.media({
      title: i18n.mediaTitle || "Print shop image",
      button: { text: i18n.mediaButton || "Use image" },
      multiple: false,
      library: { type: "image" }
    });
    mediaFrame.on("select", function() {
      const att = mediaFrame.state().get("selection").first().toJSON();
      const input = $("psp-logo");
      const btn = $("psp-logo-btn");
      if (input) {
        input.value = String(att.id || "");
      }
      if (btn) {
        const url = att.sizes && att.sizes.medium ? att.sizes.medium.url : att.url;
        btn.classList.remove("is-empty");
        btn.innerHTML = "";
        const img = document.createElement("img");
        img.src = url;
        img.alt = "";
        const cap = document.createElement("span");
        cap.className = "cp-print-catalog-editor__logo-cap";
        cap.textContent = i18n.addImage || "Add image";
        btn.appendChild(img);
        btn.appendChild(cap);
      }
      markDirty();
    });
    mediaFrame.open();
  }
  function syncEnabledPill() {
    const input = $("psp-enabled");
    const pill = $("psp-enabled-pill");
    if (!input || !pill) {
      return;
    }
    const on = !!input.checked;
    pill.classList.toggle("is-on", on);
    pill.textContent = on ? i18n.active || "Active" : i18n.inactive || "Inactive";
  }
  function bind() {
    const editor = $("psp-editor");
    if (!editor) {
      return;
    }
    if (window.cpPortalUnsavedGuard && typeof window.cpPortalUnsavedGuard.init === "function") {
      guard = window.cpPortalUnsavedGuard.init({
        root: editor,
        exitSelector: "a.cp-nav-back, a.cp-ap-context-command-bar__back",
        saveSelector: ""
      });
    }
    const enabled = $("psp-enabled");
    if (enabled) {
      enabled.addEventListener("change", syncEnabledPill);
      syncEnabledPill();
    }
    editor.addEventListener("input", function(e) {
      const t = e.target;
      if (!t) {
        return;
      }
      const tr = t.closest("tr[data-kind]");
      if (tr && tr.getAttribute("data-kind") === "size") {
        relabelSizeRow(tr);
      }
      if (tr && tr.getAttribute("data-kind") === "finish") {
        relabelNamedRow(tr, "name", {
          fallback: i18n.newFinish || "new finish",
          nameTpl: i18n.finishNameFor
        });
      }
      if (tr && tr.getAttribute("data-kind") === "frame") {
        relabelNamedRow(tr, "name", {
          fallback: i18n.newFrame || "new frame",
          nameTpl: i18n.frameNameFor
        });
      }
      markDirty();
    });
    editor.addEventListener("change", function(e) {
      const t = e.target;
      if (!t) {
        return;
      }
      markDirty();
    });
    editor.addEventListener("click", function(e) {
      const rm = e.target.closest("[data-remove]");
      if (rm) {
        const row = rm.closest("tr");
        if (row) {
          row.parentNode.removeChild(row);
          markDirty();
        }
      }
    });
    const addSize = $("psp-add-size");
    if (addSize) {
      addSize.addEventListener("click", function() {
        addSizeRow("", "", "", true);
      });
    }
    const addFinish = $("psp-add-finish");
    if (addFinish) {
      addFinish.addEventListener("click", addFinishRow);
    }
    const addFrame = $("psp-add-frame");
    if (addFrame) {
      addFrame.addEventListener("click", addFrameRow);
    }
    const commonBtn = $("psp-add-common");
    if (commonBtn) {
      commonBtn.addEventListener("click", function() {
        const menu = $("psp-common-menu");
        if (!menu) {
          return;
        }
        if (menu.hidden) {
          renderCommon();
          menu.hidden = false;
          commonBtn.setAttribute("aria-expanded", "true");
        } else {
          closeCommon();
        }
      });
    }
    const commonMenu = $("psp-common-menu");
    if (commonMenu) {
      commonMenu.addEventListener("click", function(e) {
        const btn = e.target.closest("[data-common]");
        if (!btn || btn.disabled) {
          return;
        }
        const parts = (btn.getAttribute("data-common") || "").split(
          "x"
        );
        addSizeRow(
          parseInt(parts[0], 10) || "",
          parseInt(parts[1], 10) || "",
          "",
          true
        );
        renderCommon();
      });
    }
    const logoBtn = $("psp-logo-btn");
    if (logoBtn) {
      logoBtn.addEventListener("click", openMedia);
    }
    const saveBtn = $("psp-save");
    if (saveBtn) {
      saveBtn.addEventListener("click", save);
    }
    const del = $("psp-delete");
    if (del) {
      del.addEventListener("click", function() {
        confirmDialog({
          title: i18n.deleteTitle || "Delete this print shop?",
          message: i18n.deleteConfirm || "Delete this print shop?",
          danger: true,
          confirmLabel: i18n.deleteLabel || "Delete",
          cancelLabel: i18n.cancel || "Cancel"
        }).then(function(ok) {
          if (!ok) {
            return;
          }
          const id = $("psp-id") ? $("psp-id").value : "";
          post("mankai_portal_delete_print_shop", { id }).then(
            function(res) {
              if (res && res.success) {
                if (guard) {
                  guard.markClean();
                  guard.disable();
                }
                goGrid();
                return;
              }
              const data = res && res.data;
              const msg = data ? String(data) : i18n.deleteFailed || "Delete failed.";
              showErrors([msg]);
              toast({
                variant: "error",
                title: i18n.deleteFailedTitle || "Not deleted",
                message: msg
              });
            }
          );
        });
      });
    }
    document.addEventListener("click", function(e) {
      if (!e.target.closest || !e.target.closest(".cp-print-catalog-editor__common")) {
        closeCommon();
      }
    });
    document.addEventListener("keydown", function(e) {
      if (e.key !== "Escape") {
        return;
      }
      if (fieldHasFocus()) {
        return;
      }
      const menu = $("psp-common-menu");
      if (menu && !menu.hidden) {
        closeCommon();
        e.preventDefault();
        return;
      }
      e.preventDefault();
      requestClose();
    });
    setDirty(false);
  }
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", bind);
  } else {
    bind();
  }
})();
