(function() {
  const shell = document.querySelector(".mk-blog-editor-shell");
  const form = document.getElementById("cp-website-blog-form");
  if (!shell || !form) {
    return;
  }
  const page = document.querySelector(".mk-blog-editor-page");
  const cfg = window.mankaiBlogPostEditor.cfg;
  const editingTpl = window.mankaiBlogPostEditor.editingTpl;
  const untitledLbl = window.mankaiBlogPostEditor.untitledLbl;
  const savingLbl = window.mankaiBlogPostEditor.savingLbl;
  const saveLbl = window.mankaiBlogPostEditor.saveLbl;
  const savedTitle = window.mankaiBlogPostEditor.savedTitle;
  const errTitle = window.mankaiBlogPostEditor.errTitle;
  const genericErr = window.mankaiBlogPostEditor.genericErr;
  const statusI18n = window.mankaiBlogPostEditor.statusI18n;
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
  const titleInput = document.getElementById("mk_blog_title");
  const statusSel = document.getElementById("mk_blog_status");
  const slugInput = document.getElementById("mk_blog_name");
  const scheduleField = document.getElementById("mk-blog-schedule-field");
  const scheduleInput = document.getElementById("mk_blog_schedule");
  const shellHeading = document.querySelector(
    '.cp-ap-context-command-bar[data-cp-shell-context="website-blog-edit"] .cp-ap-context-command-bar__edit-heading-text'
  );
  const paperTitle = document.getElementById("mk-blog-paper-title");
  const paperStatus = document.getElementById("mk-blog-paper-status");
  const paperSlug = document.getElementById("mk-blog-paper-slug");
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
    if (paperTitle) {
      paperTitle.textContent = display;
      paperTitle.classList.toggle("is-placeholder", !raw);
    }
  }
  function syncScheduleVisibility() {
    if (!scheduleField || !statusSel) {
      return;
    }
    const on = (statusSel.value || "") === "future";
    if (on) {
      scheduleField.removeAttribute("hidden");
      if (scheduleInput) {
        scheduleInput.setAttribute("required", "required");
      }
    } else {
      scheduleField.setAttribute("hidden", "");
      if (scheduleInput) {
        scheduleInput.removeAttribute("required");
      }
    }
  }
  function syncStatus() {
    if (!statusSel || !paperStatus) {
      return;
    }
    const v = statusSel.value || "draft";
    paperStatus.textContent = statusI18n[v] || v;
    paperStatus.setAttribute("data-mk-status", v);
    syncScheduleVisibility();
  }
  function syncSlug() {
    if (!slugInput || !paperSlug) {
      return;
    }
    const v = (slugInput.value || "").trim();
    paperSlug.textContent = v || "untitled";
  }
  if (titleInput) {
    titleInput.addEventListener("input", function() {
      syncTitle();
    });
    titleInput.addEventListener("change", function() {
      syncTitle();
    });
  }
  if (statusSel) {
    statusSel.addEventListener("change", syncStatus);
    syncStatus();
  }
  if (slugInput) {
    slugInput.addEventListener("input", syncSlug);
    slugInput.addEventListener("change", syncSlug);
    syncSlug();
  }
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
  function syncTiptap() {
    const root = form.querySelector("[data-cp-tiptap-root]");
    if (!root || !root._cpDocTiptap) {
      return;
    }
    const ed = root._cpDocTiptap;
    const ta = root.querySelector("textarea.cp-doc-tiptap-input") || root.querySelector('textarea[name="post_content"]');
    if (!ta || ed.isDestroyed) {
      return;
    }
    const html = ed.getHTML();
    ta.value = html === "<p></p>" ? "" : html;
  }
  function setSaveBusy(on) {
    const btns = document.querySelectorAll(
      'button[form="cp-website-blog-form"], #cp-website-blog-form button[type="submit"]'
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
        if (!b.getAttribute("data-mk-save-label")) {
          b.setAttribute(
            "data-mk-save-label",
            b.textContent || saveLbl
          );
        }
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
    syncTiptap();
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
      if (d.slug !== null && d.slug !== void 0 && slugInput) {
        slugInput.value = d.slug;
        syncSlug();
      }
      if (d.status && statusSel) {
        statusSel.value = d.status;
        syncStatus();
      }
      if (d.schedule !== null && d.schedule !== void 0 && scheduleInput && d.schedule !== "") {
        scheduleInput.value = d.schedule;
      }
      window.mankaiPortalUnsavedGuard.saved(form);
      let okMsg = d.message || "";
      if (d.scheduled_at) {
        okMsg = okMsg ? okMsg + " \xB7 " + d.scheduled_at : d.scheduled_at;
      }
      toast({
        variant: "success",
        title: savedTitle,
        message: okMsg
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
    page.setAttribute("data-mk-blog-ajax", "1");
  }
})();
