(function() {
  "use strict";
  if (typeof window !== "undefined" && window.NodeList && !window.NodeList.prototype.forEach) {
    window.NodeList.prototype.forEach = Array.prototype.forEach;
  }
  if (typeof Element !== "undefined" && Element.prototype) {
    if (!Element.prototype.matches) {
      Element.prototype.matches = Element.prototype.msMatchesSelector || Element.prototype.webkitMatchesSelector;
    }
    if (!Element.prototype.closest) {
      Element.prototype.closest = function(selector) {
        let el = this;
        while (el && el.nodeType === 1) {
          if (el.matches && el.matches(selector)) {
            return el;
          }
          el = el.parentElement || el.parentNode;
        }
        return null;
      };
    }
  }
  function closestFromTarget(target, selector) {
    if (!target || !selector) {
      return null;
    }
    let node = target;
    if (node.nodeType && node.nodeType !== 1) {
      node = node.parentElement || node.parentNode;
    }
    if (!node || !node.closest) {
      return null;
    }
    return node.closest(selector);
  }
  function safeCall(fn) {
    if (typeof fn !== "function") {
      return;
    }
    try {
      fn();
    } catch (e) {
    }
  }
  function mediaMatches(query) {
    if (!window.matchMedia || !query) {
      return false;
    }
    try {
      return !!window.matchMedia(query).matches;
    } catch (e) {
      return false;
    }
  }
  function closeShellProfiles(exceptNode) {
    const profiles = document.querySelectorAll("[data-cp-shell-profile]");
    if (!profiles || !profiles.length) {
      return;
    }
    profiles.forEach(function(profile) {
      if (!profile) {
        return;
      }
      if (exceptNode && profile === exceptNode) {
        return;
      }
      profile.classList.remove("is-open");
      const toggle = profile.querySelector(
        "[data-cp-shell-profile-toggle]"
      );
      const menu = profile.querySelector(
        "[data-cp-shell-profile-menu]"
      );
      if (toggle) {
        toggle.setAttribute("aria-expanded", "false");
      }
      if (menu) {
        menu.setAttribute("hidden", "hidden");
      }
    });
  }
  function setShellNavState(open, root) {
    const shellRoot = root || document.querySelector('[data-cp-shell-root="1"]');
    if (!shellRoot) {
      return;
    }
    const mobile = mediaMatches("(max-width: 1024px)");
    const nextOpen = !!open && mobile;
    const mobileMenu = document.getElementById("cp-mobile-menu");
    if (mobile && mobileMenu) {
      const panel = mobileMenu.querySelector(".cp-mobile-menu__panel");
      if (nextOpen) {
        mobileMenu.hidden = false;
        if (panel) {
          panel.setAttribute("aria-hidden", "false");
        }
        mobileMenu.offsetHeight;
        mobileMenu.classList.add("is-open");
      } else {
        mobileMenu.classList.remove("is-open");
        if (panel) {
          panel.setAttribute("aria-hidden", "true");
        }
        setTimeout(function() {
          mobileMenu.hidden = true;
        }, 220);
      }
    }
    shellRoot.classList.toggle("cp-sidebar-mobile-open", nextOpen);
    document.documentElement.classList.toggle(
      "cp-shell-nav-lock",
      nextOpen
    );
    document.body.classList.toggle("cp-shell-nav-lock", nextOpen);
    const toggles = shellRoot.querySelectorAll(
      "[data-cp-shell-nav-toggle]"
    );
    if (toggles && toggles.length) {
      toggles.forEach(function(toggle) {
        toggle.setAttribute(
          "aria-expanded",
          nextOpen ? "true" : "false"
        );
      });
    }
  }
  function bindShellInteractions() {
    if (!document.body || document.body.getAttribute("data-cp-shell-bound") === "1") {
      return;
    }
    document.body.setAttribute("data-cp-shell-bound", "1");
    document.addEventListener("click", function(e) {
      const mobileMenuClose = closestFromTarget(
        e.target,
        "[data-cp-mobile-menu-close]"
      );
      if (mobileMenuClose) {
        e.preventDefault();
        setShellNavState(
          false,
          document.querySelector('[data-cp-shell-root="1"]')
        );
        return;
      }
      const mobileNavLink = closestFromTarget(
        e.target,
        ".cp-mobile-menu__nav a"
      );
      if (mobileNavLink) {
        setShellNavState(
          false,
          document.querySelector('[data-cp-shell-root="1"]')
        );
        return;
      }
      const mobileActionLink = closestFromTarget(
        e.target,
        ".cp-mobile-menu__actions a"
      );
      if (mobileActionLink) {
        setShellNavState(
          false,
          document.querySelector('[data-cp-shell-root="1"]')
        );
        return;
      }
      const navToggle = closestFromTarget(
        e.target,
        "[data-cp-shell-nav-toggle]"
      );
      if (navToggle) {
        e.preventDefault();
        let root = closestFromTarget(
          navToggle,
          '[data-cp-shell-root="1"]'
        );
        if (!root) {
          root = document.querySelector('[data-cp-shell-root="1"]');
        }
        const mobileMenu = document.getElementById("cp-mobile-menu");
        const isOpen = mobileMenu && mobileMenu.classList.contains("is-open");
        setShellNavState(!isOpen, root);
        return;
      }
      const backdrop = closestFromTarget(
        e.target,
        "[data-cp-shell-backdrop]"
      );
      if (backdrop) {
        e.preventDefault();
        const backdropRoot = closestFromTarget(
          backdrop,
          '[data-cp-shell-root="1"]'
        );
        setShellNavState(false, backdropRoot);
        return;
      }
      const profileToggle = closestFromTarget(
        e.target,
        "[data-cp-shell-profile-toggle]"
      );
      if (profileToggle) {
        e.preventDefault();
        const profile = closestFromTarget(
          profileToggle,
          "[data-cp-shell-profile]"
        );
        if (!profile) {
          return;
        }
        const isProfileOpen = profile.classList.contains("is-open");
        closeShellProfiles(profile);
        profile.classList.toggle("is-open", !isProfileOpen);
        profileToggle.setAttribute(
          "aria-expanded",
          !isProfileOpen ? "true" : "false"
        );
        const menu = profile.querySelector(
          "[data-cp-shell-profile-menu]"
        );
        if (menu) {
          if (!isProfileOpen) {
            menu.removeAttribute("hidden");
          } else {
            menu.setAttribute("hidden", "hidden");
          }
        }
        return;
      }
      if (!closestFromTarget(e.target, "[data-cp-shell-profile]")) {
        closeShellProfiles(null);
      }
    });
    document.addEventListener("keydown", function(e) {
      if (e.key !== "Escape") {
        return;
      }
      closeShellProfiles(null);
      setShellNavState(
        false,
        document.querySelector('[data-cp-shell-root="1"]')
      );
    });
    window.addEventListener("resize", function() {
      if (!mediaMatches("(max-width: 1024px)")) {
        setShellNavState(
          false,
          document.querySelector('[data-cp-shell-root="1"]')
        );
      }
    });
  }
  function runPass() {
    safeCall(bindShellInteractions);
  }
  function run() {
    runPass();
    window.setTimeout(runPass, 280);
    window.setTimeout(runPass, 920);
  }
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", run);
  } else {
    run();
  }
})();
