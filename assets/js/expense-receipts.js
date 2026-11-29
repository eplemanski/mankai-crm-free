(function() {
  const ICON_SVGS = {
    pdf: '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8l-6-6z" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round"/><path d="M14 2v6h6M8 13h8M8 17h5" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"/></svg>',
    image: '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2.5" stroke="currentColor" stroke-width="1.75"/><circle cx="8.5" cy="8.5" r="1.75" fill="currentColor"/><path d="M21 15l-5.2-5.2a1 1 0 00-1.4 0L5 21" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/></svg>',
    file: '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M13 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V9l-7-7z" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round"/><path d="M13 2v7h7" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round"/></svg>'
  };
  const IMAGE_EXTS = [
    "jpg",
    "jpeg",
    "png",
    "gif",
    "webp",
    "heic",
    "bmp",
    "svg"
  ];
  function fileKindFromName(fname) {
    const ext = String(fname || "").split(".").pop().toLowerCase();
    if (ext === "pdf") {
      return "pdf";
    }
    if (IMAGE_EXTS.indexOf(ext) >= 0) {
      return "image";
    }
    return "file";
  }
  function fileMetaLabel(kind) {
    if (kind === "pdf") {
      return window.mankaiExpenseReceipts.i18n.pdfReceipt;
    }
    if (kind === "image") {
      return window.mankaiExpenseReceipts.i18n.imageReceipt;
    }
    return window.mankaiExpenseReceipts.i18n.receipt;
  }
  function buildChip(id, url, fname, onRemove) {
    const displayName = fname || window.mankaiExpenseReceipts.i18n.attachment.replace(
      "%d",
      String(id)
    );
    const kind = fileKindFromName(fname);
    const li = document.createElement("li");
    li.className = "cp-ex-file-chip";
    const link = document.createElement("a");
    link.className = "cp-ex-file-chip__link";
    link.href = url;
    link.target = "_blank";
    link.rel = "noopener";
    link.title = displayName;
    const icon = document.createElement("span");
    icon.className = "cp-ex-file-chip__icon cp-ex-file-chip__icon--" + kind;
    icon.innerHTML = ICON_SVGS[kind] || ICON_SVGS.file;
    const body = document.createElement("span");
    body.className = "cp-ex-file-chip__body";
    const name = document.createElement("span");
    name.className = "cp-ex-file-chip__name";
    name.textContent = displayName;
    const meta = document.createElement("span");
    meta.className = "cp-ex-file-chip__meta";
    meta.textContent = fileMetaLabel(kind) + " \xB7 " + window.mankaiExpenseReceipts.i18n.tapToOpen;
    body.appendChild(name);
    body.appendChild(meta);
    link.appendChild(icon);
    link.appendChild(body);
    const rm = document.createElement("button");
    rm.type = "button";
    rm.className = "cp-ex-file-chip__remove";
    rm.setAttribute(
      "aria-label",
      window.mankaiExpenseReceipts.i18n.remove.replace(
        "%s",
        displayName
      )
    );
    rm.innerHTML = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
    rm.addEventListener("click", function(e) {
      e.preventDefault();
      e.stopPropagation();
      onRemove(li);
    });
    li.appendChild(link);
    li.appendChild(rm);
    return li;
  }
  function showErr(errEl, msg) {
    if (!errEl) {
      return;
    }
    if (msg) {
      errEl.textContent = msg;
      errEl.removeAttribute("hidden");
    } else {
      errEl.textContent = "";
      errEl.setAttribute("hidden", "");
    }
  }
  function uploadOne(file) {
    const uploadCfg = window.mankaiExpenseReceipts.uploadCfg;
    const fd = new FormData();
    fd.append("action", "mankai_portal_expense_upload_receipt");
    fd.append("nonce", uploadCfg.nonce);
    fd.append("file", file);
    return fetch(uploadCfg.ajaxUrl, {
      method: "POST",
      body: fd,
      credentials: "same-origin"
    }).then(function(r) {
      if (!r.ok) {
        throw new Error(
          window.mankaiExpenseReceipts.i18n.uploadFailed
        );
      }
      return r.json();
    }).then(function(json) {
      if (!json || !json.success) {
        const m = json && json.data && json.data.message ? json.data.message : window.mankaiExpenseReceipts.i18n.uploadFailed;
        throw new Error(m);
      }
      return json.data;
    });
  }
  function bindDropZone(dropEl, fileEl, handleFiles) {
    fileEl.addEventListener("change", function() {
      handleFiles(fileEl.files);
    });
    fileEl.addEventListener("click", function(e) {
      e.stopPropagation();
    });
    let dragDepth = 0;
    dropEl.addEventListener("dragenter", function(e) {
      e.preventDefault();
      e.stopPropagation();
      dragDepth++;
      dropEl.classList.add("is-dragover");
    });
    dropEl.addEventListener("dragleave", function(e) {
      e.preventDefault();
      e.stopPropagation();
      dragDepth = Math.max(0, dragDepth - 1);
      if (!dragDepth) {
        dropEl.classList.remove("is-dragover");
      }
    });
    dropEl.addEventListener("dragover", function(e) {
      e.preventDefault();
      e.stopPropagation();
    });
    dropEl.addEventListener("drop", function(e) {
      e.preventDefault();
      e.stopPropagation();
      dragDepth = 0;
      dropEl.classList.remove("is-dragover");
      const dt = e.dataTransfer;
      if (dt && dt.files && dt.files.length) {
        handleFiles(dt.files);
      }
    });
    dropEl.addEventListener("keydown", function(e) {
      if (e.key === "Enter" || e.key === " ") {
        e.preventDefault();
        fileEl.click();
      }
    });
  }
  function setUp(zone, cfg) {
    const listEl = document.getElementById(cfg.list);
    const inputsEl = document.getElementById(cfg.inputs);
    const dropEl = zone;
    const fileEl = document.getElementById(cfg.file);
    if (!listEl || !inputsEl || !dropEl || !fileEl) {
      return;
    }
    const errEl = document.getElementById(cfg.error);
    const uploadedEl = document.getElementById(cfg.uploaded);
    function updateUploadedPanel() {
      if (!uploadedEl) {
        return;
      }
      if (listEl.children.length > 0) {
        uploadedEl.removeAttribute("hidden");
      } else {
        uploadedEl.setAttribute("hidden", "");
      }
    }
    function addHidden(id) {
      const inp = document.createElement("input");
      inp.type = "hidden";
      inp.name = "cp_expense_receipt_ids[]";
      inp.value = String(id);
      inputsEl.appendChild(inp);
    }
    function addRow(id, url, fname) {
      const li = buildChip(id, url, fname, function(chip) {
        inputsEl.querySelectorAll(
          'input[name="cp_expense_receipt_ids[]"]'
        ).forEach(function(h) {
          if (h.value === String(id)) {
            h.remove();
          }
        });
        chip.remove();
        updateUploadedPanel();
      });
      listEl.appendChild(li);
      updateUploadedPanel();
    }
    cfg.rows.forEach(function(r) {
      addRow(r[0], r[1], r[2]);
    });
    updateUploadedPanel();
    const spin = dropEl.querySelector(".cp-ex-files-dropzone__spinner");
    function setBusy(on) {
      dropEl.classList.toggle("is-busy", !!on);
      dropEl.setAttribute("aria-busy", on ? "true" : "false");
      if (spin) {
        spin.hidden = !on;
      }
    }
    function handleFiles(fileList) {
      const files = Array.prototype.slice.call(fileList || []);
      if (!files.length) {
        return;
      }
      showErr(errEl, "");
      let i = 0;
      function next() {
        if (i >= files.length) {
          setBusy(false);
          fileEl.value = "";
          return;
        }
        const f = files[i++];
        setBusy(true);
        uploadOne(f).then(function(d) {
          const id = d.id, url = d.url || "", fn = d.filename || "";
          addHidden(id);
          addRow(id, url, fn);
          next();
        }).catch(function(e) {
          showErr(
            errEl,
            e && e.message ? e.message : String(e)
          );
          next();
        });
      }
      next();
    }
    bindDropZone(dropEl, fileEl, handleFiles);
  }
  function setUpAll() {
    document.querySelectorAll("[data-cp-ex-receipts]").forEach(function(zone) {
      if (zone.getAttribute("data-cp-ex-receipts-bound")) {
        return;
      }
      zone.setAttribute("data-cp-ex-receipts-bound", "1");
      setUp(
        zone,
        JSON.parse(zone.getAttribute("data-cp-ex-receipts"))
      );
    });
  }
  setUpAll();
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", setUpAll);
  }
})();
