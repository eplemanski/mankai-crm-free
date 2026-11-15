(function() {
  if (window.mankaiFileViewer) {
    return;
  }
  window.mankaiFileViewer = true;
  const T = window.mankaiFileViewerI18n || {};
  let overlay = null, body = null, title = null, dl = null, closeBtn = null, lastFocus = null;
  function el(tag, cls) {
    const n = document.createElement(tag);
    if (cls) {
      n.className = cls;
    }
    return n;
  }
  function build() {
    if (overlay) {
      return;
    }
    overlay = el("div", "mk-fv");
    overlay.hidden = true;
    overlay.setAttribute("role", "dialog");
    overlay.setAttribute("aria-modal", "true");
    overlay.setAttribute("aria-labelledby", "mk-fv-title");
    const backdrop = el("div", "mk-fv__backdrop");
    backdrop.setAttribute("data-mk-fv-close", "1");
    const panel = el("div", "mk-fv__panel");
    const head = el("div", "mk-fv__head");
    title = el("div", "mk-fv__title");
    title.id = "mk-fv-title";
    const actions = el("div", "mk-fv__actions");
    dl = el("a", "mk-fv__btn mk-fv__btn--primary");
    dl.textContent = T.download;
    closeBtn = el("button", "mk-fv__btn");
    closeBtn.type = "button";
    closeBtn.textContent = T.close;
    closeBtn.setAttribute("data-mk-fv-close", "1");
    actions.appendChild(dl);
    actions.appendChild(closeBtn);
    head.appendChild(title);
    head.appendChild(actions);
    body = el("div", "mk-fv__body");
    panel.appendChild(head);
    panel.appendChild(body);
    overlay.appendChild(backdrop);
    overlay.appendChild(panel);
    document.body.appendChild(overlay);
    overlay.addEventListener("click", function(e) {
      const t = e.target;
      if (t) {
        if (t.getAttribute) {
          if (t.getAttribute("data-mk-fv-close")) {
            closeViewer();
          }
        }
      }
    });
  }
  function openViewer(link) {
    build();
    const kind = link.getAttribute("data-kind") || "file";
    const view = link.getAttribute("href") || "";
    const name = link.getAttribute("data-name") || "";
    title.textContent = name;
    dl.href = link.getAttribute("data-download") || view;
    dl.setAttribute("download", name);
    body.innerHTML = "";
    if (kind === "image") {
      const img = el("img", "mk-fv__img");
      img.alt = name;
      img.src = view;
      body.appendChild(img);
    } else if (kind === "pdf") {
      const fr = el("iframe", "mk-fv__frame");
      fr.title = name;
      fr.src = view;
      body.appendChild(fr);
    } else {
      const p = el("p", "mk-fv__none");
      p.textContent = T.noPreview;
      body.appendChild(p);
    }
    lastFocus = link.ownerDocument.activeElement;
    overlay.hidden = false;
    document.documentElement.classList.add("mk-fv-open");
    try {
      closeBtn.focus();
    } catch {
    }
  }
  function closeViewer() {
    if (!overlay) {
      return;
    }
    if (overlay.hidden) {
      return;
    }
    overlay.hidden = true;
    body.innerHTML = "";
    document.documentElement.classList.remove("mk-fv-open");
    if (lastFocus) {
      if (lastFocus.focus) {
        try {
          lastFocus.focus();
        } catch {
        }
      }
    }
  }
  document.addEventListener("click", function(e) {
    const t = e.target;
    if (!t) {
      return;
    }
    if (!t.closest) {
      return;
    }
    const link = t.closest("a[data-mk-file]");
    if (!link) {
      return;
    }
    if (e.metaKey) {
      return;
    }
    if (e.ctrlKey) {
      return;
    }
    if (e.shiftKey) {
      return;
    }
    e.preventDefault();
    openViewer(link);
  });
  document.addEventListener("keydown", function(e) {
    if (e.key === "Escape") {
      closeViewer();
    }
  });
})();
