(function() {
  if (window.mankaiWfRunPickerBooted) {
    return;
  }
  window.mankaiWfRunPickerBooted = true;
  function applyFilter(root, search) {
    const q = (search.value || "").trim().toLowerCase();
    let shown = 0;
    root.querySelectorAll(".cp-sv-q-attach-opt").forEach((card) => {
      const hay = (card.getAttribute("data-search") || "").toLowerCase();
      const match = !q || hay.indexOf(q) !== -1;
      card.hidden = !match;
      if (match) {
        shown++;
      }
    });
    const empty = root.querySelector(".cp-sv-q-attach-none");
    if (empty) {
      empty.hidden = shown > 0;
    }
  }
  function onSearch(e) {
    const search = e.target;
    if (!search.classList || !search.classList.contains("cp-sv-q-attach-search")) {
      return;
    }
    const root = search.closest("[data-cp-wf-picker]");
    if (root) {
      applyFilter(root, search);
    }
  }
  document.addEventListener("input", onSearch, true);
  document.addEventListener("search", onSearch, true);
  document.addEventListener("change", (e) => {
    const radio = e.target;
    if (!radio.classList || !radio.classList.contains("cp-sv-q-attach-opt__input")) {
      return;
    }
    const root = radio.closest("[data-cp-wf-picker]");
    if (!root) {
      return;
    }
    const hiddenId = root.getAttribute("data-cp-wf-hidden") || "";
    const hidden = hiddenId ? document.getElementById(hiddenId) : null;
    if (hidden) {
      hidden.value = radio.value || "";
    }
  });
})();
