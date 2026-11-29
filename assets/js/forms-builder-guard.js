window.mankaiFbGuardStart = function(app, config) {
  "use strict";
  if (!app || !config || !config.form || !window.mankaiPortalUnsavedGuard || app.getAttribute("data-cp-fb-guard") === "1") {
    return;
  }
  app.setAttribute("data-cp-fb-guard", "1");
  let saved = JSON.stringify(config.form);
  window.mankaiPortalUnsavedGuard.setCheck(app, function() {
    return JSON.stringify(config.form) !== saved;
  });
  app.addEventListener("cp:saved", function() {
    saved = JSON.stringify(config.form);
  });
};
window.mankaiFbGuardStart(
  document.getElementById("cp-fb-app"),
  window.MANKAI_FB_CONFIG
);
