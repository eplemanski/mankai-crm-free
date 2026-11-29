(function() {
  if (window.mankaiGalleryNewReady) {
    return;
  }
  window.mankaiGalleryNewReady = true;
  const FORM = "[data-cp-gal-new-form]";
  const BUTTON = "[data-cp-gal-new-create]";
  const NOTE = "[data-cp-gal-new-unpicked]";
  function createButton(form) {
    const dialog = form.closest(".cp-choice-dialog");
    return dialog ? dialog.querySelector(BUTTON) : null;
  }
  function unpicked(form) {
    const input = form.querySelector(".cp-client-picker__input");
    const value = form.querySelector(".cp-client-picker__value");
    if (!input || !value || "" === input.value.trim()) {
      return null;
    }
    return "" === value.value ? input : null;
  }
  function note(form, show) {
    const el = form.querySelector(NOTE);
    if (el) {
      el.hidden = !show;
    }
  }
  document.addEventListener("submit", (event) => {
    const form = event.target instanceof Element ? event.target.closest(FORM) : null;
    if (!form) {
      return;
    }
    if (form.hasAttribute("data-cp-gal-new-sending")) {
      event.preventDefault();
      return;
    }
    const input = unpicked(form);
    if (input) {
      event.preventDefault();
      note(form, true);
      input.focus();
      return;
    }
    form.setAttribute("data-cp-gal-new-sending", "");
    const button = createButton(form);
    if (button) {
      const label = button.querySelector("span") || button;
      button.setAttribute("data-cp-gal-new-label", label.textContent);
      label.textContent = button.getAttribute("data-cp-gal-new-busy") || label.textContent;
      button.setAttribute("aria-busy", "true");
      button.disabled = true;
    }
  });
  document.addEventListener("cp-client-picker:pick", (event) => {
    const form = event.target instanceof Element ? event.target.closest(FORM) : null;
    if (form) {
      note(form, false);
    }
  });
  document.addEventListener("input", (event) => {
    const form = event.target instanceof Element ? event.target.closest(FORM) : null;
    if (form && event.target.matches(".cp-client-picker__input") && "" === event.target.value.trim()) {
      note(form, false);
    }
  });
  window.addEventListener("pageshow", (event) => {
    if (!event.persisted) {
      return;
    }
    document.querySelectorAll(FORM).forEach((form) => {
      form.removeAttribute("data-cp-gal-new-sending");
      const button = createButton(form);
      if (button && button.hasAttribute("data-cp-gal-new-label")) {
        const label = button.querySelector("span") || button;
        label.textContent = button.getAttribute(
          "data-cp-gal-new-label"
        );
        button.removeAttribute("aria-busy");
        button.disabled = false;
      }
    });
  });
})();
