(function() {
  const shell = document.querySelector(".mk-portfolio-editor-shell");
  const form = document.getElementById("cp-website-portfolio-form");
  if (!shell || !form) {
    return;
  }
  const page = document.querySelector(".mk-portfolio-editor-page");
  const cfg = window.mankaiPortfolioEditor.cfg;
  const editingTpl = window.mankaiPortfolioEditor.editingTpl;
  const untitledLbl = window.mankaiPortfolioEditor.untitledLbl;
  const savingLbl = window.mankaiPortfolioEditor.savingLbl;
  const saveLbl = window.mankaiPortfolioEditor.saveLbl;
  const savedTitle = window.mankaiPortfolioEditor.savedTitle;
  const errTitle = window.mankaiPortfolioEditor.errTitle;
  const genericErr = window.mankaiPortfolioEditor.genericErr;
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
  const titleInput = document.getElementById("mk_pf_title");
  const shellHeading = document.querySelector(
    '.cp-ap-context-command-bar[data-cp-shell-context="website-public-galleries-edit"] .cp-ap-context-command-bar__edit-heading-text'
  );
  function syncTitle(forced) {
    let raw = "";
    if (forced !== null && forced !== void 0) {
      raw = String(forced);
    } else if (titleInput) {
      raw = (titleInput.value || "").trim();
    }
    const display = raw || untitledLbl;
    if (shellHeading) {
      shellHeading.textContent = editingTpl.replace("%s", display);
    }
  }
  if (titleInput) {
    titleInput.addEventListener("input", function() {
      syncTitle();
    });
    titleInput.addEventListener("change", function() {
      syncTitle();
    });
  }
  function syncLayout() {
    const on = document.querySelector(
      'input[name="_mankai_gallery_layout"]:checked'
    );
    const thumbs = document.getElementById("mk-gallery-thumbs");
    let v = on ? on.value || "masonry" : "masonry";
    if (v !== "grid") {
      v = "masonry";
    }
    if (thumbs) {
      thumbs.classList.toggle("mk-gallery-thumbs--grid", v === "grid");
      thumbs.classList.toggle(
        "mk-gallery-thumbs--masonry",
        v !== "grid"
      );
    }
  }
  document.querySelectorAll('input[name="_mankai_gallery_layout"]').forEach(function(el) {
    el.addEventListener("change", syncLayout);
  });
  syncLayout();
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
  function setSaveBusy(on) {
    const btns = document.querySelectorAll(
      'button[form="cp-website-portfolio-form"], #cp-website-portfolio-form button[type="submit"], .cp-doc-editor-sticky-save button[type="submit"]'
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
      } else {
        b.textContent = on ? savingLbl : b.getAttribute("data-mk-save-label") || saveLbl;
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
    fd.set("action", cfg.action);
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
      if (d.title) {
        if (titleInput) {
          titleInput.value = d.title;
        }
        syncTitle(d.title);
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
    page.setAttribute("data-mk-portfolio-ajax", "1");
  }
  const BP_LIVE = { post_title: "title" };
  const BP_SKIP = [
    "cp_website_portfolio_nonce",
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
      ".mk-portfolio-editor-canvas-frame iframe, .mk-portfolio-editor-preview iframe"
    );
  }
  function bpEnsureFrame(url) {
    if (!url) {
      return null;
    }
    const wrap = document.querySelector("[data-mk-preview-frame]") || document.querySelector(".mk-portfolio-editor-canvas-frame");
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
