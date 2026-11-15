(function() {
  try {
    const name = window.cpLoginCookie.name;
    const arrived = document.cookie.split("; ").some(function(c) {
      return c.indexOf(name + "=") === 0;
    });
    if (arrived) {
      return;
    }
    const suffix = "; SameSite=Lax" + ("https:" === window.location.protocol ? "; Secure" : "");
    window.cpLoginCookie.paths.forEach(function(path) {
      document.cookie = name + "=" + encodeURIComponent("WP Cookie check") + "; path=" + path + suffix;
    });
  } catch {
  }
})();
