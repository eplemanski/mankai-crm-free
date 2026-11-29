(function() {
  const ORDERS = window.mankaiPrintOrders.orders;
  const I18N = window.mankaiPrintOrders.i18n;
  const STEP_KEYS = ["paid", "processing", "shipped", "delivered"];
  const PLACEHOLDER = '<div class="cp-prints-ph" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/></svg></div>';
  const root = document.querySelector("[data-cp-prints-list]");
  if (!root || root.getAttribute("data-ready")) {
    return;
  }
  root.setAttribute("data-ready", "1");
  function esc(s) {
    return String(s === null || s === void 0 ? "" : s).replace(
      /[&<>"']/g,
      function(c) {
        return {
          "&": "&amp;",
          "<": "&lt;",
          ">": "&gt;",
          '"': "&quot;",
          "'": "&#39;"
        }[c];
      }
    );
  }
  function bindFilters() {
    const rows = Array.from(
      root.querySelectorAll("[data-cp-prints-stage]")
    );
    const empty = root.querySelector("[data-cp-prints-empty]");
    const announce = root.querySelector("[data-cp-prints-announce]");
    function paint(filter) {
      let shown = 0;
      let first = null;
      rows.forEach(function(row) {
        row.classList.remove("is-lead");
        const show = filter === "all" || row.getAttribute("data-cp-prints-stage") === filter;
        row.hidden = !show;
        if (show) {
          shown += 1;
          first = first || row;
        }
      });
      if (first) {
        first.classList.add("is-lead");
      }
      if (empty) {
        empty.hidden = shown > 0;
      }
      if (announce) {
        announce.textContent = shown === 1 ? I18N.one : String(I18N.many || "%d orders").replace(
          "%d",
          String(shown)
        );
      }
      root.querySelectorAll("[data-cp-prints-filter]").forEach(
        function(btn) {
          const on = btn.getAttribute("data-cp-prints-filter") === filter;
          btn.classList.toggle("is-on", on);
          btn.setAttribute("aria-pressed", on ? "true" : "false");
        }
      );
    }
    root.addEventListener("click", function(e) {
      const btn = e.target.closest("[data-cp-prints-filter]");
      if (btn && root.contains(btn)) {
        paint(btn.getAttribute("data-cp-prints-filter"));
      }
    });
    paint("all");
  }
  function stepClass(i, idx) {
    if (i < idx) {
      return " is-done";
    }
    return i === idx ? " is-on" : "";
  }
  function stepsHtml(status) {
    if (status === "cancelled") {
      return '<p class="cp-prints-cancelled">' + esc(I18N.cancelled) + "</p>";
    }
    const idx = Math.max(0, STEP_KEYS.indexOf(status));
    return STEP_KEYS.map(function(key, i) {
      const line = i < STEP_KEYS.length - 1 ? '<span class="cp-prints-step-line' + (i < idx ? " is-done" : "") + '"></span>' : "";
      return '<div class="cp-prints-step cp-prints-step--' + key + stepClass(i, idx) + '"><b></b><span>' + esc(I18N[key] || key) + "</span></div>" + line;
    }).join("");
  }
  function linesHtml(items) {
    return (items || []).map(function(it) {
      const media = it.thumb ? '<img src="' + esc(it.thumb) + '" alt="" />' : PLACEHOLDER;
      const detail = it.detail ? "<small>" + esc(it.detail) + "</small>" : "";
      return '<div class="cp-prints-line">' + media + "<div><strong>" + esc(it.name || "") + "</strong>" + detail + "</div><em>" + esc(it.price || "") + "</em></div>";
    }).join("");
  }
  function trackingHtml(order) {
    const head = "<div><h3>" + esc(I18N.tracking) + "</h3>";
    const note = order.trackNote ? "<p>" + esc(order.trackNote) + "</p>" : "";
    if (order.track) {
      return head + '<p><a class="cp-prints-track" href="' + esc(order.track) + '" target="_blank" rel="noopener noreferrer">' + esc(order.track) + "</a></p>" + note + "</div>";
    }
    if (order.trackRef) {
      return head + "<p>" + esc(order.trackRef) + "</p>" + note + "</div>";
    }
    if (order.status !== "cancelled" && order.status !== "delivered") {
      return head + "<p>" + esc(I18N.trackWait) + "</p></div>";
    }
    return "";
  }
  function bindSheet() {
    const back = document.querySelector("[data-cp-prints-sheet]");
    const dialog = back && back.querySelector("[data-cp-prints-dialog]");
    if (!back || !dialog) {
      return;
    }
    const part = function(name) {
      return back.querySelector("[data-cp-prints-" + name + "]");
    };
    const title = document.getElementById("cp-prints-sheet-title");
    const meta = part("meta");
    const steps = part("steps");
    const lines = part("lines");
    const bill = part("bill");
    const blocks = part("blocks");
    let lastOpen = null;
    function closeSheet() {
      back.classList.remove("is-open");
      back.hidden = true;
      document.body.classList.remove("cp-prints-locked");
      if (lastOpen && typeof lastOpen.focus === "function") {
        lastOpen.focus();
      }
      lastOpen = null;
    }
    function openSheet(id) {
      const order = ORDERS[id];
      if (!order) {
        return;
      }
      if (title) {
        title.textContent = order.title || "";
      }
      if (meta) {
        meta.textContent = order.meta || "";
      }
      if (steps) {
        steps.innerHTML = stepsHtml(order.status || "paid");
      }
      if (lines) {
        lines.innerHTML = linesHtml(order.items);
      }
      if (bill) {
        bill.innerHTML = '<div class="is-total"><dt>' + esc(I18N.total) + "</dt><dd>" + esc(order.total || "") + "</dd></div>";
      }
      if (blocks) {
        const ship = order.ship ? "<div><h3>" + esc(I18N.ship) + "</h3><p>" + esc(order.ship).replace(/\n/g, "<br />") + "</p></div>" : "";
        blocks.innerHTML = ship + trackingHtml(order);
      }
      back.hidden = false;
      back.classList.add("is-open");
      document.body.classList.add("cp-prints-locked");
      dialog.focus();
    }
    document.addEventListener("click", function(e) {
      const openBtn = e.target.closest("[data-cp-prints-open]");
      if (openBtn && root.contains(openBtn)) {
        e.preventDefault();
        lastOpen = openBtn;
        openSheet(openBtn.getAttribute("data-cp-prints-open"));
        return;
      }
      if (e.target.closest("[data-cp-prints-close]") || e.target === back) {
        closeSheet();
      }
    });
    document.addEventListener("keydown", function(e) {
      if (e.key === "Escape" && back.classList.contains("is-open")) {
        closeSheet();
      }
    });
  }
  bindFilters();
  bindSheet();
})();
