(function() {
  try {
    const params = new URLSearchParams(window.location.search || "");
    if (params.get("page") !== "mankai") {
      return;
    }
    let standalone = false;
    if (window.matchMedia) {
      standalone = window.matchMedia("(display-mode: standalone)").matches || window.matchMedia("(display-mode: minimal-ui)").matches;
    }
    const cfg = window.cpMankaiChrome || {};
    const locked = params.get("mankai_pwa") === "1" || standalone || !!cfg.pwaLocked;
    if (!locked) {
      return;
    }
    const body = document.body;
    if (body) {
      body.classList.add("cp-mankai-pwa", "cp-mankai-fullscreen");
      body.classList.remove("cp-mankai-wp-rail");
    }
    if (window.matchMedia && window.matchMedia("(max-width: 782px)").matches && params.get("cp_surface") !== "mobile") {
      const key = "cp_mwa_pwa_force_mobile";
      try {
        if (!sessionStorage.getItem(key)) {
          sessionStorage.setItem(key, "1");
          params.set("cp_surface", "mobile");
          window.location.replace(
            window.location.pathname + "?" + params.toString() + (window.location.hash || "")
          );
        }
      } catch (err) {
      }
    }
  } catch (e) {
  }
})();
(function() {
  const forms = document.querySelectorAll("[data-cp-mwa-chrome-form]");
  if (!forms.length) {
    return;
  }
  const cfg = window.cpMankaiChrome || {};
  const ajaxUrl = cfg.ajaxUrl || "";
  function closeMankaiOverlay() {
    const sidebar = document.getElementById("cp-admin-portal-sidebar");
    const backdrop = document.getElementById("cp-admin-portal-backdrop");
    if (sidebar) {
      sidebar.classList.remove("cp-admin-portal-sidebar--open");
    }
    if (backdrop) {
      backdrop.classList.remove("cp-admin-portal-backdrop--visible");
    }
    document.querySelectorAll("[data-ap-nav-toggle]").forEach(function(btn) {
      btn.setAttribute("aria-expanded", "false");
    });
  }
  function paint(mode) {
    const body = document.body;
    const next = "fullscreen" === mode ? "wp_rail" : "fullscreen";
    body.classList.toggle("cp-mankai-fullscreen", "fullscreen" === mode);
    body.classList.toggle("cp-mankai-wp-rail", "wp_rail" === mode);
    closeMankaiOverlay();
    forms.forEach(function(form) {
      const hidden = form.querySelector('input[name="mode"]');
      if (hidden) {
        hidden.value = next;
      }
      const btn = form.querySelector(".cp-mwa-chrome-toggle");
      if (!btn) {
        return;
      }
      const labelKey = "wp_rail" === next ? "wp-rail" : "fullscreen";
      const label = btn.getAttribute("data-label-" + labelKey);
      const aria = btn.getAttribute("data-aria-" + labelKey);
      const labelEl = btn.querySelector(".cp-mwa-chrome-toggle__label");
      if (label && labelEl) {
        labelEl.textContent = label;
      } else if (label && !btn.querySelector(".cp-mwa-chrome-toggle__icon")) {
        btn.textContent = label;
      }
      if (aria) {
        btn.setAttribute("aria-label", aria);
      }
    });
  }
  forms.forEach(function(form) {
    form.addEventListener("submit", function(e) {
      if (document.body.classList.contains(
        "cp-mwa-editor-fullscreen"
      ) || document.body.classList.contains(
        "cp-admin-portal--mobile-surface"
      ) || document.body.classList.contains("cp-mankai-pwa")) {
        e.preventDefault();
        return;
      }
      if (!ajaxUrl || typeof window.fetch !== "function") {
        return;
      }
      e.preventDefault();
      const hidden = form.querySelector('input[name="mode"]');
      let mode = hidden ? String(hidden.value || "") : "fullscreen";
      if ("wp_rail" !== mode) {
        mode = "fullscreen";
      }
      const body = new FormData(form);
      paint(mode);
      window.fetch(ajaxUrl, {
        method: "POST",
        body,
        credentials: "same-origin",
        headers: { Accept: "application/json" }
      }).then(function(res) {
        return res.json();
      }).then(function(json) {
        if (!json || !json.success) {
          window.location.reload();
        }
      }).catch(function() {
        window.location.reload();
      });
    });
  });
})();
