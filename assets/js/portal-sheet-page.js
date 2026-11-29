(function() {
  if (window.mankaiPortalSheetPage) {
    return;
  }
  const page = document.querySelector(".cp-sheet-page");
  const side = document.getElementById("cp-sheet-page-side");
  const bar = page ? page.querySelector("[data-cp-sheet-page-bar]") : null;
  const narrow = window.matchMedia("(max-width: 899px)");
  let sideInView = false;
  function syncBar() {
    if (bar) {
      bar.hidden = !narrow.matches || sideInView;
    }
  }
  function landing() {
    const shown = (el) => el.getClientRects().length > 0;
    const pick = (selector) => Array.prototype.slice.call(side.querySelectorAll(selector)).find(shown);
    return pick("[data-cp-sheet-page-primary]:not([disabled])") || pick("button:not([disabled]), a[href]") || side;
  }
  if (bar && side) {
    if (window.IntersectionObserver) {
      new window.IntersectionObserver(
        (entries) => {
          sideInView = entries.some(
            (entry) => entry.isIntersecting
          );
          syncBar();
        },
        { threshold: 0.15 }
      ).observe(side);
    }
    narrow.addEventListener("change", syncBar);
    syncBar();
    const go = bar.querySelector("[data-cp-sheet-page-go]");
    if (go) {
      go.addEventListener("click", () => {
        side.scrollIntoView({ behavior: "smooth", block: "start" });
        landing().focus({ preventScroll: true });
      });
    }
  }
  function setSheet(html) {
    const frame = page ? page.querySelector("iframe[data-cp-invoice-sheet-frame]") : null;
    if (frame && "string" === typeof html && html) {
      frame.srcdoc = html;
    }
  }
  function setBar(amount) {
    const out = bar ? bar.querySelector(".cp-sheet-page__bar-amount") : null;
    if (out && "string" === typeof amount) {
      out.textContent = amount;
    }
  }
  window.mankaiPortalSheetPage = { setSheet, setBar };
})();
