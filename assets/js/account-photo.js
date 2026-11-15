(function() {
  const input = document.querySelector("[data-cpm-acct-photo]");
  if (!input || !input.form || input.dataset.cpmBound === "1") {
    return;
  }
  input.dataset.cpmBound = "1";
  input.addEventListener("change", function() {
    if (!input.files || !input.files.length) {
      return;
    }
    input.form.classList.add("is-busy");
    input.form.submit();
  });
  document.addEventListener("click", function(event) {
    const pick = event.target instanceof Element ? event.target.closest("[data-cpm-acct-pick]") : null;
    if (!pick) {
      return;
    }
    const menu = pick.closest("details");
    if (menu) {
      menu.open = false;
    }
    input.click();
  });
})();
