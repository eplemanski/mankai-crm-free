(function() {
  const cfg = window.mankaiStaffAppMark;
  if (!cfg || !cfg.name || !Array.isArray(cfg.paths)) {
    return;
  }
  function runsAsApp() {
    if (window.navigator.standalone === true) {
      return true;
    }
    if (!window.matchMedia) {
      return false;
    }
    return ["standalone", "window-controls-overlay", "minimal-ui"].some(
      function(mode) {
        return window.matchMedia("(display-mode: " + mode + ")").matches;
      }
    );
  }
  function saysApp() {
    return ("; " + document.cookie + ";").indexOf(
      "; " + cfg.name + "=app;"
    ) !== -1;
  }
  let value = "";
  if (runsAsApp()) {
    value = "app";
  } else if (cfg.phone && !saysApp()) {
    value = "phone";
  }
  if (!value) {
    return;
  }
  cfg.paths.forEach(function(path) {
    document.cookie = cfg.name + "=" + value + ";path=" + path + ";max-age=" + Number(cfg.maxAge) + ";SameSite=Lax" + (cfg.secure ? ";Secure" : "");
  });
})();
