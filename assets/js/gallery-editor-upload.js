(function() {
  const HANDLE = "mankai-gallery-editor-upload";
  const parts = window.MankaiGalleryEditorParts = window.MankaiGalleryEditorParts || {};
  if (parts[HANDLE]) {
    return;
  }
  let started = false;
  let generation = 0;
  let cfg = {};
  let T = {};
  let tiles = null;
  const offs = [];
  const waits = /* @__PURE__ */ new Set();
  const MIN_CHUNK = 16384;
  const RETRIES = 5;
  const STOP = new Error("stopped");
  let items = [];
  let running = null;
  let tray = null;
  const byId = (id) => document.getElementById(id);
  const fmt = (text, ...values) => {
    let n = 0;
    return String(text || "").replace(/%(\d\$)?[sd]/g, (m, pos) => {
      const at = pos ? parseInt(pos, 10) - 1 : n++;
      return values[at] === void 0 ? "" : String(values[at]);
    });
  };
  const wait = (ms) => new Promise((done) => {
    const one = { done };
    one.id = window.setTimeout(() => {
      waits.delete(one);
      done();
    }, ms);
    waits.add(one);
  });
  function size(bytes) {
    const units = ["B", "KB", "MB", "GB", "TB"];
    let value = Math.max(0, Number(bytes) || 0);
    let unit = 0;
    while (value >= 1024 && unit < units.length - 1) {
      value /= 1024;
      unit++;
    }
    const digits = unit >= 2 && value < 100 ? 1 : 0;
    return value.toFixed(digits).replace(/\.0$/, "") + " " + units[unit];
  }
  function kindOf(file) {
    const dot = file.name.lastIndexOf(".");
    const ext = dot < 0 ? "" : file.name.slice(dot + 1).toLowerCase();
    return cfg.kinds && cfg.kinds[ext] || "";
  }
  function ensureTray() {
    if (tray) {
      return tray;
    }
    tray = document.createElement("section");
    tray.className = "cp-g-upload-tray";
    tray.setAttribute("aria-label", T.uploads || "Uploads");
    tray.innerHTML = '<header class="cp-g-upload-tray__head"><span class="cp-g-rail-item__icon cp-g-upload-tray__rail-icon" aria-hidden="true">' + uploadRailIcon() + '</span><p class="cp-g-upload-tray__title" aria-live="polite"></p><button type="button" class="cp-g-upload-tray__icon cp-g-upload-tray__toggle" aria-expanded="true"></button><button type="button" class="cp-g-upload-tray__icon cp-g-upload-tray__close" hidden></button></header><ul class="cp-g-upload-tray__list"></ul>';
    const toggle = tray.querySelector(".cp-g-upload-tray__toggle");
    const close = tray.querySelector(".cp-g-upload-tray__close");
    toggle.setAttribute("aria-label", T.hide || "Hide uploads");
    toggle.innerHTML = chevron();
    close.setAttribute("aria-label", T.close || "Close");
    close.innerHTML = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6L6 18M6 6l12 12"/></svg>';
    toggle.addEventListener("click", () => {
      const open = tray.classList.toggle("is-collapsed");
      toggle.setAttribute("aria-expanded", open ? "false" : "true");
      toggle.setAttribute(
        "aria-label",
        open ? T.show || "Show uploads" : T.hide || "Hide uploads"
      );
    });
    close.addEventListener("click", clearFinished);
    document.body.appendChild(tray);
    return tray;
  }
  function chevron() {
    return '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>';
  }
  function uploadRailIcon() {
    return '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>';
  }
  function addRow(item) {
    const list = ensureTray().querySelector(".cp-g-upload-tray__list");
    const row = document.createElement("li");
    row.className = "cp-g-upload-row";
    row.innerHTML = '<div class="cp-g-upload-row__top"><span class="cp-g-upload-row__name"></span><span class="cp-g-upload-row__meta"></span></div><div class="cp-g-upload-row__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100"><span class="cp-g-upload-row__fill"></span></div><p class="cp-g-upload-row__note" hidden></p><div class="cp-g-upload-row__actions"><button type="button" class="crm-btn crm-btn--secondary crm-btn--sm cp-g-upload-row__pause"></button><button type="button" class="crm-btn crm-btn--secondary crm-btn--sm cp-g-upload-row__cancel"></button></div>';
    row.querySelector(".cp-g-upload-row__name").textContent = item.file.name;
    row.querySelector(".cp-g-upload-row__name").title = item.file.name;
    row.querySelector(".cp-g-upload-row__cancel").textContent = T.cancel || "Cancel";
    row.querySelector(".cp-g-upload-row__pause").addEventListener(
      "click",
      () => togglePause(item)
    );
    row.querySelector(".cp-g-upload-row__cancel").addEventListener(
      "click",
      () => cancel(item)
    );
    list.appendChild(row);
    item.row = row;
    paint(item);
  }
  function paint(item) {
    const row = item.row;
    if (!row) {
      return;
    }
    const pct = item.file.size > 0 ? Math.min(
      100,
      Math.floor(item.sent / item.file.size * 100)
    ) : 0;
    const words = {
      waiting: T.waiting,
      uploading: (T.uploading || "Uploading") + " " + pct + "%",
      saving: T.saving,
      paused: T.paused,
      done: T.done,
      failed: T.failed
    };
    row.className = "cp-g-upload-row is-" + item.state;
    row.querySelector(".cp-g-upload-row__meta").textContent = size(item.file.size) + " \xB7 " + (words[item.state] || "");
    const bar = row.querySelector(".cp-g-upload-row__bar");
    bar.style.setProperty(
      "--cp-upload-pct",
      ("done" === item.state ? 100 : pct) + "%"
    );
    bar.setAttribute(
      "aria-valuenow",
      String("done" === item.state ? 100 : pct)
    );
    const note = row.querySelector(".cp-g-upload-row__note");
    note.textContent = item.note || "";
    note.hidden = !item.note;
    note.classList.toggle("is-warning", !!item.warning);
    const pause = row.querySelector(".cp-g-upload-row__pause");
    const cancelBtn = row.querySelector(".cp-g-upload-row__cancel");
    const live = ["waiting", "uploading", "paused"].includes(
      item.state
    );
    const failed = "failed" === item.state;
    pause.hidden = !(live || failed && !item.final);
    pause.textContent = {
      paused: T.resume,
      failed: T.retry
    }[item.state] || T.pause;
    cancelBtn.hidden = !(live || failed);
    cancelBtn.textContent = failed ? T.remove : T.cancel;
    paintHeading();
  }
  function paintHeading() {
    if (!tray) {
      return;
    }
    const active = items.filter(
      (it) => ["waiting", "uploading", "saving", "paused"].includes(it.state)
    );
    const done = items.filter((it) => "done" === it.state).length;
    const failed = items.filter((it) => "failed" === it.state).length;
    const title = tray.querySelector(".cp-g-upload-tray__title");
    if (active.length) {
      title.textContent = fmt(
        T.uploadingOf,
        done + failed + 1,
        items.length
      );
    } else {
      title.textContent = (1 === done ? T.doneOne : fmt(T.doneMany, done)) + (failed ? " \xB7 " + fmt(T.failedMany, failed) : "");
    }
    tray.querySelector(".cp-g-upload-tray__close").hidden = active.length > 0;
    tray.classList.toggle("is-busy", active.length > 0);
  }
  function clearFinished() {
    for (let i = items.length - 1; i >= 0; i--) {
      if (["done", "failed", "cancelled"].includes(items[i].state)) {
        if (items[i].row) {
          items[i].row.remove();
        }
        items.splice(i, 1);
      }
    }
    if (!items.length && tray) {
      tray.remove();
      tray = null;
    }
  }
  function send(item, fields, blob, field, onProgress) {
    return new Promise((resolve) => {
      if (item.stopping) {
        resolve({ status: -1, json: null, text: "" });
        return;
      }
      const own = item.cfg;
      const xhr = new XMLHttpRequest();
      const body = new FormData();
      body.append("nonce", own.nonce || "");
      body.append("gallery_id", String(own.galleryId || 0));
      Object.keys(fields).forEach(
        (key) => body.append(key, String(fields[key]))
      );
      if (blob) {
        body.append(
          field,
          blob,
          "file" === field ? item.file.name : "blob"
        );
      }
      xhr.open("POST", own.ajaxUrl);
      xhr.withCredentials = true;
      if (onProgress) {
        xhr.upload.addEventListener("progress", (e) => {
          if (e.lengthComputable) {
            onProgress(
              Math.min(e.loaded, blob ? blob.size : 0)
            );
          }
        });
      }
      const finish = (status) => {
        item.xhr = null;
        let json = null;
        try {
          json = JSON.parse(xhr.responseText);
        } catch {
          json = null;
        }
        resolve({
          status,
          json,
          text: String(xhr.responseText || "")
        });
      };
      xhr.addEventListener("load", () => finish(xhr.status));
      xhr.addEventListener("error", () => finish(0));
      xhr.addEventListener("abort", () => finish(-1));
      item.xhr = xhr;
      xhr.send(body);
    });
  }
  async function request(item, fields, blob, field, onProgress) {
    for (let attempt = 0; ; attempt++) {
      const res = await send(item, fields, blob, field, onProgress);
      if (-1 === res.status || item.stopping) {
        throw STOP;
      }
      if (res.json && "boolean" === typeof res.json.success) {
        return {
          ok: res.json.success,
          status: res.status,
          data: res.json.data || {}
        };
      }
      if (413 === res.status || blob && "0" === res.text.trim()) {
        return { tooBig: true };
      }
      if (attempt >= RETRIES) {
        return {
          ok: false,
          status: res.status,
          data: { message: T.requestFailed }
        };
      }
      item.note = T.retrying;
      paint(item);
      await wait(1e3 * Math.pow(2, attempt));
      if (item.stopping) {
        throw STOP;
      }
      item.note = "";
    }
  }
  function failure(answer) {
    const data = answer && answer.data;
    const words = "string" === typeof answer ? answer : data && ("string" === typeof data ? data : data.message) || T.requestFailed;
    return new Error(words);
  }
  async function uploadWhole(item) {
    const res = await request(
      item,
      { action: "mankai_portal_gallery_ingest" },
      item.file,
      "file",
      (sent) => {
        item.sent = sent;
        item.state = sent >= item.file.size ? "saving" : item.state;
        paint(item);
      }
    );
    if (res.tooBig) {
      item.state = "uploading";
      item.chunk = Math.max(MIN_CHUNK, Math.floor(item.chunk / 2));
      item.whole = false;
      return uploadInPieces(item);
    }
    if (!res.ok) {
      throw failure(res);
    }
    return res.data;
  }
  async function startPieces(item) {
    if (item.id) {
      const state = await request(item, {
        action: "mankai_gallery_upload_status",
        id: item.id
      });
      if (state.ok) {
        item.sent = item.offset = state.data.offset;
        return;
      }
      if (404 !== state.status) {
        throw failure(state);
      }
      item.id = "";
    }
    const res = await request(item, {
      action: "mankai_gallery_upload_start",
      name: item.file.name,
      size: item.file.size,
      type: item.file.type || "",
      last_modified: item.file.lastModified || 0
    });
    if (!res.ok) {
      throw failure(res);
    }
    item.id = res.data.id;
    item.sent = item.offset = res.data.offset;
    item.chunk = Math.min(item.chunk, res.data.chunk || item.chunk);
  }
  async function uploadInPieces(item) {
    await startPieces(item);
    while (item.offset < item.file.size) {
      const piece = item.file.slice(
        item.offset,
        Math.min(item.file.size, item.offset + item.chunk)
      );
      const res = await request(
        item,
        {
          action: "mankai_gallery_upload_chunk",
          id: item.id,
          offset: item.offset
        },
        piece,
        "chunk",
        (sent) => {
          item.sent = item.offset + sent;
          paint(item);
        }
      );
      if (res.tooBig) {
        if (item.chunk <= MIN_CHUNK) {
          throw failure(T.hostTooSmall);
        }
        item.chunk = Math.max(
          MIN_CHUNK,
          Math.floor(item.chunk / 2)
        );
        continue;
      }
      if (!res.ok && 409 === res.status && "number" === typeof res.data.offset) {
        item.sent = item.offset = res.data.offset;
        continue;
      }
      if (!res.ok) {
        throw failure(res);
      }
      item.sent = item.offset = res.data.offset;
      paint(item);
    }
    item.state = "saving";
    paint(item);
    const finished = await request(item, {
      action: "mankai_gallery_upload_finish",
      id: item.id
    });
    if (!finished.ok && 409 === finished.status && "number" === typeof finished.data.offset) {
      item.state = "uploading";
      return uploadInPieces(item);
    }
    if (!finished.ok) {
      throw failure(finished);
    }
    return finished.data;
  }
  function add(list) {
    Array.prototype.slice.call(list || []).forEach((file) => {
      const key = [file.name, file.size, file.lastModified].join("|");
      if (items.some(
        (it) => it.key === key && ["waiting", "uploading", "saving", "paused"].includes(
          it.state
        )
      )) {
        return;
      }
      const item = {
        file,
        key,
        cfg,
        kind: kindOf(file),
        state: "waiting",
        sent: 0,
        offset: 0,
        id: "",
        chunk: Math.max(
          MIN_CHUNK,
          parseInt(cfg.chunk, 10) || 8388608
        ),
        note: "",
        warning: false,
        xhr: null,
        stopping: false
      };
      item.whole = file.size <= item.chunk;
      items.push(item);
      addRow(item);
      refuseEarly(item);
    });
    pump();
  }
  function refuseEarly(item) {
    const max = item.kind && cfg.max ? parseInt(cfg.max[item.kind], 10) || 0 : 0;
    if (!item.kind || max < 1) {
      item.note = fmt(T.badType, cfg.typesText || "");
    } else if (item.file.size > max) {
      item.note = fmt(T.tooBig, size(max));
    }
    if (item.note) {
      item.state = "failed";
      item.final = true;
    }
    paint(item);
  }
  function pump() {
    if (running) {
      return;
    }
    const next = items.find((it) => "waiting" === it.state);
    if (!next) {
      paintHeading();
      return;
    }
    const mine = generation;
    running = next;
    next.state = "uploading";
    next.stopping = false;
    next.note = "";
    paint(next);
    (next.whole && !next.id ? uploadWhole(next) : uploadInPieces(next)).then((data) => mine === generation && markDone(next, data)).catch((err) => {
      if (err === STOP || mine !== generation) {
        return;
      }
      next.state = "failed";
      next.note = err && err.message ? err.message : T.requestFailed;
      paint(next);
    }).then(() => {
      if (mine !== generation) {
        return;
      }
      running = null;
      pump();
    });
  }
  function markDone(item, data) {
    item.state = "done";
    item.sent = item.file.size;
    item.note = data && data.note || "";
    item.warning = !!(data && data.note);
    paint(item);
    tiles.addTile(data || {});
    document.dispatchEvent(
      new CustomEvent("cp-gallery-uploaded", {
        detail: { file: item.file, data: data || {} }
      })
    );
  }
  function togglePause(item) {
    if ("paused" === item.state || "failed" === item.state) {
      item.state = "waiting";
      item.note = "";
      paint(item);
      pump();
      return;
    }
    if ("uploading" !== item.state && "waiting" !== item.state) {
      return;
    }
    const wasRunning = running === item;
    item.state = "paused";
    item.stopping = true;
    item.sent = item.offset;
    if (wasRunning && item.xhr) {
      item.xhr.abort();
    }
    paint(item);
  }
  function cancel(item) {
    item.stopping = true;
    if (item.xhr) {
      item.xhr.abort();
    }
    if (item.id) {
      const body = new FormData();
      body.append("action", "mankai_gallery_upload_abort");
      body.append("nonce", item.cfg.nonce || "");
      body.append("gallery_id", String(item.cfg.galleryId || 0));
      body.append("id", item.id);
      fetch(item.cfg.ajaxUrl, {
        method: "POST",
        body,
        credentials: "same-origin"
      }).catch(() => {
      });
    }
    item.state = "cancelled";
    if (item.row) {
      item.row.remove();
      item.row = null;
    }
    const at = items.indexOf(item);
    if (at >= 0) {
      items.splice(at, 1);
    }
    paintHeading();
    if (!items.length && tray) {
      tray.remove();
      tray = null;
    }
  }
  function hasFiles(dt) {
    return !!dt && Array.prototype.indexOf.call(dt.types || [], "Files") >= 0;
  }
  function bind() {
    const listen = (target, type, handler) => {
      target.addEventListener(type, handler);
      offs.push(() => target.removeEventListener(type, handler));
    };
    const button = byId("cp-g-upload-btn");
    const input = byId("cp-g-ingest-input");
    if (button && input) {
      listen(button, "click", () => input.click());
      listen(input, "change", () => {
        add(input.files);
        input.value = "";
      });
    }
    const zone = byId("cp-g-panel-images");
    if (zone) {
      let depth = 0;
      listen(zone, "dragenter", (e) => {
        if (hasFiles(e.dataTransfer)) {
          e.preventDefault();
          depth++;
          zone.classList.add("is-dragover");
        }
      });
      listen(zone, "dragover", (e) => {
        if (hasFiles(e.dataTransfer)) {
          e.preventDefault();
        }
      });
      listen(zone, "dragleave", () => {
        depth = Math.max(0, depth - 1);
        zone.classList.toggle("is-dragover", depth > 0);
      });
      listen(zone, "drop", (e) => {
        if (!hasFiles(e.dataTransfer)) {
          return;
        }
        e.preventDefault();
        depth = 0;
        zone.classList.remove("is-dragover");
        add(e.dataTransfer.files);
      });
    }
    listen(window, "beforeunload", (e) => {
      if (busy()) {
        e.preventDefault();
        e.returnValue = T.leave || "";
      }
    });
  }
  function busy() {
    return items.some(
      (it) => ["waiting", "uploading", "saving"].includes(it.state)
    );
  }
  function start() {
    if (started) {
      return;
    }
    started = true;
    generation++;
    cfg = window.mankaiGalleryUpload || {};
    T = cfg.i18n || {};
    tiles = window.mankaiGalleryUploadTiles({ cfg, T, fmt, size, byId });
    window.mankaiGalleryUploadRecount = tiles.recount;
    window.mankaiGIngestFiles = add;
    if ("loading" === document.readyState) {
      const ready = () => bind();
      document.addEventListener("DOMContentLoaded", ready);
      offs.push(
        () => document.removeEventListener("DOMContentLoaded", ready)
      );
    } else {
      bind();
    }
  }
  function stop() {
    if (!started) {
      return;
    }
    started = false;
    generation++;
    offs.splice(0).forEach((off) => off());
    waits.forEach((one) => {
      window.clearTimeout(one.id);
      one.done();
    });
    waits.clear();
    items.forEach((it) => {
      it.stopping = true;
      if (it.xhr) {
        it.xhr.abort();
      }
    });
    items = [];
    running = null;
    if (tray) {
      tray.remove();
      tray = null;
    }
    if (window.mankaiGIngestFiles === add) {
      delete window.mankaiGIngestFiles;
    }
    if (window.mankaiGalleryUploadRecount === tiles.recount) {
      delete window.mankaiGalleryUploadRecount;
    }
    tiles = null;
  }
  parts[HANDLE] = { start, stop, running: () => started, busy };
  start();
})();
