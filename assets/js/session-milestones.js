function mankaiSeInitMilestonesUi() {
  const wrap = document.getElementById("cp-se-phases-wrap");
  if (!wrap || wrap.getAttribute("data-cp-se-ms-wired") === "1") {
    return;
  }
  wrap.setAttribute("data-cp-se-ms-wired", "1");
  const cfg = window.mankaiSeMsCfg || {
    max: 30,
    phTitle: "",
    phDesc: "",
    lblTitle: "Title",
    lblTitleAria: "Phase title",
    lblAmount: "Amount",
    lblDesc: "Description",
    strUp: "Move up",
    strDown: "Move down",
    strRemove: "Remove phase",
    strToolbar: "Reorder phase",
    strStatusNotInvoiced: "Not invoiced"
  };
  function gid() {
    return "s_" + Date.now().toString(36) + "_" + Math.random().toString(36).slice(2, 12);
  }
  function el(tag, cls, attrs) {
    const n = document.createElement(tag);
    if (cls) {
      n.className = cls;
    }
    if (attrs) {
      Object.keys(attrs).forEach(function(k) {
        const v = attrs[k];
        if (v === null || v === void 0) {
          return;
        }
        if (k === "text") {
          n.textContent = v;
          return;
        }
        n.setAttribute(k, String(v));
      });
    }
    return n;
  }
  function setNames(card, i) {
    const b = "cp_portal_session_meta[mankai_project_milestones][" + i + "]";
    let x = card.querySelector(".cp-se-ms-id");
    if (x) {
      x.name = b + "[id]";
    }
    x = card.querySelector(".cp-se-ms-title");
    if (x) {
      x.name = b + "[title]";
    }
    x = card.querySelector(".cp-se-ms-amt");
    if (x) {
      x.name = b + "[amount]";
    }
    x = card.querySelector(".cp-se-ms-invoice");
    if (x) {
      x.name = b + "[invoice_id]";
    }
    x = card.querySelector(".cp-se-ms-sort");
    if (x) {
      x.name = b + "[sort]";
      x.value = String(i * 10);
    }
    x = card.querySelector(".cp-se-ms-desc");
    if (x) {
      x.name = b + "[description]";
    }
  }
  function msMax() {
    let mx = cfg.max || 30;
    if (wrap.dataset && wrap.dataset.cpMsMax) {
      const p = parseInt(wrap.dataset.cpMsMax, 10);
      if (!isNaN(p) && p > 0) {
        mx = p;
      }
    }
    return mx;
  }
  function siblingCard(card, dir) {
    let n = dir === -1 ? card.previousElementSibling : card.nextElementSibling;
    while (n && (!n.classList || !n.classList.contains("cp-se-ms-card"))) {
      n = dir === -1 ? n.previousElementSibling : n.nextElementSibling;
    }
    return n;
  }
  function onMove(e) {
    e.preventDefault();
    e.stopPropagation();
    let btn = e.currentTarget || e.target;
    if (btn && btn.nodeType !== 1) {
      btn = btn.parentElement;
    }
    if (!btn || btn.disabled) {
      return;
    }
    const card = btn.closest ? btn.closest(".cp-se-ms-card") : null;
    const host = document.getElementById("cp-se-phases-list");
    if (!card || !host) {
      return;
    }
    if (btn.classList.contains("cp-se-ms-up")) {
      const prev = siblingCard(card, -1);
      if (prev) {
        host.insertBefore(card, prev);
      }
    } else if (btn.classList.contains("cp-se-ms-down")) {
      const nx = siblingCard(card, 1);
      if (nx) {
        host.insertBefore(nx, card);
      }
    }
    reindex();
  }
  function onRemove(e) {
    e.preventDefault();
    e.stopPropagation();
    let btn = e.currentTarget || e.target;
    if (btn && btn.nodeType !== 1) {
      btn = btn.parentElement;
    }
    const card = btn && btn.closest ? btn.closest(".cp-se-ms-card") : null;
    if (!card || card.getAttribute("data-cp-ms-persisted") === "1") {
      return;
    }
    if (card.parentNode) {
      card.parentNode.removeChild(card);
    }
    reindex();
  }
  function wireCard(card) {
    if (card.getAttribute("data-cp-ms-wired") === "1") {
      return;
    }
    card.setAttribute("data-cp-ms-wired", "1");
    const up = card.querySelector(".cp-se-ms-up");
    const down = card.querySelector(".cp-se-ms-down");
    const rm = card.querySelector(".cp-se-ms-remove");
    if (up) {
      up.addEventListener("click", onMove);
    }
    if (down) {
      down.addEventListener("click", onMove);
    }
    if (rm) {
      rm.addEventListener("click", onRemove);
    }
  }
  function reindex() {
    const list = document.getElementById("cp-se-phases-list");
    if (!list) {
      return;
    }
    const cards = list.querySelectorAll(".cp-se-ms-card");
    const mx = msMax();
    const add = document.getElementById("cp-se-add-phase");
    const note = document.getElementById("cp-se-ms-max-note");
    const last = cards.length - 1;
    Array.prototype.forEach.call(cards, function(card, i) {
      setNames(card, i);
      wireCard(card);
      const up = card.querySelector(".cp-se-ms-up");
      const down = card.querySelector(".cp-se-ms-down");
      if (up) {
        if (i === 0) {
          up.setAttribute("disabled", "disabled");
        } else {
          up.removeAttribute("disabled");
        }
      }
      if (down) {
        if (i === last) {
          down.setAttribute("disabled", "disabled");
        } else {
          down.removeAttribute("disabled");
        }
      }
    });
    if (add) {
      if (cards.length >= mx) {
        add.setAttribute("disabled", "disabled");
        if (note) {
          note.removeAttribute("hidden");
        }
      } else {
        add.removeAttribute("disabled");
        if (note) {
          note.setAttribute("hidden", "hidden");
        }
      }
    }
    notifyPhasesChanged();
  }
  function addCard() {
    const list = document.getElementById("cp-se-phases-list");
    if (!list) {
      return;
    }
    if (list.querySelectorAll(".cp-se-ms-card").length >= msMax()) {
      return;
    }
    const idv = gid();
    const sid = String(idv).replace(/[^a-zA-Z0-9_-]/g, "_");
    const card = el("div", "cp-se-ms-card");
    card.setAttribute("data-cp-phase-row", "1");
    card.setAttribute("data-cp-phase-status", "not_invoiced");
    card.setAttribute("data-cp-ms-persisted", "0");
    const row = el(
      "div",
      "cp-se-ms-card__row cp-se-ms-card__row--title-amt"
    );
    const tw = el("div", "cp-se-ms-card__title-wrap");
    tw.appendChild(
      el("label", "cp-se-ms-card__field-label", {
        for: sid + "-title",
        text: cfg.lblTitle || "Title"
      })
    );
    const ti = el(
      "input",
      "cp-se-ms-field cp-se-ms-title cp-se-ms-card__title-input",
      {
        id: sid + "-title",
        type: "text",
        value: "",
        placeholder: cfg.phTitle || "",
        autocomplete: "off"
      }
    );
    ti.setAttribute(
      "aria-label",
      cfg.lblTitleAria || cfg.lblTitle || "Phase title"
    );
    tw.appendChild(ti);
    const aw = el("div", "cp-se-ms-card__amount-wrap");
    aw.appendChild(
      el("label", "cp-se-ms-card__field-label", {
        for: sid + "-amt",
        text: cfg.lblAmount || "Amount"
      })
    );
    aw.appendChild(
      el(
        "input",
        "cp-se-ms-field cp-se-ms-amt cp-se-ms-card__amount-input",
        {
          id: sid + "-amt",
          type: "number",
          step: "0.01",
          min: "0",
          value: "0.00"
        }
      )
    );
    row.appendChild(tw);
    row.appendChild(aw);
    card.appendChild(row);
    const det = el("details", "cp-se-ms-desc-fold");
    const sum = el("summary", "cp-se-ms-desc-fold__summary");
    sum.appendChild(
      el("span", "cp-se-ms-card__desc-label", {
        text: cfg.lblDesc || "Description"
      })
    );
    const chev = el("span", "cp-se-ms-desc-fold__chev");
    chev.setAttribute("aria-hidden", "true");
    chev.textContent = "\u203A";
    sum.appendChild(chev);
    det.appendChild(sum);
    det.appendChild(
      el(
        "textarea",
        "cp-se-ms-field cp-se-ms-desc cp-se-ms-card__desc",
        { id: sid + "-desc", rows: "2", placeholder: cfg.phDesc || "" }
      )
    );
    card.appendChild(det);
    card.appendChild(
      el("input", "cp-se-ms-field cp-se-ms-id", {
        type: "hidden",
        value: idv
      })
    );
    card.appendChild(
      el("input", "cp-se-ms-field cp-se-ms-invoice", {
        type: "hidden",
        value: "0"
      })
    );
    card.appendChild(
      el("input", "cp-se-ms-field cp-se-ms-sort", {
        type: "hidden",
        value: "0"
      })
    );
    const foot = el("footer", "cp-se-ms-card__footer");
    const tb = el("div", "cp-se-ms-toolbar");
    tb.setAttribute("role", "toolbar");
    tb.setAttribute("aria-label", cfg.strToolbar || "Reorder phase");
    function iconBtn(extra, label, txt) {
      const b = el(
        "button",
        "crm-btn crm-btn--sm cp-se-ms-icon-btn cp-se-ms-field " + extra,
        { type: "button" }
      );
      b.setAttribute("aria-label", label);
      const sp = el("span");
      sp.setAttribute("aria-hidden", "true");
      sp.textContent = txt;
      b.appendChild(sp);
      return b;
    }
    tb.appendChild(
      iconBtn("cp-se-ms-up", cfg.strUp || "Move up", "\u2191")
    );
    tb.appendChild(
      iconBtn("cp-se-ms-down", cfg.strDown || "Move down", "\u2193")
    );
    const rm = el(
      "button",
      "crm-btn crm-btn--danger crm-btn--sm cp-se-ms-icon-btn cp-se-ms-field cp-se-ms-remove",
      { type: "button" }
    );
    rm.setAttribute("aria-label", cfg.strRemove || "Remove phase");
    const rmsp = el("span");
    rmsp.setAttribute("aria-hidden", "true");
    rmsp.textContent = "\xD7";
    rm.appendChild(rmsp);
    tb.appendChild(rm);
    const end = el("div", "cp-se-ms-footer-end");
    const st = el("span", "cp-admin-status cp-admin-status--muted", {
      text: cfg.strStatusNotInvoiced || "Not invoiced"
    });
    st.setAttribute("role", "status");
    st.setAttribute("data-cp-phase-status", "not_invoiced");
    end.appendChild(st);
    foot.appendChild(tb);
    foot.appendChild(end);
    card.appendChild(foot);
    list.appendChild(card);
    reindex();
  }
  function phaseAmt(inp) {
    let v = inp ? parseFloat(String(inp.value).replace(/,/g, "")) : 0;
    if (isNaN(v) || v < 0) {
      v = 0;
    }
    return Math.round(v * 100) / 100;
  }
  function applyPhaseDerivedAmounts() {
    const bill = document.getElementById("cp-se-billing-mode");
    const on = !!(bill && bill.value === "milestones");
    const rows = document.querySelectorAll(".cp-se-value-amounts");
    Array.prototype.forEach.call(rows, function(row) {
      if (on) {
        row.setAttribute("hidden", "hidden");
      } else {
        row.removeAttribute("hidden");
      }
    });
    if (!on) {
      return null;
    }
    let first = 0, sum = 0, seen = false;
    const list = document.getElementById("cp-se-phases-list");
    if (list) {
      Array.prototype.forEach.call(
        list.querySelectorAll(".cp-se-ms-amt"),
        function(inp) {
          const v = phaseAmt(inp);
          if (!seen) {
            first = v;
            seen = true;
          }
          sum += v;
        }
      );
    }
    sum = Math.round(sum * 100) / 100;
    function setVal(id, v) {
      const field = document.getElementById(id);
      if (field) {
        field.value = v.toFixed(2);
      }
    }
    setVal("cp-se-retainer", first);
    setVal("cp-se-total", sum);
    setVal("cp-add-se-retainer", first);
    setVal("cp-add-se-total", sum);
    return { retainer: first, total: sum };
  }
  window.mankaiSeApplyPhaseDerivedAmounts = applyPhaseDerivedAmounts;
  function notifyPhasesChanged() {
    applyPhaseDerivedAmounts();
    if (typeof window.mankaiSeOnPhasesChanged === "function") {
      window.mankaiSeOnPhasesChanged();
    }
  }
  function syncPhaseWrap() {
    const bm2 = document.getElementById("cp-se-billing-mode");
    const on = !!(bm2 && bm2.value === "milestones");
    const sched = document.querySelector(".cp-se-payment-schedule");
    if (sched) {
      sched.style.display = on ? "none" : "";
    }
    if (on) {
      wrap.removeAttribute("hidden");
    } else {
      wrap.setAttribute("hidden", "hidden");
    }
    wrap.querySelectorAll(".cp-se-ms-field").forEach(function(node) {
      if (on) {
        node.removeAttribute("disabled");
      } else {
        node.setAttribute("disabled", "disabled");
      }
    });
    const add = document.getElementById("cp-se-add-phase");
    if (add) {
      if (on) {
        add.removeAttribute("disabled");
      } else {
        add.setAttribute("disabled", "disabled");
      }
    }
    if (on) {
      reindex();
    } else {
      notifyPhasesChanged();
    }
  }
  window.mankaiSeReplacePhasesFromTemplate = function(rows) {
    const list = document.getElementById("cp-se-phases-list");
    if (!list) {
      return;
    }
    while (list.firstChild) {
      list.removeChild(list.firstChild);
    }
    rows = Array.isArray(rows) ? rows : [];
    rows.forEach(function() {
      addCard();
    });
    const cards = list.querySelectorAll(".cp-se-ms-card");
    rows.forEach(function(row, i) {
      const card = cards[i];
      if (!card || !row) {
        return;
      }
      const t = card.querySelector(".cp-se-ms-title");
      if (t) {
        t.value = String(row.title || "");
      }
      const a = card.querySelector(".cp-se-ms-amt");
      if (a) {
        a.value = String(row.amount || "0.00");
      }
      const d = card.querySelector(".cp-se-ms-desc");
      if (d) {
        d.value = String(row.description || "");
      }
    });
    reindex();
  };
  window.mankaiSeApplyTypePhaseAttrs = function(opt) {
    if (!opt) {
      return;
    }
    if (document.querySelector("#cp-se-billing-mode[disabled]")) {
      return;
    }
    if (document.querySelector(
      '#cp-se-phases-list [data-cp-ms-persisted="1"]'
    )) {
      return;
    }
    const bm2 = opt.getAttribute("data-billing-mode") || "pay_in_full";
    const bill = document.getElementById("cp-se-billing-mode");
    if (bill) {
      bill.value = bm2 === "milestones" ? "milestones" : "pay_in_full";
    }
    let rows = [];
    try {
      rows = JSON.parse(opt.getAttribute("data-milestones") || "[]");
    } catch {
      rows = [];
    }
    window.mankaiSeReplacePhasesFromTemplate(
      bm2 === "milestones" ? rows : []
    );
    if (bill) {
      bill.dispatchEvent(new Event("change"));
    }
    const tot = document.getElementById("cp-add-se-total") || document.getElementById("cp-se-total");
    if (tot) {
      tot.dispatchEvent(new Event("input"));
    }
  };
  const addBtn = document.getElementById("cp-se-add-phase");
  if (addBtn) {
    addBtn.addEventListener("click", function() {
      addCard();
    });
  }
  const bm = document.getElementById("cp-se-billing-mode");
  if (bm) {
    bm.addEventListener("change", syncPhaseWrap);
  }
  wrap.addEventListener("input", function(e) {
    if (e.target && e.target.classList && e.target.classList.contains("cp-se-ms-amt")) {
      notifyPhasesChanged();
    }
  });
  syncPhaseWrap();
}
if (document.readyState === "loading") {
  document.addEventListener("DOMContentLoaded", mankaiSeInitMilestonesUi);
} else {
  mankaiSeInitMilestonesUi();
}
