(function() {
  const data = window.mankaiPortalSurface;
  const mq = window.matchMedia("(max-width:1024px)");
  const surface = mq.matches ? "pwa" : "desktop";
  const reloadKey = "cp_portal_surface_reloaded_" + window.location.pathname;
  function setCookie(value) {
    document.cookie = data.cookie + "=" + value + ";path=/;max-age=86400;SameSite=Lax" + ("https:" === window.location.protocol ? ";Secure" : "");
  }
  const current = (document.cookie.match(
    new RegExp("(?:^|; )" + data.cookie + "=(\\w+)")
  ) || [])[1];
  if (current !== surface) {
    setCookie(surface);
  }
  const root = document.querySelector(".cp-portal.cp-app-container");
  if (!root) {
    return;
  }
  const rendered = root.classList.contains(data.pwaClass) ? "pwa" : "desktop";
  try {
    if (rendered !== surface && !window.sessionStorage.getItem(reloadKey)) {
      window.sessionStorage.setItem(reloadKey, "1");
      window.location.reload();
      return;
    }
    window.sessionStorage.removeItem(reloadKey);
  } catch {
  }
  if (mq.addEventListener) {
    mq.addEventListener("change", function(e) {
      setCookie(e.matches ? "pwa" : "desktop");
    });
  }
})();
