(function() {
  const goToSlide = window.mankaiWebsiteEnhance.goToSlide;
  function syncFilters(bar) {
    if (!bar) {
      return;
    }
    bar.querySelectorAll("[data-mk-filter]").forEach(function(b) {
      b.setAttribute(
        "aria-pressed",
        b.classList.contains("is-active") ? "true" : "false"
      );
    });
  }
  function labelDot(d, i) {
    if (!d.getAttribute("aria-label")) {
      d.setAttribute("aria-label", goToSlide.replace("%d", i + 1));
    }
    if (d.classList.contains("mk-slider__dot--active")) {
      d.setAttribute("aria-current", "true");
    } else {
      d.removeAttribute("aria-current");
    }
  }
  function syncDots() {
    document.querySelectorAll(".mk-slider[data-mk-slider]").forEach(function(root) {
      root.querySelectorAll(".mk-slider__dot").forEach(labelDot);
    });
  }
  document.addEventListener("click", function(e) {
    const b = e.target.closest("[data-mk-filter]");
    if (b) {
      const bar = b.closest(
        ".mk-offering-filters,.mk-portfolio-filters"
      );
      setTimeout(function() {
        syncFilters(bar);
      }, 0);
    }
    if (e.target.closest(".mk-slider__btn,.mk-slider__dot")) {
      setTimeout(syncDots, 30);
    }
  });
  function boot() {
    setTimeout(syncDots, 60);
  }
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", boot);
  } else {
    boot();
  }
})();
