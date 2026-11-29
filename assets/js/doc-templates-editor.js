if (!window.mankaiDocTemplateEditorBooted && window.mankaiDocTemplateEditor) {
  window.mankaiDocTemplateEditorBooted = true;
  (function() {
    const shell = document.querySelector(".cp-doc-editor-shell");
    if (!shell) {
      return;
    }
    const i18n = window.mankaiDocTemplateEditor.i18n;
    const eyebrowTpl = window.mankaiDocTemplateEditor.eyebrowTpl;
    const editingTpl = window.mankaiDocTemplateEditor.editingTpl;
    const untitledLbl = window.mankaiDocTemplateEditor.untitledLbl;
    const isNew = window.mankaiDocTemplateEditor.isNew;
    window.__mankaiDocInsertTarget = window.__mankaiDocInsertTarget || "body";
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
    const titleInput = document.getElementById("cp-doc-title");
    const shellHeading = document.querySelector(
      '.cp-ap-context-command-bar[data-cp-shell-context="doc-template-editor"] .cp-ap-context-command-bar__edit-heading-text'
    );
    function syncTitle() {
      if (!titleInput) {
        return;
      }
      const raw = (titleInput.value || "").trim();
      const display = raw || untitledLbl;
      const paperTitle = document.getElementById("cp-doc-paper-title");
      if (paperTitle) {
        paperTitle.textContent = display;
        paperTitle.classList.toggle("is-placeholder", !raw);
      }
      if (shellHeading && !isNew) {
        shellHeading.textContent = editingTpl.replace("%s", display);
      }
    }
    if (titleInput) {
      titleInput.addEventListener("focus", function() {
        window.__mankaiDocInsertTarget = "title";
      });
      titleInput.addEventListener("input", syncTitle);
      titleInput.addEventListener("change", syncTitle);
      syncTitle();
    }
    const chips = shell.querySelectorAll(".cp-doc-macro-chip");
    function insertIntoTitle(m) {
      if (!titleInput) {
        return false;
      }
      const start = typeof titleInput.selectionStart === "number" ? titleInput.selectionStart : (titleInput.value || "").length;
      const end = typeof titleInput.selectionEnd === "number" ? titleInput.selectionEnd : start;
      const v = titleInput.value || "";
      titleInput.value = v.slice(0, start) + m + v.slice(end);
      const caret = start + m.length;
      titleInput.focus();
      try {
        titleInput.setSelectionRange(caret, caret);
      } catch {
      }
      titleInput.dispatchEvent(new Event("input", { bubbles: true }));
      window.__mankaiDocInsertTarget = "title";
      return true;
    }
    chips.forEach(function(btn) {
      btn.addEventListener("mousedown", function(e) {
        e.preventDefault();
      });
      btn.addEventListener("click", function(e) {
        e.preventDefault();
        const m = btn.getAttribute("data-macro") || "";
        if (!m) {
          return;
        }
        let ok = false;
        if (window.__mankaiDocInsertTarget === "title") {
          ok = insertIntoTitle(m);
        }
        if (!ok && window.MankaiDocTiptap && typeof window.MankaiDocTiptap.insertMacro === "function") {
          ok = !!window.MankaiDocTiptap.insertMacro(m);
        }
        if (!ok) {
          ok = insertIntoTitle(m);
        }
        const meta = btn.querySelector("small");
        const prevMeta = meta ? meta.textContent : "";
        if (btn._cpCopiedTimer) {
          clearTimeout(btn._cpCopiedTimer);
          btn._cpCopiedTimer = null;
        }
        btn.classList.add("cp-doc-macro-chip--copied");
        if (meta) {
          meta.textContent = i18n.copiedChip || "Copied!";
        }
        btn.setAttribute("aria-live", "polite");
        btn._cpCopiedTimer = setTimeout(function() {
          btn.classList.remove("cp-doc-macro-chip--copied");
          if (meta) {
            meta.textContent = prevMeta;
          }
          btn._cpCopiedTimer = null;
        }, 900);
      });
    });
    const cat = document.getElementById("cp-doc-category");
    function syncEyebrow() {
      const eyebrow = document.getElementById("cp-doc-paper-eyebrow");
      if (!cat || !eyebrow) {
        return;
      }
      const opt = cat.options[cat.selectedIndex];
      const label = opt ? opt.text : "";
      eyebrow.textContent = eyebrowTpl.replace("%s", label);
    }
    if (cat) {
      cat.addEventListener("change", syncEyebrow);
    }
    const copyId = document.getElementById("cp-doc-copy-id");
    if (copyId) {
      copyId.addEventListener("click", function() {
        const id = copyId.getAttribute("data-template-id") || "";
        function done() {
          if (copyId._cpCopiedTimer) {
            clearTimeout(copyId._cpCopiedTimer);
            copyId._cpCopiedTimer = null;
          }
          const prev = copyId.getAttribute("data-cp-label") || copyId.textContent;
          if (!copyId.getAttribute("data-cp-label")) {
            copyId.setAttribute("data-cp-label", prev);
          }
          copyId.textContent = i18n.copiedChip || "Copied!";
          copyId.classList.add("is-copied");
          copyId._cpCopiedTimer = setTimeout(function() {
            copyId.textContent = copyId.getAttribute("data-cp-label") || prev;
            copyId.classList.remove("is-copied");
            copyId._cpCopiedTimer = null;
          }, 900);
        }
        if (navigator.clipboard) {
          navigator.clipboard.writeText(id).then(done).catch(done);
        } else {
          const t = document.createElement("textarea");
          t.value = id;
          document.body.appendChild(t);
          t.select();
          document.execCommand("copy");
          document.body.removeChild(t);
          done();
        }
      });
    }
    syncTitle();
    syncEyebrow();
  })();
}
