(function() {
  "use strict";
  if (window.mankaiServicesFilterLoaded) {
    return;
  }
  window.mankaiServicesFilterLoaded = true;
  function ready(fn) {
    if (document.readyState === "loading") {
      document.addEventListener("DOMContentLoaded", fn, { once: true });
    } else {
      fn();
    }
  }
  function isOverlay(el) {
    const position = window.getComputedStyle(el).position;
    return position === "fixed" || position === "sticky" || position === "absolute";
  }
  function overlayHeaderBottom(page) {
    let best = 0;
    const all = document.body ? document.body.querySelectorAll("*") : [];
    for (let i = 0; i < all.length; i++) {
      const el = all[i];
      if (page === el || page.contains(el) || el.contains(page)) {
        continue;
      }
      if (!isOverlay(el)) {
        continue;
      }
      const box = el.getBoundingClientRect();
      if (box.height < 24 || box.width < window.innerWidth * 0.6) {
        continue;
      }
      if (box.top > 8) {
        continue;
      }
      if (box.bottom > best) {
        best = box.bottom;
      }
    }
    return best;
  }
  function guardAgainstOverlayHeader() {
    const page = document.querySelector(".mk-services");
    if (!page) {
      return;
    }
    page.style.paddingTop = "";
    let bottom = 0;
    const named = document.querySelectorAll(
      'header, [role="banner"], .site-header'
    );
    for (let i = 0; i < named.length; i++) {
      if (page.contains(named[i]) || named[i].contains(page)) {
        continue;
      }
      if (isOverlay(named[i])) {
        bottom = named[i].getBoundingClientRect().bottom;
      }
      break;
    }
    if (!(bottom > 0)) {
      bottom = overlayHeaderBottom(page);
    }
    if (!(bottom > 0)) {
      return;
    }
    const overlap = bottom - page.getBoundingClientRect().top;
    if (!(overlap > 0)) {
      return;
    }
    page.style.paddingTop = overlap + 32 + "px";
  }
  function applyScheme() {
    if (typeof window.mankaiServicesApplyScheme === "function") {
      window.mankaiServicesApplyScheme();
    }
  }
  function watchScheme() {
    applyScheme();
    window.addEventListener("load", applyScheme);
    window.addEventListener("resize", applyScheme);
    if (window.matchMedia) {
      const mq = window.matchMedia("(prefers-color-scheme: dark)");
      if (mq.addEventListener) {
        mq.addEventListener("change", applyScheme);
      } else if (mq.addListener) {
        mq.addListener(applyScheme);
      }
    }
    if (window.MutationObserver) {
      const observer = new window.MutationObserver(applyScheme);
      const options = {
        attributes: true,
        attributeFilter: ["class", "style", "data-theme"]
      };
      if (document.documentElement) {
        observer.observe(document.documentElement, options);
      }
      if (document.body) {
        observer.observe(document.body, options);
      }
    }
  }
  function init() {
    watchScheme();
    guardAgainstOverlayHeader();
    window.addEventListener("resize", guardAgainstOverlayHeader);
    window.addEventListener("load", guardAgainstOverlayHeader);
    const bar = document.querySelector("[data-mk-services-filters]");
    const wrap = document.querySelector("[data-mk-services-rows]");
    if (!bar || !wrap) {
      return;
    }
    const pills = [].slice.call(
      bar.querySelectorAll("[data-mk-services-pill]")
    );
    const rows = [].slice.call(
      wrap.querySelectorAll("[data-mk-services-row]")
    );
    if (!pills.length || !rows.length) {
      return;
    }
    function keyExists(key) {
      if (!key) {
        return true;
      }
      for (let i = 0; i < pills.length; i++) {
        if (pills[i].getAttribute("data-mk-services-pill") === key) {
          return true;
        }
      }
      return false;
    }
    function apply(key, pushUrl) {
      const selected = keyExists(key) ? key || "" : "";
      for (let i = 0; i < pills.length; i++) {
        const pk = pills[i].getAttribute("data-mk-services-pill") || "";
        const on = pk === selected;
        pills[i].setAttribute(
          "aria-pressed",
          on ? "true" : "false"
        );
        pills[i].classList.toggle("is-selected", on);
      }
      for (let r = 0; r < rows.length; r++) {
        const rk = rows[r].getAttribute("data-mk-services-row") || "";
        const show = selected === "" || rk === selected;
        rows[r].hidden = !show;
        rows[r].classList.toggle("is-hidden", !show);
        const label = rows[r].querySelector(
          "[data-mk-services-row-label]"
        );
        if (label) {
          const hideLabel = selected !== "";
          label.hidden = hideLabel;
          label.classList.toggle("is-hidden", hideLabel);
        }
      }
      wrap.setAttribute("data-mk-services-selected", selected);
      if (pushUrl && window.history && window.history.replaceState) {
        try {
          const url = new URL(window.location.href);
          if (selected) {
            url.searchParams.set("category", selected);
          } else {
            url.searchParams.delete("category");
          }
          window.history.replaceState(null, "", url.toString());
        } catch (e) {
        }
      }
    }
    bar.addEventListener("click", function(e) {
      const pill = e.target && e.target.closest ? e.target.closest("[data-mk-services-pill]") : null;
      if (!pill || !bar.contains(pill)) {
        return;
      }
      e.preventDefault();
      apply(pill.getAttribute("data-mk-services-pill") || "", true);
    });
    let fromUrl = "";
    try {
      fromUrl = new URL(window.location.href).searchParams.get(
        "category"
      ) || "";
    } catch (e2) {
      fromUrl = "";
    }
    apply(fromUrl, false);
  }
  ready(init);
})();
