(function() {
  const HANDLE = "mankai-gallery-editor";
  const parts = window.MankaiGalleryEditorParts = window.MankaiGalleryEditorParts || {};
  if (parts[HANDLE]) {
    return;
  }
  let running = false;
  const offs = [];
  const undo = [];
  const timers = /* @__PURE__ */ new Set();
  const listen = (target, type, handler, options) => {
    target.addEventListener(type, handler, options);
    offs.push(() => target.removeEventListener(type, handler, options));
  };
  const later = (run, ms) => {
    const id = window.setTimeout(() => {
      timers.delete(id);
      run();
    }, ms);
    timers.add(id);
  };
  function bindSession() {
    var btn = document.getElementById("cp-gs-change-session"), sel = document.getElementById("cp-gs-session"), row = document.getElementById("cp-gs-session-display");
    if (btn && sel) {
      listen(btn, "click", function() {
        sel.classList.remove("cp-g-field-select-hidden");
        if (row) row.classList.add("is-hidden");
      });
    }
  }
  function bindCopy() {
    function cpCopyText(text, btn) {
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(function() {
          btn.textContent = window.mankaiGalI18n.copied;
        }).catch(function() {
          cpCopyFallback(text, btn);
        });
      } else {
        cpCopyFallback(text, btn);
      }
      later(function() {
        btn.textContent = window.mankaiGalI18n.copyLink;
      }, 1500);
    }
    function cpCopyFallback(text, btn) {
      var ta = document.createElement("textarea");
      ta.value = text;
      ta.style.cssText = "position:fixed;left:-9999px;";
      document.body.appendChild(ta);
      ta.select();
      try {
        document.execCommand("copy");
        btn.textContent = window.mankaiGalI18n.copied;
      } catch (e) {
      }
      document.body.removeChild(ta);
    }
    var cb = document.getElementById("cp-gs-copy-btn"), ci = document.getElementById("cp-gs-public-url-input");
    if (cb && ci) {
      listen(cb, "click", function() {
        cpCopyText(ci.value, cb);
      });
    }
  }
  function bindTools(cfg) {
    listen(document, "click", function(event) {
      var target = event.target instanceof Element ? event.target : null, tool = target ? target.closest("[data-cp-g-tool]") : null, tile = tool ? tool.closest(".cp-g-thumb") : null;
      if (target && "cp-gs-public-url-input" === target.id) {
        target.select();
        return;
      }
      if (!tool || !tile) {
        return;
      }
      var act = "cover" === tool.getAttribute("data-cp-g-tool") ? window.mankaiGSetCover : window.mankaiGRemoveImage;
      if ("function" === typeof act) {
        act(
          cfg.galleryId,
          tile.getAttribute("data-att-id") || "0",
          tool,
          tile.getAttribute("data-blob-id") || "0"
        );
      }
    });
  }
  function bindModeHint(cfg) {
    var sel = document.getElementById("cp-gs-mode"), hint = document.getElementById("cp-gs-mode-hint"), info = document.getElementById("cp-gs-mode-info");
    var H = cfg.modeHints, P = cfg.modePopup, closeModes = null;
    undo.push(function() {
      if (closeModes) closeModes();
    });
    function upd() {
      if (hint && sel) {
        hint.textContent = H[sel.value] || "";
      }
    }
    if (sel) {
      listen(sel, "change", upd);
    }
    upd();
    function openModes() {
      var host = document.getElementById("cp-portal-dialog-host") || document.body;
      var ov = document.createElement("div");
      ov.className = "cp-portal-dialog-overlay";
      var zc = getComputedStyle(document.documentElement).getPropertyValue("--ds-popup-z-dialog").trim();
      ov.style.zIndex = String(parseInt(zc, 10) || 100200);
      var panel = document.createElement("div");
      panel.className = "cp-portal-dialog-panel cp-portal-dialog-panel--alert cp-portal-dialog-panel--info cp-g-mode-modal";
      panel.setAttribute("role", "alertdialog");
      panel.setAttribute("aria-modal", "true");
      var h = document.createElement("h2");
      h.className = "cp-portal-dialog__title";
      h.textContent = P.title;
      panel.appendChild(h);
      var dl = document.createElement("dl");
      dl.className = "cp-g-mode-defs";
      (P.defs || []).forEach(function(d) {
        var dt = document.createElement("dt");
        dt.textContent = d.term;
        var dd = document.createElement("dd");
        dd.textContent = d.desc;
        dl.appendChild(dt);
        dl.appendChild(dd);
      });
      panel.appendChild(dl);
      var act = document.createElement("div");
      act.className = "cp-portal-dialog__actions cp-portal-dialog__actions--single";
      var ok = document.createElement("button");
      ok.type = "button";
      ok.className = "crm-btn crm-btn--primary";
      ok.textContent = P.ok;
      act.appendChild(ok);
      panel.appendChild(act);
      ov.appendChild(panel);
      host.appendChild(ov);
      function close() {
        if (ov.parentNode) ov.parentNode.removeChild(ov);
        document.removeEventListener("keydown", onKey, true);
        closeModes = null;
        if (info && info.focus) info.focus();
      }
      function onKey(e) {
        if (e.key === "Escape") {
          e.preventDefault();
          close();
        }
      }
      document.addEventListener("keydown", onKey, true);
      closeModes = close;
      ov.addEventListener("click", function(e) {
        if (e.target === ov) close();
      });
      ok.addEventListener("click", close);
      ok.focus();
    }
    if (info) {
      listen(info, "click", openModes);
    }
  }
  function bindRail() {
    function cpGRailView(view) {
      var showSelections = view === "selections";
      document.querySelectorAll(".cp-g-rail-item[data-view]").forEach(function(item) {
        var on = item.getAttribute("data-view") === (showSelections ? "selections" : "images");
        item.classList.toggle("is-active", on);
        item.setAttribute("aria-pressed", on ? "true" : "false");
      });
      var imagesPanel = document.getElementById("cp-g-panel-images");
      var selsPanel = document.getElementById("cp-g-panel-selections");
      if (imagesPanel)
        imagesPanel.classList.toggle("is-active", !showSelections);
      if (selsPanel)
        selsPanel.classList.toggle("is-active", showSelections);
    }
    document.querySelectorAll(".cp-g-rail-item[data-view]").forEach(function(btn) {
      listen(btn, "click", function() {
        cpGRailView(btn.getAttribute("data-view"));
      });
    });
    cpGRailView("images");
  }
  function cpGVisToast(message) {
    if (window.mankaiPortalToast && mankaiPortalToast.show) {
      mankaiPortalToast.show({
        variant: "error",
        title: mankaiGalI18n && mankaiGalI18n.error || "Error",
        message
      });
    } else if (window.mankaiPortalToast) {
      window.mankaiPortalToast(message, "error");
    }
  }
  function cpGSyncPubPill(on) {
    var pill = document.getElementById("cp-g-pub-pill");
    if (!pill) return;
    pill.classList.toggle("is-on", !!on);
    pill.textContent = on ? window.mankaiGalI18n && mankaiGalI18n.publishedLabel || "Published" : window.mankaiGalI18n && mankaiGalI18n.unpublishedLabel || "Unpublished";
  }
  function cpGApplyVisibility(data) {
    if (!data) return;
    var pub = document.getElementById("cp-gs-published-toggle");
    var link = document.getElementById("cp-gs-public-toggle");
    if (pub) pub.checked = !!data.published;
    if (link) link.checked = !!data.public_link;
    cpGSyncPubPill(!!data.published);
    var url = data.public_url || "";
    var wrap = document.getElementById("cp-gs-public-url-wrap");
    var input = document.getElementById("cp-gs-public-url-input");
    if (input) input.value = url;
    if (wrap) wrap.classList.toggle("is-hidden", !url);
    var deliverBtn = document.getElementById("cp-gs-deliver-btn");
    if (deliverBtn) deliverBtn.hidden = !data.can_deliver;
  }
  function bindVisibility(cfg) {
    var NONCE = cfg.nonce;
    var AJAX_URL = cfg.ajaxUrl;
    var GALLERY_ID = cfg.galleryId;
    function cpGSaveVisibility(field, value, toggle) {
      var card = document.getElementById("cp-g-vis-card");
      if (card) {
        card.classList.add("is-saving");
        card.setAttribute("aria-busy", "true");
      }
      if (toggle) toggle.disabled = true;
      var fd = new FormData();
      fd.append("action", "mankai_portal_gallery_set_visibility");
      fd.append("nonce", NONCE);
      fd.append("gallery_id", GALLERY_ID);
      fd.append("field", field);
      fd.append("value", value ? "1" : "0");
      fetch(AJAX_URL, { method: "POST", body: fd }).then(function(r) {
        return r.json();
      }).then(function(resp) {
        if (resp && resp.success && resp.data) {
          cpGApplyVisibility(resp.data);
        } else {
          if (toggle) toggle.checked = !value;
          if (toggle && toggle.getAttribute("data-cp-g-vis") === "published") {
            cpGSyncPubPill(toggle.checked);
          }
          var err = resp && resp.data && resp.data.message ? resp.data.message : window.mankaiGalI18n && mankaiGalI18n.saveFailed || "Could not save.";
          cpGVisToast(err);
        }
      }).catch(function() {
        if (toggle) toggle.checked = !value;
        if (toggle && toggle.getAttribute("data-cp-g-vis") === "published") {
          cpGSyncPubPill(toggle.checked);
        }
        cpGVisToast(
          window.mankaiGalI18n && mankaiGalI18n.requestFailed || "Request failed."
        );
      }).then(function() {
        if (toggle) toggle.disabled = false;
        if (card) {
          card.classList.remove("is-saving");
          card.removeAttribute("aria-busy");
        }
      });
    }
    document.querySelectorAll("[data-cp-g-vis]").forEach(function(toggle) {
      listen(toggle, "change", function() {
        if (toggle.getAttribute("data-cp-g-vis") === "published") {
          cpGSyncPubPill(toggle.checked);
        }
        cpGSaveVisibility(
          toggle.getAttribute("data-cp-g-vis"),
          toggle.checked,
          toggle
        );
      });
    });
    var pubToggle = document.getElementById("cp-gs-published-toggle");
    if (pubToggle) cpGSyncPubPill(pubToggle.checked);
  }
  function bindSave() {
    var SAVE_SECTIONS = { access: 1, settings: 1 };
    function cpGSaveSection(section) {
      var inp = document.getElementById("cp-gs-save-section");
      var form = document.getElementById(
        "cp-g-portal-gallery-edit-form"
      );
      if (!inp || !form || !section || !SAVE_SECTIONS[section])
        return;
      inp.value = section;
      form.submit();
    }
    listen(document, "click", function(e) {
      var saveBtn = e.target.closest("[data-cp-g-save]");
      if (!saveBtn) return;
      e.preventDefault();
      cpGSaveSection(saveBtn.getAttribute("data-cp-g-save"));
    });
    var editForm = document.getElementById(
      "cp-g-portal-gallery-edit-form"
    );
    if (editForm) {
      listen(editForm, "submit", function(e) {
        var inp = document.getElementById("cp-gs-save-section");
        if (inp && !inp.value) {
          var open = document.querySelector(
            "#cp-g-module-panel-body .cp-g-insp-pane.is-active"
          );
          var pane = open ? open.getAttribute("data-pane") || "" : "";
          inp.value = SAVE_SECTIONS[pane] ? pane : "";
        }
        if (inp && !SAVE_SECTIONS[inp.value]) {
          e.preventDefault();
        }
      });
    }
  }
  function paneElements() {
    return {
      moduleHost: document.getElementById("cp-g-module-editors"),
      modulePanel: document.getElementById("cp-g-module-panel"),
      moduleBody: document.getElementById("cp-g-module-panel-body"),
      moduleTitle: document.getElementById("cp-g-module-panel-title"),
      moduleBackdrop: document.getElementById("cp-g-module-backdrop"),
      moduleClose: document.getElementById("cp-g-module-panel-close"),
      nestedPanel: document.getElementById("cp-g-nested-panel"),
      nestedBody: document.getElementById("cp-g-nested-panel-body"),
      nestedTitle: document.getElementById("cp-g-nested-panel-title"),
      nestedBack: document.getElementById("cp-g-nested-panel-back"),
      nestedClose: document.getElementById("cp-g-nested-panel-close"),
      moduleTitles: {
        access: window.mankaiGalI18n && mankaiGalI18n.moduleAccess || "Access",
        settings: window.mankaiGalI18n && mankaiGalI18n.moduleSettings || "Gallery",
        booking: window.mankaiGalI18n && mankaiGalI18n.moduleBooking || "Booking details",
        questionnaire: window.mankaiGalI18n && mankaiGalI18n.moduleQuestionnaire || "Questionnaire"
      }
    };
  }
  function makeNested(els, state) {
    function cpGLockScroll(on) {
      document.documentElement.classList.toggle(
        "cp-sv-panel-open",
        !!on
      );
      document.body.classList.toggle("cp-sv-panel-open", !!on);
    }
    function cpGParkPane(key) {
      if (!key || !els.moduleHost) return;
      var pane = document.getElementById("cp-g-insp-" + key);
      if (pane) {
        pane.classList.remove("is-active");
        els.moduleHost.appendChild(pane);
      }
    }
    function cpGCloseNested() {
      if (!state.openNested) return;
      cpGParkPane(state.openNested);
      state.openNested = "";
      if (els.nestedPanel) {
        els.nestedPanel.classList.remove("is-open");
        els.nestedPanel.setAttribute("aria-hidden", "true");
      }
    }
    function cpGOpenNested(key) {
      if (!key || !els.nestedPanel || !els.nestedBody || !els.moduleHost)
        return;
      if (state.openNested && state.openNested !== key)
        cpGParkPane(state.openNested);
      var next = document.getElementById("cp-g-insp-" + key);
      if (!next) return;
      state.openNested = key;
      next.classList.add("is-active");
      els.nestedBody.appendChild(next);
      if (els.nestedTitle)
        els.nestedTitle.textContent = els.moduleTitles[key] || next.getAttribute("data-title") || key;
      els.nestedPanel.classList.add("is-open");
      els.nestedPanel.setAttribute("aria-hidden", "false");
    }
    return { cpGLockScroll, cpGParkPane, cpGCloseNested, cpGOpenNested };
  }
  function makePanes(els, state) {
    const { cpGLockScroll, cpGParkPane, cpGCloseNested, cpGOpenNested } = makeNested(els, state);
    function cpGCloseModule() {
      cpGCloseNested();
      if (state.openModule) cpGParkPane(state.openModule);
      state.openModule = "";
      if (els.modulePanel) {
        els.modulePanel.classList.remove("is-open");
        els.modulePanel.setAttribute("aria-hidden", "true");
      }
      if (els.moduleBackdrop) {
        els.moduleBackdrop.classList.remove("is-visible");
        els.moduleBackdrop.setAttribute("aria-hidden", "true");
      }
      document.querySelectorAll(".cp-g-mod-card").forEach(function(card) {
        card.classList.remove("is-active");
      });
      cpGLockScroll(false);
    }
    function cpGOpenModule(key) {
      if (!key || !els.modulePanel || !els.moduleBody || !els.moduleHost)
        return;
      if (state.openModule === key) {
        cpGCloseModule();
        return;
      }
      cpGCloseNested();
      if (state.openModule) cpGParkPane(state.openModule);
      var next = document.getElementById("cp-g-insp-" + key);
      if (!next) return;
      state.openModule = key;
      next.classList.add("is-active");
      els.moduleBody.appendChild(next);
      if (els.moduleTitle)
        els.moduleTitle.textContent = els.moduleTitles[key] || next.getAttribute("data-title") || key;
      els.modulePanel.classList.add("is-open");
      els.modulePanel.setAttribute("aria-hidden", "false");
      if (els.moduleBackdrop) {
        els.moduleBackdrop.classList.add("is-visible");
        els.moduleBackdrop.setAttribute("aria-hidden", "false");
      }
      document.querySelectorAll(".cp-g-mod-card").forEach(function(card) {
        card.classList.toggle(
          "is-active",
          card.getAttribute("data-module") === key
        );
      });
      cpGLockScroll(true);
    }
    return {
      openModule: cpGOpenModule,
      closeModule: cpGCloseModule,
      closeNested: cpGCloseNested,
      openNested: cpGOpenNested
    };
  }
  function bindPanes(els, state, panes) {
    const {
      openModule: cpGOpenModule,
      closeModule: cpGCloseModule,
      closeNested: cpGCloseNested,
      openNested: cpGOpenNested
    } = panes;
    document.querySelectorAll(".cp-g-mod-card").forEach(function(card) {
      listen(card, "click", function() {
        cpGOpenModule(card.getAttribute("data-module"));
      });
    });
    listen(document, "click", function(e) {
      var nestedBtn = e.target.closest("[data-cp-g-nested]");
      if (nestedBtn) {
        e.preventDefault();
        cpGOpenNested(nestedBtn.getAttribute("data-cp-g-nested"));
        return;
      }
      var switchBtn = e.target.closest("[data-cp-g-open]");
      if (switchBtn) {
        e.preventDefault();
        cpGOpenModule(switchBtn.getAttribute("data-cp-g-open"));
        return;
      }
      var goBtn = e.target.closest("[data-cp-g-href]");
      if (goBtn) {
        e.preventDefault();
        var href = goBtn.getAttribute("data-cp-g-href");
        if (href) window.location.href = href;
      }
    });
    if (els.moduleClose)
      listen(els.moduleClose, "click", cpGCloseModule);
    if (els.nestedBack) listen(els.nestedBack, "click", cpGCloseNested);
    if (els.nestedClose)
      listen(els.nestedClose, "click", cpGCloseNested);
    if (els.moduleBackdrop)
      listen(els.moduleBackdrop, "click", function() {
        if (state.openNested) {
          cpGCloseNested();
          return;
        }
        cpGCloseModule();
      });
    listen(document, "keydown", function(e) {
      if (e.key !== "Escape") return;
      if (state.openNested) {
        e.preventDefault();
        cpGCloseNested();
        return;
      }
      if (state.openModule) {
        e.preventDefault();
        cpGCloseModule();
      }
    });
    undo.push(cpGCloseModule);
  }
  function cpGPaintFeatured(src) {
    var preview = document.getElementById("cp-gs-cover-preview");
    if (!preview) return;
    if (src) {
      preview.classList.add("has-image");
      preview.innerHTML = '<img src="' + src + '" class="cp-g-cover-preview__img" alt="" />';
    } else {
      preview.classList.remove("has-image");
      preview.innerHTML = '<p class="cp-g-featured__empty">' + (mankaiGalI18n && mankaiGalI18n.featuredHint || "") + "</p>";
    }
  }
  function cpGMarkCoverThumb(attId, blobId) {
    document.querySelectorAll(".cp-g-thumb").forEach(function(li) {
      li.classList.remove("is-cover");
    });
    var match = null;
    document.querySelectorAll("#cp-g-image-grid .cp-g-thumb").forEach(function(li) {
      var a = parseInt(li.getAttribute("data-att-id") || "0", 10) || 0;
      var b = parseInt(li.getAttribute("data-blob-id") || "0", 10) || 0;
      if (blobId && b === blobId || !blobId && attId && a === attId) {
        match = li;
      }
    });
    if (match) match.classList.add("is-cover");
    return match;
  }
  function bindCover(cfg) {
    var NONCE = cfg.nonce;
    var AJAX_URL = cfg.ajaxUrl;
    function mankaiGSetCover(galleryId, attId, btn, blobId) {
      attId = parseInt(attId, 10) || 0;
      blobId = parseInt(blobId, 10) || 0;
      var thumb = btn && btn.closest ? btn.closest(".cp-g-thumb") : null;
      if (thumb) {
        attId = parseInt(
          thumb.getAttribute("data-att-id") || String(attId),
          10
        ) || attId;
        blobId = parseInt(
          thumb.getAttribute("data-blob-id") || String(blobId),
          10
        ) || blobId;
      }
      var coverId = document.getElementById("cp-gs-cover-id");
      var coverBlob = document.getElementById("cp-gs-cover-blob-id");
      if (coverId) coverId.value = String(attId);
      if (coverBlob) coverBlob.value = String(blobId);
      var marked = cpGMarkCoverThumb(attId, blobId);
      var img = marked ? marked.querySelector("img") : thumb ? thumb.querySelector("img") : null;
      if (img) cpGPaintFeatured(img.src);
      var fd = new FormData();
      fd.append("action", "mankai_portal_gallery_set_cover");
      fd.append("nonce", NONCE);
      fd.append("gallery_id", galleryId);
      fd.append("attachment_id", String(attId));
      fd.append("blob_id", String(blobId));
      fetch(AJAX_URL, { method: "POST", body: fd }).then(function(r) {
        return r.json();
      }).then(function(resp) {
        if (resp && resp.success && resp.data) {
          if (coverId && resp.data.attachment_id != null)
            coverId.value = String(resp.data.attachment_id);
          if (coverBlob && resp.data.blob_id != null)
            coverBlob.value = String(resp.data.blob_id);
          if (resp.data.url) cpGPaintFeatured(resp.data.url);
        }
      });
    }
    window.mankaiGSetCover = mankaiGSetCover;
    undo.push(function() {
      if (window.mankaiGSetCover === mankaiGSetCover) {
        delete window.mankaiGSetCover;
      }
    });
  }
  function bindDrag(cfg) {
    var NONCE = cfg.nonce;
    var AJAX_URL = cfg.ajaxUrl;
    var GALLERY_ID = cfg.galleryId;
    (function initDrag() {
      var grid = document.getElementById("cp-g-image-grid");
      if (!grid) return;
      var dragging = null;
      listen(grid, "dragstart", function(e) {
        dragging = e.target.closest(".cp-g-thumb");
        if (!dragging) return;
        dragging.classList.add("is-dragging");
        e.dataTransfer.effectAllowed = "move";
      });
      listen(grid, "dragover", function(e) {
        e.preventDefault();
        e.dataTransfer.dropEffect = "move";
        var target = e.target.closest(".cp-g-thumb");
        if (!target || target === dragging) return;
        var rect = target.getBoundingClientRect();
        var midY = rect.top + rect.height / 2;
        if (e.clientY < midY) {
          grid.insertBefore(dragging, target);
        } else {
          grid.insertBefore(dragging, target.nextSibling);
        }
      });
      listen(grid, "dragend", function() {
        if (!dragging) return;
        dragging.classList.remove("is-dragging");
        dragging = null;
        var order = [];
        grid.querySelectorAll(".cp-g-thumb").forEach(
          function(li) {
            var att = li.getAttribute("data-att-id") || "0";
            var blob = li.getAttribute("data-blob-id") || "0";
            order.push(att + ":" + blob);
          }
        );
        var fd = new FormData();
        fd.append("action", "mankai_portal_gallery_reorder");
        fd.append("nonce", NONCE);
        fd.append("gallery_id", GALLERY_ID);
        order.forEach(function(id) {
          fd.append("order[]", id);
        });
        fetch(AJAX_URL, { method: "POST", body: fd });
      });
      grid.querySelectorAll(".cp-g-thumb").forEach(function(li) {
        li.draggable = true;
      });
    })();
  }
  function start() {
    if (running) {
      return;
    }
    running = true;
    const cfg = window.mankaiGalleryEditor || {};
    if (!NodeList.prototype.forEach) {
      NodeList.prototype.forEach = Array.prototype.forEach;
    }
    const state = { openModule: "", openNested: "" };
    const els = paneElements();
    const panes = makePanes(els, state);
    bindSession();
    bindCopy();
    bindTools(cfg);
    bindModeHint(cfg);
    bindRail();
    bindVisibility(cfg);
    bindSave();
    bindPanes(els, state, panes);
    bindCover(cfg);
    bindDrag(cfg);
  }
  function stop() {
    running = false;
    undo.splice(0).forEach((run) => run());
    offs.splice(0).forEach((off) => off());
    timers.forEach((id) => window.clearTimeout(id));
    timers.clear();
  }
  parts[HANDLE] = { start, stop, running: () => running };
  start();
})();
