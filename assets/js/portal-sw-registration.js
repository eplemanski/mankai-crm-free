(function() {
  if (!("serviceWorker" in navigator)) {
    return;
  }
  function register() {
    navigator.serviceWorker.register(window.mankaiPortalSw.swUrl, {
      scope: window.mankaiPortalSw.scope
    }).catch(function() {
    });
  }
  if (document.readyState === "complete") {
    register();
  } else {
    window.addEventListener("load", register);
  }
})();
