(function() {
  if (window.mankaiSessionBasicsPanelReady) {
    return;
  }
  window.mankaiSessionBasicsPanelReady = true;
  document.addEventListener("change", (event) => {
    const select = event.target;
    if (!(select instanceof HTMLSelectElement) || !select.hasAttribute("data-cp-se-type-saved")) {
      return;
    }
    const row = select.closest(".cp-se-basics-row");
    const note = row ? row.querySelector(".cp-se-basics-row__note") : null;
    if (note) {
      note.hidden = "" === select.value || select.value === select.getAttribute("data-cp-se-type-saved");
    }
  });
})();
