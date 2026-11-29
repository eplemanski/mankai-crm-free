(function() {
  const shell = document.querySelector(".mk-session-editor-shell");
  const form = document.getElementById("cp-website-offering-form");
  if (!shell || !form) {
    return;
  }
  const page = document.querySelector(".mk-session-editor-page");
  const cfg = window.mankaiOfferingEditor.cfg;
  const editingTpl = window.mankaiOfferingEditor.editingTpl;
  const untitledLbl = window.mankaiOfferingEditor.untitledLbl;
  const savingLbl = window.mankaiOfferingEditor.savingLbl;
  const saveLbl = window.mankaiOfferingEditor.saveLbl;
  const savedTitle = window.mankaiOfferingEditor.savedTitle;
  const errTitle = window.mankaiOfferingEditor.errTitle;
  const genericErr = window.mankaiOfferingEditor.genericErr;
  let saving = false;
  const tabs = shell.querySelectorAll(".cp-doc-editor-rail__tab");
  const panels = shell.querySelectorAll(".cp-doc-editor-rail__panel");
  tabs.forEach(function(tab) {
    tab.addEventListener("click", function() {
      const id = tab.getAttribute("data-rail");
      tabs.forEach(function(t) {
        const on = t === tab;
        t.classList.toggle("is-active", on);
        t.setAttribute("aria-selected", on ? "true" : "false");
      });
      panels.forEach(function(p) {
        const on = p.getAttribute("data-panel") === id;
        p.classList.toggle("is-active", on);
        if (on) {
          p.removeAttribute("hidden");
        } else {
          p.setAttribute("hidden", "");
        }
      });
    });
  });
  function toast(opts) {
    if (window.mankaiPortalToast && typeof window.mankaiPortalToast.show === "function") {
      window.mankaiPortalToast.show(opts);
      return;
    }
    if (window.console) {
      console.log(
        opts && opts.title || "",
        opts && opts.message || ""
      );
    }
  }
  function shellHeadingEl() {
    return document.querySelector(
      '.cp-ap-context-command-bar[data-cp-shell-context="website-session-offerings-edit"] .cp-ap-context-command-bar__edit-heading-text'
    );
  }
  function setHeading(title) {
    const h = shellHeadingEl();
    if (h) {
      h.textContent = editingTpl.replace("%s", title || untitledLbl);
    }
  }
  function setSaveBusy(on) {
    const btns = document.querySelectorAll(
      'button[form="cp-website-offering-form"], #cp-website-offering-form button[type="submit"]'
    );
    btns.forEach(function(b) {
      b.disabled = !!on;
      const lab = b.querySelector(".cp-ap-context-command-bar__label");
      if (lab) {
        if (on) {
          if (!lab.getAttribute("data-mk-save-label")) {
            lab.setAttribute(
              "data-mk-save-label",
              lab.textContent || saveLbl
            );
          }
          lab.textContent = savingLbl;
        } else {
          lab.textContent = lab.getAttribute("data-mk-save-label") || saveLbl;
        }
      }
    });
  }
  function formatPriceFrom(v) {
    v = String(v || "").trim();
    if (!v) {
      return "";
    }
    const core = v.replace(/\$/g, "").replace(/\s/g, "").trim();
    if (!core) {
      return "";
    }
    if (/^[\d.,]+$/.test(core)) {
      return "$" + core;
    }
    return v;
  }
  const priceEl = document.getElementById("mk_price_from");
  if (priceEl) {
    priceEl.value = formatPriceFrom(priceEl.value);
    priceEl.addEventListener("blur", function() {
      const next = formatPriceFrom(priceEl.value);
      if (next !== priceEl.value) {
        priceEl.value = next;
      }
    });
  }
  form.addEventListener("submit", function(e) {
    e.preventDefault();
    if (saving) {
      return;
    }
    saving = true;
    setSaveBusy(true);
    const fd = new FormData(form);
    fd.set("action", cfg.saveAction);
    fetch(cfg.url, {
      method: "POST",
      body: fd,
      credentials: "same-origin"
    }).then(function(r) {
      return r.json().then(function(j) {
        return { ok: r.ok, json: j };
      });
    }).then(function(res) {
      const j = res.json || {};
      if (!res.ok || !j.success) {
        const msg = j.data && j.data.message || genericErr;
        toast({
          variant: "error",
          title: errTitle,
          message: msg,
          durationMs: 8e3
        });
        return;
      }
      const d = j.data || {};
      const titleInput = document.getElementById("mk_post_title");
      if (d.title && titleInput) {
        titleInput.value = d.title;
      }
      if (d.title) {
        setHeading(d.title);
      }
      if (d.previewUrl) {
        bpEnsureFrame(d.previewUrl);
      }
      window.mankaiPortalUnsavedGuard.saved(form);
      toast({
        variant: "success",
        title: savedTitle,
        message: d.message || ""
      });
    }).catch(function() {
      toast({
        variant: "error",
        title: errTitle,
        message: genericErr,
        durationMs: 8e3
      });
    }).finally(function() {
      saving = false;
      setSaveBusy(false);
    });
  });
  if (page) {
    page.setAttribute("data-mk-session-ajax", "1");
  }
  const BP_LIVE = { post_title: "title" };
  const BP_SKIP = [
    "cp_website_offering_nonce",
    "action",
    "post_id",
    "_wp_http_referer",
    "post_title"
  ];
  const bpLastLive = { post_title: "" };
  let bpLastStructural = "";
  let bpNeedsRefresh = false;
  let bpSaveTimer = null;
  let bpTicking = false;
  function bpFrameEl() {
    return document.querySelector(
      ".mk-session-editor-canvas-frame iframe"
    );
  }
  function bpEnsureFrame(url) {
    if (!url) {
      return null;
    }
    const wrap = document.querySelector("[data-mk-preview-frame]") || document.querySelector(".mk-session-editor-canvas-frame");
    if (!wrap) {
      return null;
    }
    let iframe = wrap.querySelector("iframe");
    if (!iframe) {
      wrap.innerHTML = "";
      iframe = document.createElement("iframe");
      iframe.setAttribute("title", "Preview");
      wrap.appendChild(iframe);
    }
    if ((iframe.getAttribute("src") || "") === url) {
      return iframe;
    }
    iframe.setAttribute("src", url);
    return iframe;
  }
  function bpPostMessage(field, value) {
    const f = bpFrameEl();
    if (!f || !f.contentWindow) {
      return;
    }
    try {
      f.contentWindow.postMessage(
        { type: "mk-live", field, value },
        window.location.origin
      );
    } catch {
    }
  }
  function bpStructuralSnapshot(fd) {
    const parts = [];
    fd.forEach(function(value, key) {
      if (BP_SKIP.indexOf(key) !== -1) {
        return;
      }
      parts.push(key + "=" + value);
    });
    return parts.join("&");
  }
  function bpRefreshFrame() {
    const f = bpFrameEl();
    if (!f) {
      return;
    }
    let src = f.getAttribute("src") || "";
    if (!src) {
      return;
    }
    src = src.replace(/([?&])mk_bp_ts=\d+&?/, function(m, p1) {
      return p1 === "?" ? "?" : "";
    }).replace(/[?&]$/, "");
    const sep = src.indexOf("?") === -1 ? "?" : "&";
    const next = src + sep + "mk_bp_ts=" + Date.now();
    f.classList.add("mk-bp-fading");
    const done = function() {
      f.classList.remove("mk-bp-fading");
      f.removeEventListener("load", done);
    };
    f.addEventListener("load", done);
    f.setAttribute("src", next);
  }
  function bpSaveState() {
    if (!bpFrameEl()) {
      return;
    }
    const refresh = bpNeedsRefresh;
    bpNeedsRefresh = false;
    const fd = new FormData(form);
    fd.set("action", cfg.bpStateAction);
    fetch(cfg.url, {
      method: "POST",
      body: fd,
      credentials: "same-origin"
    }).then(function() {
      if (refresh) {
        bpRefreshFrame();
      }
    }).catch(function() {
      bpNeedsRefresh = bpNeedsRefresh || refresh;
    });
  }
  function bpTick() {
    if (!bpFrameEl()) {
      return;
    }
    const fd = new FormData(form);
    let changed = false;
    Object.keys(BP_LIVE).forEach(function(k) {
      const v = fd.get(k) || "";
      if (v !== bpLastLive[k]) {
        bpPostMessage(BP_LIVE[k], v);
        changed = true;
      }
      bpLastLive[k] = v;
    });
    const structural = bpStructuralSnapshot(fd);
    if (structural !== bpLastStructural) {
      bpLastStructural = structural;
      bpNeedsRefresh = true;
      changed = true;
    }
    if (changed) {
      if (bpSaveTimer) {
        clearTimeout(bpSaveTimer);
      }
      bpSaveTimer = setTimeout(bpSaveState, 400);
    }
  }
  bpLastStructural = bpStructuralSnapshot(new FormData(form));
  if (!bpTicking) {
    bpTicking = true;
    setInterval(bpTick, 250);
  }
})();
