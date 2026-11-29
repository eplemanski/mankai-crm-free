(function() {
  if (window.mankaiSeValuePanelReady) {
    return;
  }
  window.mankaiSeValuePanelReady = true;
  const FORM_ID = "cp-se-panel-value-form";
  function num(value) {
    const n = parseFloat(value);
    return isNaN(n) ? 0 : n;
  }
  function cents(n) {
    return Math.round(n * 100) / 100;
  }
  function money(summary, amount) {
    const decimals = parseInt(
      summary.getAttribute("data-cp-money-decimals"),
      10
    );
    const parts = Math.abs(amount).toFixed(isNaN(decimals) ? 2 : decimals).split(".");
    parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ",");
    const symbol = summary.getAttribute("data-cp-money-symbol") || "";
    const space = "1" === summary.getAttribute("data-cp-money-space") ? " " : "";
    return (amount < 0 ? "-" : "") + symbol + space + parts.join(".");
  }
  function syncPhases() {
    const bill = document.getElementById("cp-se-billing-mode");
    const wrap = document.getElementById("cp-se-phases-wrap");
    if (wrap) {
      wrap.hidden = !(bill && "milestones" === bill.value);
    }
  }
  function update() {
    const summary = document.querySelector(
      "#" + FORM_ID + " .cp-se-value-summary"
    );
    if (!summary) {
      return;
    }
    const derived = "function" === typeof window.mankaiSeApplyPhaseDerivedAmounts ? window.mankaiSeApplyPhaseDerivedAmounts() : null;
    const totalEl = document.getElementById("cp-se-total");
    const retEl = document.getElementById("cp-se-retainer");
    const remEl = document.getElementById("cp-se-sum-remaining");
    const bill = document.getElementById("cp-se-billing-mode");
    const total = cents(
      derived ? derived.total : num(totalEl && totalEl.value)
    );
    const retainer = cents(
      derived ? derived.retainer : num(retEl && retEl.value)
    );
    const credit = remEl ? num(remEl.getAttribute("data-cp-coupon-credit")) : 0;
    const paid = remEl ? num(remEl.getAttribute("data-cp-paid")) : 0;
    let remaining = Math.max(
      0,
      cents(Math.max(0, cents(total - credit)) - paid)
    );
    if (bill && "milestones" === bill.value && remEl) {
      const ledger = parseFloat(
        remEl.getAttribute("data-cp-calc-remaining")
      );
      if (!isNaN(ledger)) {
        remaining = cents(ledger);
      }
    }
    [
      ["cp-se-sum-total", total],
      ["cp-se-sum-retainer", retainer],
      ["cp-se-sum-remaining", remaining]
    ].forEach(function(row) {
      const el = document.getElementById(row[0]);
      if (el) {
        el.textContent = money(summary, row[1]);
      }
    });
  }
  function setUp() {
    const form = document.getElementById(FORM_ID);
    if (!form || form.hasAttribute("data-cp-se-value-ready")) {
      return;
    }
    form.setAttribute("data-cp-se-value-ready", "1");
    window.mankaiSeOnPhasesChanged = update;
    syncPhases();
    update();
  }
  document.addEventListener("input", function(e) {
    const id = e.target && e.target.id;
    if (("cp-se-total" === id || "cp-se-retainer" === id) && e.target.closest("#" + FORM_ID)) {
      update();
    }
  });
  document.addEventListener("change", function(e) {
    if (e.target && "cp-se-billing-mode" === e.target.id && e.target.closest("#" + FORM_ID)) {
      syncPhases();
      update();
    }
  });
  new MutationObserver(setUp).observe(document.documentElement, {
    childList: true,
    subtree: true
  });
  setUp();
})();
