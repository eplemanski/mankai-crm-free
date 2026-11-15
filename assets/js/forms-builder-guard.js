window.cpFbGuardStart = function(app, config) {
  "use strict";
  if (!app || !config || !config.form || !window.cpPortalUnsavedGuard || app.getAttribute("data-cp-fb-guard") === "1") {
    return;
  }
  app.setAttribute("data-cp-fb-guard", "1");
  let saved = JSON.stringify(config.form);
  window.cpPortalUnsavedGuard.setCheck(app, function() {
    return JSON.stringify(config.form) !== saved;
  });
  app.addEventListener("cp:saved", function() {
    saved = JSON.stringify(config.form);
  });
};
window.cpFbGuardStart(
  document.getElementById("cp-fb-app"),
  window.CP_FB_CONFIG
);
