(function() {
  "use strict";
  const config = window.mankaiTasksDeckConfig;
  if (!config || window.mankaiTasksPrefLoaded) {
    return;
  }
  window.mankaiTasksPrefLoaded = true;
  document.addEventListener("change", function(event) {
    const input = event.target;
    const box = input && input.closest ? input.closest("[data-deck-pref]") : null;
    if (!box || input.name !== "cp_deck_celebrate") {
      return;
    }
    const note = box.querySelector("[data-deck-pref-note]");
    const body = new FormData();
    body.append("action", "mankai_minibrain_prefs");
    body.append("nonce", config.nonce);
    body.append("celebrate", input.value);
    fetch(config.ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      body
    }).then((response) => response.json()).then((answer) => {
      if (note) {
        note.textContent = answer && answer.success ? note.getAttribute("data-saved") : note.getAttribute("data-failed");
      }
    }).catch(() => {
      if (note) {
        note.textContent = note.getAttribute("data-failed");
      }
    });
  });
})();
