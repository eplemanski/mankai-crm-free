(function() {
  const CFG = window.mankaiClientsImport;
  const app = document.getElementById("cp-import-app");
  if (!app) {
    return;
  }
  const fileInput = document.getElementById("cpimp-file");
  const dropzone = document.getElementById("cpimp-dropzone");
  const filenameEl = document.getElementById("cpimp-filename");
  const clearBtn = document.getElementById("cpimp-clear");
  const previewBtn = document.getElementById("cpimp-preview");
  const uploadMsg = document.getElementById("cpimp-upload-msg");
  const stepMap = document.getElementById("cps-sec-import-map");
  const colsBody = document.getElementById("cpimp-cols");
  const totalHint = document.getElementById("cpimp-total-hint");
  const runBtn = document.getElementById("cpimp-run");
  const cancelBtn = document.getElementById("cpimp-cancel");
  const progress = document.getElementById("cpimp-progress");
  const barFill = document.getElementById("cpimp-bar-fill");
  const runMsg = document.getElementById("cpimp-run-msg");
  const resultBox = document.getElementById("cpimp-result");
  const state = { token: "", total: 0, headers: [] };
  function setMsg(el, text, isError) {
    el.textContent = text || "";
    el.classList.toggle("is-error", !!isError);
  }
  function updateFileDisplay() {
    const file = fileInput.files && fileInput.files[0];
    if (!file) {
      dropzone.classList.remove("is-selected");
      filenameEl.hidden = true;
      filenameEl.textContent = "";
      clearBtn.hidden = true;
      return;
    }
    dropzone.classList.add("is-selected");
    filenameEl.hidden = false;
    filenameEl.textContent = file.name;
    clearBtn.hidden = false;
    setMsg(uploadMsg, "", false);
  }
  function assignFile(file) {
    if (!file) {
      return;
    }
    const dt = new DataTransfer();
    dt.items.add(file);
    fileInput.files = dt.files;
    updateFileDisplay();
  }
  fileInput.addEventListener("change", updateFileDisplay);
  clearBtn.addEventListener("click", function(e) {
    e.preventDefault();
    e.stopPropagation();
    fileInput.value = "";
    updateFileDisplay();
    setMsg(uploadMsg, "", false);
  });
  ["dragenter", "dragover"].forEach(function(evt) {
    dropzone.addEventListener(evt, function(e) {
      e.preventDefault();
      e.stopPropagation();
      dropzone.classList.add("is-dragover");
    });
  });
  ["dragleave", "drop"].forEach(function(evt) {
    dropzone.addEventListener(evt, function(e) {
      e.preventDefault();
      e.stopPropagation();
      dropzone.classList.remove("is-dragover");
    });
  });
  dropzone.addEventListener("drop", function(e) {
    const file = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
    if (!file) {
      return;
    }
    const name = (file.name || "").toLowerCase();
    if (!name.endsWith(".csv")) {
      setMsg(uploadMsg, CFG.i18n.noFile, true);
      return;
    }
    assignFile(file);
  });
  dropzone.addEventListener("keydown", function(e) {
    if (e.key === "Enter" || e.key === " ") {
      e.preventDefault();
      fileInput.click();
    }
  });
  const CHEVRON = '<svg class="cps-ctl__chevron" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M6 9l6 6 6-6"/></svg>';
  function fieldSelect(idx, guess, name) {
    const wrap = document.createElement("div");
    wrap.className = "cps-ctl cps-ctl--select cps-ctl--full";
    const sel = document.createElement("select");
    sel.className = "cps-ctl__input cpimp-col";
    sel.setAttribute("data-idx", idx);
    sel.setAttribute(
      "aria-label",
      CFG.i18n.importAs.replace("%s", name)
    );
    Object.keys(CFG.fields).forEach(function(val) {
      const opt = document.createElement("option");
      opt.value = val;
      opt.textContent = CFG.fields[val];
      if (val === guess) {
        opt.selected = true;
      }
      sel.appendChild(opt);
    });
    wrap.appendChild(sel);
    wrap.insertAdjacentHTML("beforeend", CHEVRON);
    return wrap;
  }
  previewBtn.addEventListener("click", function() {
    if (!fileInput.files || !fileInput.files.length) {
      setMsg(uploadMsg, CFG.i18n.noFile, true);
      return;
    }
    setMsg(uploadMsg, CFG.i18n.reading, false);
    const reader = new FileReader();
    reader.onload = function(e) {
      const fd = new FormData();
      fd.append("action", "mankai_import_clients_preview");
      fd.append("nonce", CFG.nonce);
      fd.append("csv_text", e.target.result || "");
      fetch(CFG.ajaxUrl, {
        method: "POST",
        body: fd,
        credentials: "same-origin"
      }).then(function(r) {
        return r.json();
      }).then(function(res) {
        if (!res || !res.success) {
          setMsg(
            uploadMsg,
            res && res.data && res.data.message || CFG.i18n.error,
            true
          );
          return;
        }
        setMsg(uploadMsg, "", false);
        buildMapping(res.data);
      }).catch(function() {
        setMsg(uploadMsg, CFG.i18n.uploadFailed, true);
      });
    };
    reader.readAsText(fileInput.files[0]);
  });
  function buildMapping(data) {
    state.token = data.token;
    state.total = data.total;
    state.headers = data.headers || [];
    colsBody.innerHTML = "";
    const sample = data.sample || [];
    state.headers.forEach(function(h, idx) {
      const tr = document.createElement("tr");
      const tdName = document.createElement("td");
      const name = h || CFG.i18n.column.replace("%d", idx + 1);
      tdName.textContent = name;
      const tdSample = document.createElement("td");
      tdSample.className = "cps-import__sample";
      const bits = sample.map(function(row) {
        return row && row[idx] !== null && row[idx] !== void 0 ? row[idx] : "";
      }).filter(Boolean).slice(0, 2);
      tdSample.textContent = bits.join(", ");
      const tdSel = document.createElement("td");
      tdSel.appendChild(
        fieldSelect(
          idx,
          data.guess && data.guess[idx] || "",
          name
        )
      );
      tr.appendChild(tdName);
      tr.appendChild(tdSample);
      tr.appendChild(tdSel);
      colsBody.appendChild(tr);
    });
    totalHint.textContent = data.total === 1 ? CFG.i18n.oneRow : CFG.i18n.rows.replace("%d", data.total);
    stepMap.hidden = false;
    resultBox.hidden = true;
    progress.hidden = true;
    stepMap.scrollIntoView({ behavior: "smooth", block: "nearest" });
  }
  function gatherMapping() {
    const map = {};
    let emailMapped = false;
    document.querySelectorAll(".cpimp-col").forEach(function(sel) {
      const v = sel.value;
      map[sel.getAttribute("data-idx")] = v;
      if (v === "email") {
        emailMapped = true;
      }
    });
    return { map, emailMapped };
  }
  function emailMode() {
    const checked = document.querySelector(
      'input[name="cpimp_email_mode"]:checked'
    );
    return checked ? checked.value : "none";
  }
  cancelBtn.addEventListener("click", function() {
    stepMap.hidden = true;
    fileInput.value = "";
    updateFileDisplay();
    setMsg(uploadMsg, "", false);
  });
  function finishImport(t) {
    setMsg(runMsg, CFG.i18n.doneMsg, false);
    runBtn.disabled = false;
    cancelBtn.disabled = false;
    resultBox.textContent = "";
    const head = document.createElement("strong");
    head.textContent = CFG.i18n.doneMsg;
    resultBox.appendChild(head);
    [
      [CFG.i18n.created, t.created],
      [CFG.i18n.skippedExisting, t.skipped_existing],
      [CFG.i18n.skippedInvalid, t.skipped_invalid],
      [CFG.i18n.failed, t.failed]
    ].forEach(function(line) {
      const row = document.createElement("div");
      row.textContent = line[0].replace("%d", line[1]);
      resultBox.appendChild(row);
    });
    resultBox.hidden = false;
  }
  function runChunk(job, offset) {
    const fd = new FormData();
    fd.append("action", "mankai_import_clients_run");
    fd.append("nonce", CFG.nonce);
    fd.append("token", state.token);
    fd.append("mapping", job.mappingJson);
    fd.append("email_mode", job.mode);
    fd.append("offset", offset);
    fetch(CFG.ajaxUrl, {
      method: "POST",
      body: fd,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json();
    }).then(function(res) {
      if (!res || !res.success) {
        setMsg(
          runMsg,
          res && res.data && res.data.message || CFG.i18n.error,
          true
        );
        runBtn.disabled = false;
        cancelBtn.disabled = false;
        return;
      }
      const d = res.data;
      job.totals.created += d.created;
      job.totals.skipped_existing += d.skipped_existing;
      job.totals.skipped_invalid += d.skipped_invalid;
      job.totals.failed += d.failed;
      const pct = d.total ? Math.min(
        100,
        Math.round(d.next_offset / d.total * 100)
      ) : 100;
      barFill.style.width = pct + "%";
      if (d.done) {
        finishImport(job.totals);
      } else {
        runChunk(job, d.next_offset);
      }
    }).catch(function() {
      setMsg(runMsg, CFG.i18n.midway, true);
      runBtn.disabled = false;
      cancelBtn.disabled = false;
    });
  }
  runBtn.addEventListener("click", function() {
    const g = gatherMapping();
    if (!g.emailMapped) {
      setMsg(runMsg, CFG.i18n.needEmail, true);
      progress.hidden = false;
      return;
    }
    window.mankaiPortalDialog.confirm({
      title: CFG.i18n.confirmTitle,
      message: CFG.i18n.confirm,
      confirmLabel: CFG.i18n.confirmOk
    }).then(function(yes) {
      if (yes) {
        startImport(g);
      }
    });
  });
  function startImport(g) {
    runBtn.disabled = true;
    cancelBtn.disabled = true;
    progress.hidden = false;
    resultBox.hidden = true;
    setMsg(runMsg, CFG.i18n.importing, false);
    runChunk(
      {
        totals: {
          created: 0,
          skipped_existing: 0,
          skipped_invalid: 0,
          failed: 0
        },
        mappingJson: JSON.stringify(g.map),
        mode: emailMode()
      },
      0
    );
  }
})();
