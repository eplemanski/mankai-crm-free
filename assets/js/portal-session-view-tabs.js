(function() {
  const root = document.querySelector("[data-cp-svp-tabs]");
  if (!root || root.getAttribute("data-ready")) {
    return;
  }
  root.setAttribute("data-ready", "1");
  const tabs = Array.from(root.querySelectorAll("[data-cp-svp-tab]"));
  const KEY_STEP = { ArrowRight: 1, ArrowLeft: -1 };
  function show(tab) {
    tabs.forEach(function(t) {
      const on = t === tab;
      t.classList.toggle("is-on", on);
      t.setAttribute("aria-selected", on ? "true" : "false");
      const body = document.getElementById(
        t.getAttribute("aria-controls")
      );
      if (body) {
        body.hidden = !on;
      }
    });
  }
  function bindSlider(box) {
    const track = box.querySelector(".cp-svp-slider-track");
    if (!track) {
      return;
    }
    box.addEventListener("click", function(e) {
      const btn = e.target.closest("[data-cp-svp-slide]");
      if (!btn || !box.contains(btn)) {
        return;
      }
      const dir = btn.getAttribute("data-cp-svp-slide") === "next" ? 1 : -1;
      const gap = 8;
      const step = (track.clientWidth - gap * 2) / 3 + gap;
      track.scrollBy({ left: dir * step, behavior: "smooth" });
    });
  }
  root.addEventListener("click", function(e) {
    const tab = e.target.closest("[data-cp-svp-tab]");
    if (tab && root.contains(tab)) {
      show(tab);
    }
  });
  root.addEventListener("keydown", function(e) {
    const step = KEY_STEP[e.key] || 0;
    if (!step) {
      return;
    }
    e.preventDefault();
    const i = tabs.indexOf(root.ownerDocument.activeElement);
    if (i < 0) {
      return;
    }
    const next = tabs[(i + step + tabs.length) % tabs.length];
    next.focus();
    show(next);
  });
  document.querySelectorAll("[data-cp-svp-slider]").forEach(bindSlider);
})();
