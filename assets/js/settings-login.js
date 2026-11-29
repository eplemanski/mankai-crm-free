(function() {
  let active = null;
  function showLogo(preview, logoUrl) {
    const logo = preview.querySelector('[data-cps-lp-preview="logo"]');
    if (logo) {
      if (logoUrl) {
        if (logo.tagName === "IMG") {
          logo.src = logoUrl;
        } else {
          const img = document.createElement("img");
          img.className = "cps-lp-preview__logo";
          img.setAttribute("data-cps-lp-preview", "logo");
          img.src = logoUrl;
          img.alt = "";
          logo.replaceWith(img);
        }
      } else if (logo.tagName === "IMG") {
        const empty = document.createElement("div");
        empty.className = "cps-lp-preview__logo cps-lp-preview__logo--empty";
        empty.setAttribute("data-cps-lp-preview", "logo");
        empty.textContent = window.mankaiSettingsLogin.logo;
        logo.replaceWith(empty);
      }
    }
  }
  function inkOn(hex) {
    let h = String(hex).replace("#", "");
    if (h.length === 3) {
      h = h[0] + h[0] + h[1] + h[1] + h[2] + h[2];
    }
    if (!/^[0-9a-f]{6}$/i.test(h)) {
      return "#fff";
    }
    let lum = 0;
    [0.2126, 0.7152, 0.0722].forEach(function(w, i) {
      const c = parseInt(h.substr(i * 2, 2), 16) / 255;
      lum += w * (c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4);
    });
    return 1.05 / (lum + 0.05) >= 3 ? "#fff" : "#0a0a0a";
  }
  function start() {
    const root = document.getElementById("cps-lp-drawer-root");
    const preview = document.getElementById("cps-lp-preview");
    if (!root || !preview || !window.mankaiSettingsLogin) {
      return null;
    }
    if (active && active.root === root) {
      return active.stop;
    }
    if (active) {
      active.stop();
    }
    const listening = new AbortController();
    const extensions = [];
    function field(name) {
      return root.querySelector('[data-cps-lp-field="' + name + '"]');
    }
    function val(name) {
      const el = field(name);
      return el ? String(el.value || el.placeholder || "") : "";
    }
    function setText(key, text) {
      preview.querySelectorAll('[data-cps-lp-preview="' + key + '"]').forEach(function(n) {
        n.textContent = text;
      });
    }
    function syncPreview() {
      const primary = val("primary") || "#0a0a0a";
      const hover = val("hover") || "#262626";
      const logoBox = field("logo_url");
      showLogo(
        preview,
        (logoBox ? logoBox.value.trim() : "") || window.mankaiSettingsLogin.mainLogo || ""
      );
      const shell = preview.querySelector(
        '[data-cps-lp-preview="shell"]'
      );
      if (shell) {
        shell.style.setProperty("--cps-lp-c1", primary);
        shell.style.setProperty("--cps-lp-c2", hover);
        shell.style.setProperty("--cps-lp-on", inkOn(primary));
      }
      extensions.forEach(function(fn) {
        fn();
      });
    }
    const bound = { signal: listening.signal };
    root.addEventListener("input", syncPreview, bound);
    root.addEventListener("change", syncPreview, bound);
    root.addEventListener("cps:drawer-closed", syncPreview, bound);
    window.mankaiSettingsLoginPreviewSync = syncPreview;
    window.mankaiSettingsLoginPreview = {
      root,
      preview,
      field,
      val,
      setText,
      extend(fn) {
        extensions.push(fn);
      }
    };
    function stop() {
      listening.abort();
      extensions.length = 0;
      delete window.mankaiSettingsLoginPreviewSync;
      delete window.mankaiSettingsLoginPreview;
      active = null;
    }
    active = { root, stop };
    return stop;
  }
  (window.mankaiPageScripts = window.mankaiPageScripts || {}).settingsLogin = start;
  if (!window.mankaiSettingsLoginBooted && window.mankaiSettingsLogin) {
    window.mankaiSettingsLoginBooted = true;
    start();
  }
})();
