(function() {
  if (window.mankaiFilterMenuReady) {
    return;
  }
  window.mankaiFilterMenuReady = true;
  document.addEventListener("click", function(event) {
    const button = event.target instanceof Element ? event.target.closest("[data-cp-filter-more]") : null;
    const section = button ? button.closest(".cp-filter-menu__section") : null;
    if (!section) {
      return;
    }
    event.preventDefault();
    const extras = section.querySelectorAll("[data-cp-filter-extra]");
    extras.forEach(function(item) {
      item.hidden = false;
    });
    button.hidden = true;
    const first = extras.length ? extras[0].querySelector("a") : null;
    if (first) {
      first.focus();
    }
  });
})();
