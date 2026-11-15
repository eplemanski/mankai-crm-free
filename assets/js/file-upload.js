(function() {
  if (window.mankaiFileUpload) {
    return;
  }
  const T = window.mankaiFileUploadI18n || {};
  function el(tag, cls) {
    const n = document.createElement(tag);
    if (cls) {
      n.className = cls;
    }
    return n;
  }
  function fmtSize(b) {
    b = Number(b) || 0;
    if (b >= 1048576) {
      return String(Math.round(b / 104857.6) / 10) + " MB";
    }
    return String(Math.max(1, Math.round(b / 1024))) + " KB";
  }
  function kindOf(mime) {
    mime = String(mime || "").toLowerCase();
    if (mime === "application/pdf") {
      return "pdf";
    }
    if (mime.indexOf("image/") === 0) {
      if (mime.indexOf("hei") === -1) {
        return "image";
      }
    }
    return "file";
  }
  function extOf(name) {
    const parts = String(name || "").split(".");
    if (parts.length > 1) {
      return String(parts.pop()).slice(0, 4).toUpperCase();
    }
    return "FILE";
  }
  function parse(text) {
    const t = String(
      text === null || text === void 0 ? "" : text
    ).replace(/^\s+|\s+$/g, "");
    let j = null;
    try {
      j = JSON.parse(t);
    } catch {
      const p = t.indexOf('{"success":');
      if (p > 0) {
        try {
          j = JSON.parse(t.slice(p));
        } catch {
          j = null;
        }
      }
    }
    if (j) {
      if (typeof j === "object") {
        if (typeof j.data === "string") {
          j.data = { message: j.data };
        }
        if (!j.data) {
          j.data = {};
        }
        return j;
      }
    }
    return { success: false, data: { message: T.failed } };
  }
  function setError(s, msg) {
    if (!s.err) {
      return;
    }
    s.err.textContent = msg || "";
    s.err.hidden = !msg;
  }
  function sync(s) {
    if (!s.values) {
      return;
    }
    s.values.innerHTML = "";
    const name = s.root.getAttribute("data-name") || "";
    let refs = 0;
    for (let i = 0; s.items.length > i; i++) {
      const it = s.items[i];
      if (it.ref) {
        const h = el("input");
        h.type = "hidden";
        h.name = name;
        h.value = it.ref;
        s.values.appendChild(h);
        refs++;
      }
    }
    if (s.proxy) {
      s.proxy.value = refs > 0 ? "1" : "";
      try {
        s.proxy.setCustomValidity(s.busy > 0 ? T.wait : "");
      } catch {
      }
    }
  }
  function changed(s) {
    let ev;
    try {
      ev = new CustomEvent("mk-upload-change", { bubbles: true });
    } catch {
      ev = document.createEvent("Event");
      ev.initEvent("mk-upload-change", true, true);
    }
    s.root.dispatchEvent(ev);
    if (s.opts.onChange) {
      s.opts.onChange(s.root);
    }
  }
  function removeItem(s, it) {
    const next = [];
    for (let i = 0; s.items.length > i; i++) {
      if (s.items[i] !== it) {
        next.push(s.items[i]);
      }
    }
    s.items = next;
    if (it.xhr) {
      if (!it.done) {
        it.aborted = true;
        try {
          it.xhr.abort();
        } catch {
        }
      }
    }
    if (it.preview) {
      try {
        URL.revokeObjectURL(it.preview);
      } catch {
      }
    }
  }
  function tileFor(s, it) {
    const tile = el(
      "div",
      "mk-file mk-file--" + it.kind + (it.done ? "" : " is-uploading")
    );
    let open;
    if (it.preview) {
      open = el("a", "mk-file__open");
      open.href = it.preview;
      open.setAttribute("data-mk-file", "1");
      open.setAttribute("data-kind", it.kind);
      open.setAttribute("data-name", it.name);
      open.setAttribute("data-download", it.preview);
    } else {
      open = el("span", "mk-file__open");
    }
    const thumb = el("span", "mk-file__thumb");
    if (it.kind === "image") {
      if (it.preview) {
        const img = el("img");
        img.alt = "";
        img.src = it.preview;
        thumb.appendChild(img);
      } else {
        const e1 = el("span", "mk-file__ext");
        e1.textContent = extOf(it.name);
        thumb.appendChild(e1);
      }
    } else {
      const e2 = el("span", "mk-file__ext");
      e2.textContent = extOf(it.name);
      thumb.appendChild(e2);
    }
    open.appendChild(thumb);
    const nm = el("span", "mk-file__name");
    nm.textContent = it.name;
    nm.title = it.name;
    open.appendChild(nm);
    tile.appendChild(open);
    if (!it.done) {
      const bar = el("span", "mk-file__bar");
      const fill = el("span");
      fill.style.width = String(Math.max(5, it.progress || 0)) + "%";
      bar.appendChild(fill);
      tile.appendChild(bar);
      it.fill = fill;
    }
    const rm = el("button", "mk-file__remove");
    rm.type = "button";
    rm.textContent = "\xD7";
    rm.setAttribute(
      "aria-label",
      String(T.remove).replace("%s", it.name)
    );
    rm.addEventListener("click", function() {
      removeItem(s, it);
      render(s);
      changed(s);
    });
    tile.appendChild(rm);
    return tile;
  }
  function render(s) {
    if (s.list) {
      s.list.innerHTML = "";
      for (let i = 0; s.items.length > i; i++) {
        s.list.appendChild(tileFor(s, s.items[i]));
      }
    }
    sync(s);
  }
  function send(s, it, file, retried) {
    const o = s.opts;
    const fd = new FormData();
    fd.append("action", "mankai_form_upload");
    fd.append("nonce", o.getNonce ? String(o.getNonce() || "") : "");
    fd.append("field_id", s.root.getAttribute("data-field") || "");
    const ctx = o.context || {};
    for (const k in ctx) {
      if (Object.prototype.hasOwnProperty.call(ctx, k)) {
        fd.append(
          k,
          ctx[k] === null || ctx[k] === void 0 ? "" : String(ctx[k])
        );
      }
    }
    fd.append("file", file, file.name);
    const xhr = new XMLHttpRequest();
    it.xhr = xhr;
    xhr.open("POST", o.ajaxUrl, true);
    if (xhr.upload) {
      xhr.upload.onprogress = function(e) {
        if (e.lengthComputable) {
          if (e.total > 0) {
            it.progress = Math.round(
              e.loaded * 100 / e.total
            );
            if (it.fill) {
              it.fill.style.width = String(Math.max(5, it.progress)) + "%";
            }
          }
        }
      };
    }
    const finish = function() {
      s.busy = Math.max(0, s.busy - 1);
    };
    xhr.onload = function() {
      if (it.aborted) {
        return;
      }
      const resp = parse(xhr.responseText);
      const code = resp.data ? resp.data.code : "";
      if (code === "cp_fu_nonce") {
        if (!retried) {
          if (resp.data.nonce) {
            if (o.setNonce) {
              o.setNonce(resp.data.nonce);
            }
            send(s, it, file, true);
            return;
          }
        }
      }
      finish();
      if (resp.success) {
        it.ref = String(resp.data.ref || "");
        it.done = true;
        if (resp.data.name) {
          it.name = String(resp.data.name);
        }
      } else {
        setError(s, resp.data.message || T.failed);
        removeItem(s, it);
      }
      render(s);
      changed(s);
    };
    xhr.onerror = function() {
      if (it.aborted) {
        return;
      }
      finish();
      setError(s, T.network);
      removeItem(s, it);
      render(s);
      changed(s);
    };
    xhr.onabort = function() {
      finish();
      sync(s);
    };
    xhr.send(fd);
  }
  function addFiles(s, files) {
    setError(s, "");
    if (!files) {
      return;
    }
    const multiple = s.root.getAttribute("data-multiple") === "1";
    const maxFiles = parseInt(s.root.getAttribute("data-max-files"), 10) || 10;
    const maxBytes = parseInt(s.root.getAttribute("data-max-bytes"), 10) || 0;
    const count = multiple ? files.length : Math.min(1, files.length);
    if (!multiple) {
      if (count > 0) {
        const old = s.items.slice();
        for (let r = 0; old.length > r; r++) {
          removeItem(s, old[r]);
        }
      }
    }
    for (let i = 0; count > i; i++) {
      const file = files[i];
      if (s.items.length >= maxFiles) {
        setError(
          s,
          String(T.tooMany).replace("%d", String(maxFiles))
        );
        break;
      }
      if (maxBytes) {
        if (file.size > maxBytes) {
          setError(
            s,
            String(T.tooBig).replace("%s", fmtSize(maxBytes))
          );
          continue;
        }
      }
      const it = {
        ref: "",
        name: file.name,
        size: file.size,
        mime: file.type || "",
        kind: kindOf(file.type),
        preview: "",
        done: false,
        progress: 0
      };
      if (it.kind !== "file") {
        try {
          it.preview = URL.createObjectURL(file);
        } catch {
          it.preview = "";
        }
      }
      s.items.push(it);
      s.busy++;
      send(s, it, file, false);
    }
    render(s);
    changed(s);
  }
  function mount(root, opts) {
    if (!root) {
      return null;
    }
    if (root.mkUpload) {
      return root.mkUpload;
    }
    const s = { root, opts: opts || {}, items: [], busy: 0 };
    root.mkUpload = s;
    s.input = root.querySelector(".mk-upload__input");
    s.list = root.querySelector(".mk-upload__list");
    s.values = root.querySelector(".mk-upload__values");
    s.err = root.querySelector(".mk-upload__error");
    s.proxy = root.querySelector(".mk-upload__proxy");
    const drop = root.querySelector(".mk-upload__drop");
    if (drop) {
      drop.addEventListener("click", function() {
        if (s.input) {
          s.input.click();
        }
      });
      drop.addEventListener("keydown", function(e) {
        if (e.key === "Enter" || e.key === " ") {
          e.preventDefault();
          if (s.input) {
            s.input.click();
          }
        }
      });
      const on = function(e) {
        e.preventDefault();
        root.classList.add("is-dragover");
      };
      const off = function(e) {
        e.preventDefault();
        root.classList.remove("is-dragover");
      };
      drop.addEventListener("dragenter", on);
      drop.addEventListener("dragover", on);
      drop.addEventListener("dragleave", off);
      drop.addEventListener("drop", function(e) {
        off(e);
        addFiles(s, e.dataTransfer ? e.dataTransfer.files : null);
      });
    }
    if (s.input) {
      s.input.addEventListener("change", function() {
        addFiles(s, s.input.files);
        try {
          s.input.value = "";
        } catch {
        }
      });
    }
    if (s.proxy) {
      s.proxy.addEventListener("invalid", function() {
        setError(s, s.busy > 0 ? T.wait : T.required);
      });
    }
    render(s);
    return s;
  }
  function stateOf(root) {
    return root ? root.mkUpload : null;
  }
  window.mankaiFileUpload = {
    mount,
    refs(root) {
      const s = stateOf(root);
      const out = [];
      if (!s) {
        return out;
      }
      for (let i = 0; s.items.length > i; i++) {
        if (s.items[i].ref) {
          out.push(s.items[i].ref);
        }
      }
      return out;
    },
    items(root) {
      const s = stateOf(root);
      const out = [];
      if (!s) {
        return out;
      }
      for (let i = 0; s.items.length > i; i++) {
        const it = s.items[i];
        if (it.ref) {
          out.push({
            ref: it.ref,
            name: it.name,
            size: it.size,
            mime: it.mime,
            kind: it.kind
          });
        }
      }
      return out;
    },
    busy(root) {
      const s = stateOf(root);
      return s ? s.busy : 0;
    },
    restore(root, list) {
      const s = stateOf(root);
      if (!s) {
        return;
      }
      if (!list) {
        return;
      }
      for (let i = 0; list.length > i; i++) {
        const it = list[i];
        if (it) {
          if (/^\d+\.[a-f0-9]{32}$/.test(String(it.ref || ""))) {
            s.items.push({
              ref: String(it.ref),
              name: String(it.name || ""),
              size: Number(it.size) || 0,
              mime: String(it.mime || ""),
              kind: String(it.kind || "file"),
              preview: "",
              done: true
            });
          }
        }
      }
      render(s);
    },
    clear(root) {
      const s = stateOf(root);
      if (!s) {
        return;
      }
      const old = s.items.slice();
      for (let i = 0; old.length > i; i++) {
        removeItem(s, old[i]);
      }
      render(s);
    },
    showError(root, msg) {
      const s = stateOf(root);
      if (s) {
        setError(s, msg);
      }
    }
  };
})();
