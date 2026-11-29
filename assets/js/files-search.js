(function() {
  if (window.mankaiFilesSearchReady) {
    return;
  }
  window.mankaiFilesSearchReady = true;
  function bind(form) {
    const input = form.querySelector(".cp-files-search__input");
    const clear = form.querySelector(".cp-files-search__clear");
    if (!input || !clear) {
      return;
    }
    let applied = input.value.trim();
    const show = function() {
      clear.hidden = "" === input.value;
    };
    input.addEventListener("input", show);
    form.addEventListener("submit", function() {
      applied = input.value.trim();
    });
    clear.addEventListener("click", function() {
      const was = applied;
      input.value = "";
      show();
      if ("" === was) {
        input.focus();
        return;
      }
      input.disabled = true;
      if ("function" === typeof form.requestSubmit) {
        form.requestSubmit();
      } else {
        form.submit();
      }
      input.disabled = false;
      input.blur();
    });
    document.addEventListener("cp:live-swap", function() {
      applied = input.value.trim();
      show();
    });
    show();
  }
  document.querySelectorAll(".cp-files-search").forEach(bind);
})();
