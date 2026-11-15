(function() {
  function q(s, r) {
    return (r || document).querySelector(s);
  }
  function qa(s, r) {
    return Array.prototype.slice.call(
      (r || document).querySelectorAll(s)
    );
  }
  function closeFilters(except) {
    qa("[data-cp-txn-th-filter]").forEach(function(w) {
      if (except && w === except) {
        return;
      }
      w.classList.remove("is-open");
      const b = q(".cp-txn-th-filter__btn", w), p = q(".cp-txn-th-filter__panel", w);
      if (b) {
        b.setAttribute("aria-expanded", "false");
      }
      if (p) {
        p.hidden = true;
      }
    });
  }
  function filterVal(key) {
    const w = q('[data-cp-txn-th-filter="' + key + '"]');
    return w ? w.getAttribute("data-value") || "" : "";
  }
  function applyFilters() {
    const m = filterVal("method");
    const t = filterVal("type");
    const a = filterVal("account");
    let shown = 0;
    qa(".cp-txn-row").forEach(function(row) {
      const ok = (!m || row.getAttribute("data-method") === m) && (!t || row.getAttribute("data-type") === t) && (!a || row.getAttribute("data-account") === a);
      if (ok) {
        row.removeAttribute("hidden");
        shown++;
      } else {
        row.setAttribute("hidden", "");
      }
    });
    const empty = q("#cp-txn-empty-filter");
    if (empty) {
      if (shown === 0 && qa(".cp-txn-row").length) {
        empty.classList.add("is-visible");
      } else {
        empty.classList.remove("is-visible");
      }
    }
  }
  function setFilter(wrap, val, label) {
    wrap.setAttribute("data-value", val || "");
    wrap.classList.toggle("is-active", !!val);
    const lab = q(".cp-txn-th-filter__label", wrap);
    if (lab) {
      lab.textContent = val ? label : lab.getAttribute("data-default") || label;
    }
    qa(".cp-txn-th-filter__option", wrap).forEach(function(o) {
      const on = (o.getAttribute("data-value") || "") === (val || "");
      o.classList.toggle("is-selected", on);
      o.setAttribute("aria-selected", on ? "true" : "false");
    });
    applyFilters();
  }
  const overlay = q("#cp-txn-detail-overlay");
  const body = q("#cp-txn-detail-body");
  let lastFocus = null;
  function closeDetail() {
    if (!overlay) {
      return;
    }
    overlay.hidden = true;
    overlay.classList.remove("is-open");
    if (body) {
      body.innerHTML = "";
    }
    document.body.classList.remove("cp-txn-detail-lock");
    if (lastFocus && lastFocus.focus) {
      try {
        lastFocus.focus();
      } catch {
      }
    }
  }
  function openDetail(row) {
    if (!overlay || !body) {
      return;
    }
    const src = q(".cp-txn-detail-src", row);
    if (!src) {
      return;
    }
    lastFocus = row.ownerDocument.activeElement;
    body.innerHTML = src.innerHTML;
    overlay.hidden = false;
    overlay.classList.add("is-open");
    document.body.classList.add("cp-txn-detail-lock");
    const close = q("[data-cp-txn-detail-dismiss]", overlay);
    if (close) {
      close.focus();
    }
  }
  document.addEventListener("click", function(e) {
    const t = e.target;
    if (!t || !t.closest) {
      return;
    }
    const btn = t.closest(".cp-txn-th-filter__btn");
    if (btn) {
      e.preventDefault();
      e.stopPropagation();
      const wrap = btn.closest("[data-cp-txn-th-filter]");
      const panel = wrap ? q(".cp-txn-th-filter__panel", wrap) : null;
      const open = wrap && wrap.classList.contains("is-open");
      closeFilters();
      if (!open && wrap && panel) {
        wrap.classList.add("is-open");
        btn.setAttribute("aria-expanded", "true");
        panel.hidden = false;
      }
      return;
    }
    const opt = t.closest(".cp-txn-th-filter__option");
    if (opt) {
      e.preventDefault();
      const wrap = opt.closest("[data-cp-txn-th-filter]");
      if (wrap) {
        setFilter(
          wrap,
          opt.getAttribute("data-value") || "",
          opt.textContent.trim()
        );
        closeFilters();
      }
      return;
    }
    if (t.closest("[data-cp-txn-th-filter] .cp-txn-th-filter__panel")) {
      return;
    }
    closeFilters();
    if (t.closest("[data-cp-txn-detail-dismiss]")) {
      e.preventDefault();
      closeDetail();
      return;
    }
    if (t.closest("a,button,input,select,textarea,.cp-txn-th-filter")) {
      return;
    }
    const row = t.closest("tr.cp-txn-row");
    if (row) {
      e.preventDefault();
      openDetail(row);
    }
  });
  document.addEventListener("keydown", function(e) {
    if (e.key === "Escape") {
      closeFilters();
      closeDetail();
      return;
    }
    if ((e.key === "Enter" || e.key === " ") && e.target && e.target.classList && e.target.classList.contains("cp-txn-row")) {
      e.preventDefault();
      openDetail(e.target);
    }
  });
})();
