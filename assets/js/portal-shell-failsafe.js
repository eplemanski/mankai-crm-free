(function() {
  if (window.__mankaiShellFailsafe) {
    return;
  }
  window.__mankaiShellFailsafe = 1;
  function isMobile() {
    try {
      return window.matchMedia("(max-width:1024px)").matches;
    } catch {
      return false;
    }
  }
  function closest(el, sel) {
    return el && el.closest ? el.closest(sel) : null;
  }
  function stop(e) {
    e.preventDefault();
    e.stopImmediatePropagation();
    e.stopPropagation();
  }
  function closeProfiles(exceptNode) {
    document.querySelectorAll("[data-cp-shell-profile]").forEach(function(n) {
      if (exceptNode && n === exceptNode) {
        return;
      }
      n.classList.remove("is-open");
      const t = n.querySelector("[data-cp-shell-profile-toggle]");
      const m = n.querySelector("[data-cp-shell-profile-menu]");
      if (t) {
        t.setAttribute("aria-expanded", "false");
      }
      if (m) {
        m.setAttribute("hidden", "hidden");
      }
    });
  }
  function setNavLock(on) {
    document.documentElement.classList.toggle("cp-shell-nav-lock", on);
    document.body.classList.toggle("cp-shell-nav-lock", on);
  }
  function openMenu() {
    const m = document.getElementById("cp-mobile-menu");
    if (!m) {
      return;
    }
    m.hidden = false;
    m.getBoundingClientRect();
    m.classList.add("is-open");
    const p = m.querySelector(".cp-mobile-menu__panel");
    if (p) {
      p.setAttribute("aria-hidden", "false");
    }
    setNavLock(true);
  }
  function closeMenu() {
    const m = document.getElementById("cp-mobile-menu");
    if (!m) {
      return;
    }
    m.classList.remove("is-open");
    const p = m.querySelector(".cp-mobile-menu__panel");
    if (p) {
      p.setAttribute("aria-hidden", "true");
    }
    setNavLock(false);
    setTimeout(function() {
      m.hidden = true;
    }, 220);
  }
  function isMenuOpen() {
    const m = document.getElementById("cp-mobile-menu");
    return !!(m && m.classList.contains("is-open"));
  }
  function toggleProfile(profileToggle) {
    const profile = closest(profileToggle, "[data-cp-shell-profile]");
    if (!profile) {
      return;
    }
    const open = profile.classList.contains("is-open");
    closeProfiles(profile);
    profile.classList.toggle("is-open", !open);
    profileToggle.setAttribute(
      "aria-expanded",
      !open ? "true" : "false"
    );
    const menu = profile.querySelector("[data-cp-shell-profile-menu]");
    if (menu && !open) {
      menu.removeAttribute("hidden");
    } else if (menu) {
      menu.setAttribute("hidden", "hidden");
    }
  }
  function onClick(e) {
    const t = e.target;
    if (closest(t, "[data-cp-shell-nav-toggle]")) {
      stop(e);
      if (isMobile() && isMenuOpen()) {
        closeMenu();
      } else if (isMobile()) {
        openMenu();
      }
      return;
    }
    if (closest(t, "[data-cp-mobile-menu-close]")) {
      e.preventDefault();
      closeMenu();
      return;
    }
    if (closest(t, ".cp-mobile-menu__nav a")) {
      closeMenu();
      return;
    }
    const profileToggle = closest(t, "[data-cp-shell-profile-toggle]");
    if (profileToggle) {
      stop(e);
      toggleProfile(profileToggle);
      return;
    }
    if (!closest(t, "[data-cp-shell-profile]")) {
      closeProfiles(null);
    }
  }
  function syncHeaderShadow() {
    const h = document.querySelector(".cp-app-header");
    if (!h) {
      return;
    }
    let y = window.scrollY || document.documentElement.scrollTop || 0;
    document.querySelectorAll(
      ".cp-app-main,.cp-app-main__outer,.cp-app-main__inner,.cp-home-canvas"
    ).forEach(function(main) {
      y = Math.max(y, main.scrollTop);
    });
    h.classList.toggle("is-scrolled", y > 4);
  }
  document.addEventListener("click", onClick, true);
  document.addEventListener("keydown", function(e) {
    if (e.key === "Escape") {
      closeMenu();
      closeProfiles(null);
    }
  });
  window.addEventListener("resize", function() {
    if (!isMobile()) {
      closeMenu();
    }
  });
  window.addEventListener("scroll", syncHeaderShadow, { passive: true });
  document.addEventListener("scroll", syncHeaderShadow, {
    passive: true,
    capture: true
  });
  syncHeaderShadow();
})();
